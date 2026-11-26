<?php

namespace App\Http\Controllers\Admin;

use App\Chat\Realtime;
use App\Models\User;
use App\Profile\ProfileBanner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MemberController
{
    public function index(Request $request): View
    {
        $query = $request->query('q');
        $query = is_string($query) ? mb_substr(trim($query), 0, 254, 'UTF-8') : '';
        $filter = $request->query('filter');
        $filter = in_array($filter, ['active', 'suspended'], true) ? $filter : 'all';

        $members = User::query()->orderBy('name');
        if ($query !== '') {
            $pattern = '%'.strtr(mb_strtolower($query, 'UTF-8'), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $members->where(function (Builder $members) use ($pattern): void {
                $members->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern]);
            });
        }
        if ($filter === 'active') {
            $members->whereNull('suspended_at');
        } elseif ($filter === 'suspended') {
            $members->whereNotNull('suspended_at');
        }

        return view('admin.members.index', [
            'members' => $members->paginate(25)->appends(['q' => $query, 'filter' => $filter]),
            'query' => $query,
            'filter' => $filter,
        ]);
    }

    public function edit(User $member): View
    {
        return view('admin.members.edit', ['member' => $member]);
    }

    public function update(Request $request, User $member): RedirectResponse
    {
        $this->ensureModeratable($member);
        $memberId = $member->getKey();
        $email = $request->input('email');
        if (is_string($email)) {
            $email = mb_strtolower(trim($email), 'UTF-8');
            $request->merge(['email' => $email !== '' ? $email : null]);
        }

        $emailUnavailable = 'Cette adresse e-mail est déjà utilisée.';
        $fields = $request->validateWithBag('memberUpdate', [
            'name' => ['required', 'string', 'alpha_dash:ascii', 'min:3', 'max:32', Rule::unique('users')->ignore($memberId)],
            'email' => ['sometimes', 'bail', Rule::requiredIf($member->email !== null), 'nullable', 'string', 'max:254', 'email:rfc', Rule::unique('users')->ignore($memberId)],
        ], [
            'name.unique' => 'Ce pseudo est déjà utilisé.',
            'name.*' => 'Le pseudo doit contenir 3 à 32 caractères (lettres sans accent, chiffres, tirets ou tirets bas).',
            'email.required' => 'Ce membre utilise une adresse e-mail pour se connecter.',
            'email.string' => 'Saisis une adresse e-mail valide.',
            'email.email' => 'Saisis une adresse e-mail valide.',
            'email.max' => 'L’adresse e-mail ne doit pas dépasser 254 caractères.',
            'email.unique' => $emailUnavailable,
        ]);

        try {
            DB::transaction(function () use ($memberId, $fields): void {
                $member = $this->lockModeratableMember($memberId);
                $member->name = $fields['name'];
                if (isset($fields['email'])) {
                    $member->email = $fields['email'];
                }
                $member->save();
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $emailInUse = isset($fields['email'])
                && User::query()->whereKeyNot($memberId)->where('email', $fields['email'])->exists();
            $messages = $emailInUse
                ? ['email' => $emailUnavailable]
                : ['name' => 'Ce pseudo est déjà utilisé.'];

            throw ValidationException::withMessages($messages)->errorBag('memberUpdate');
        }

        return redirect()->route('admin.members.edit', $member)->with('status', 'Les informations du membre ont été mises à jour.');
    }

    public function setSuspension(Request $request, User $member): RedirectResponse
    {
        $this->ensureModeratable($member);
        $fields = $request->validateWithBag('memberSuspension', [
            'suspended' => ['required', 'boolean'],
        ], ['suspended.*' => 'Choisis un statut valide pour ce compte.']);
        $suspended = (bool) $fields['suspended'];
        $memberId = $member->getKey();

        DB::transaction(function () use ($memberId, $suspended): void {
            $member = $this->lockModeratableMember($memberId);
            $member->suspended_at = $suspended ? ($member->suspended_at ?? now()) : null;
            $member->save();
            if ($suspended) {
                $this->revokeDatabaseSessions($member);
            }
        }, 3);

        return redirect()->route('admin.members.edit', $member)->with('status', $suspended
            ? 'Le compte est suspendu.'
            : 'Le compte est de nouveau actif.');
    }

    public function updateChatAccess(Request $request, User $member): RedirectResponse
    {
        $this->ensureModeratable($member);
        $fields = $request->validateWithBag('memberChatAccess', [
            'plan' => ['required', 'string', Rule::in(['none', 'basic', 'plus'])],
            'moderator' => ['required', 'boolean'],
        ], [
            'plan.*' => 'Choisis une formule dans la liste.',
            'moderator.*' => 'Choisis un rôle de tchat valide.',
        ]);
        $memberId = $member->getKey();

        DB::transaction(function () use ($memberId, $fields): void {
            $member = $this->lockModeratableMember($memberId);
            $member->chat_plan = $fields['plan'] === 'none' ? null : $fields['plan'];
            $member->is_chat_moderator = (bool) $fields['moderator'];
            $member->save();
            if ($member->wasChanged('is_chat_moderator')) {
                $this->revokeDatabaseSessions($member);
            }
        }, 3);
        defer(fn () => Realtime::publish((int) $memberId));

        return redirect()->route('admin.members.edit', $member)->with('status', 'La formule et le rôle de tchat ont été mis à jour.');
    }

    public function destroy(Request $request, User $member): RedirectResponse
    {
        $this->ensureModeratable($member);
        $request->validateWithBag('memberDeletion', [
            'confirm_deletion' => ['accepted'],
        ], ['confirm_deletion.accepted' => 'Confirme la suppression définitive de ce compte.']);
        $memberId = $member->getKey();

        [$bannerPath, $avatarPath] = DB::transaction(function () use ($memberId): array {
            $member = $this->lockModeratableMember($memberId);
            $bannerPath = $member->profile_banner_path;
            $avatarPath = $member->profile_avatar_path;
            $this->revokeDatabaseSessions($member);
            $member->delete();

            return [$bannerPath, $avatarPath];
        }, 3);

        ProfileBanner::delete($memberId, $bannerPath);
        ProfileBanner::deleteAvatar($memberId, $avatarPath);

        return redirect()->route('admin.members.index')->with('status', 'Le compte du membre et son suivi ont été supprimés.');
    }

    private function lockModeratableMember(int|string $memberId): User
    {
        $member = User::query()->lockForUpdate()->findOrFail($memberId);
        $this->ensureModeratable($member);

        return $member;
    }

    private function ensureModeratable(User $member): void
    {
        abort_if($member->is_admin, 403, 'Les comptes administrateurs sont protégés.');
    }

    private function revokeDatabaseSessions(User $member): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $member->getKey())
                ->delete();
        }
    }
}
