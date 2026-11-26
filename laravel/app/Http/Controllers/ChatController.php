<?php

namespace App\Http\Controllers;

use App\Chat\Realtime;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ChatController
{
    private const MESSAGE_PAGE_SIZE = 50;
    private const ACTIONS = ['mute', 'unmute', 'ban', 'unban', 'suspend', 'unsuspend'];
    private const BLOCK_MESSAGES = [
        'quota' => 'Tu as utilisé ta question gratuite.',
        'muted' => 'L’envoi est temporairement désactivé pour ce compte.',
        'banned' => 'L’accès au tchat de ce compte a été bloqué.',
        'suspended' => 'Ce compte est suspendu.',
        'not_started' => 'L’équipe MayttSup peut ouvrir un fil de messages privés avec toi.',
    ];

    public function inbox(Request $request): JsonResponse
    {
        return $this->listConversations($request, false);
    }

    public function directInbox(Request $request): JsonResponse
    {
        return $this->listConversations($request, true);
    }

    public function messages(Request $request, ?User $member = null): JsonResponse
    {
        return $this->readMessages($request, $member, false);
    }

    public function directMessages(Request $request, ?User $member = null): JsonResponse
    {
        return $this->readMessages($request, $member, true);
    }

    public function send(Request $request, ?User $member = null): JsonResponse
    {
        return $this->storeMessage($request, $member, false);
    }

    public function sendDirect(Request $request, ?User $member = null): JsonResponse
    {
        return $this->storeMessage($request, $member, true);
    }

    public function deleteMessage(Request $request, User $member, string $message): Response
    {
        return $this->removeMessage($request, $member, $message, false);
    }

    public function deleteDirectMessage(Request $request, User $member, string $message): Response
    {
        return $this->removeMessage($request, $member, $message, true);
    }

    private function listConversations(Request $request, bool $direct): JsonResponse
    {
        $actor = $request->user();
        abort_unless($direct ? $actor->is_admin : $actor->isChatStaff(), 403);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        $table = $this->messageTable($direct);
        $deletions = [];
        if ($request->boolean('with_deletions')) {
            $deletedMessages = DB::table($table)->whereNotNull('deleted_at');
            if ($direct) {
                $deletedMessages->join('users', 'users.id', '=', $table.'.member_id')->where('users.is_admin', false);
            }
            $deletions['deletion_count'] = $deletedMessages->count();
        }

        $latest = DB::table($table)->select('member_id')
            ->selectRaw('MAX(id) AS last_activity_id, MAX(CASE WHEN deleted_at IS NULL THEN id END) AS last_message_id')
            ->groupBy('member_id');
        $threads = User::query()->joinSub($latest, 'chat_threads', 'chat_threads.member_id', '=', 'users.id');
        if ($direct) {
            $threads->where('users.is_admin', false);
        } else {
            $threads->orderByRaw("CASE WHEN users.chat_plan = 'plus' THEN 0 ELSE 1 END");
        }

        $page = $threads->orderByDesc('chat_threads.last_activity_id')->orderBy('users.name')->orderBy('users.id')
            ->simplePaginate(25, [
                'users.id', 'users.name', 'users.chat_plan', 'users.is_admin', 'users.is_chat_moderator',
                'users.chat_question_sent_at', 'users.chat_muted_until', 'users.chat_banned_at', 'users.suspended_at',
                'chat_threads.last_activity_id', 'chat_threads.last_message_id',
            ]);
        $tailMessages = DB::table($table)->whereNull('deleted_at')
            ->whereIn('id', $page->pluck('last_message_id')->filter())->get()->keyBy('id');
        $conversations = $page->getCollection()->map(function (User $member) use ($actor, $tailMessages, $direct): array {
            $last = $tailMessages->get($member->last_message_id);

            return $this->conversation($actor, $member, $direct, $direct)
                + ['last_message' => $last ? $this->message($actor, $last) : null];
        });

        return $this->json([
            'conversations' => $conversations->all(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ] + $deletions);
    }

    private function readMessages(Request $request, ?User $member, bool $direct): JsonResponse
    {
        $actor = $request->user();
        $staffThread = $member !== null;
        $member = $this->resolveMember($actor, $member, $direct);
        $fields = $request->validate(['before' => ['sometimes', 'integer', 'min:1']]);
        $thread = $this->thread($member, $direct);
        $conversation = $this->conversation($actor, $member, $direct, $direct && $thread->exists());
        if (!$staffThread && $conversation['banned']) {
            return $this->json(['conversation' => $conversation, 'messages' => [], 'has_more' => false, 'deletion_count' => 0]);
        }

        $deletionCount = (clone $thread)->whereNotNull('deleted_at')->count();
        $query = $thread->whereNull('deleted_at')->orderByDesc('id');
        if (isset($fields['before'])) {
            $query->where('id', '<', $fields['before']);
        }
        $messages = $query->limit(self::MESSAGE_PAGE_SIZE + 1)->get();

        return $this->json([
            'conversation' => $conversation,
            'messages' => $messages->take(self::MESSAGE_PAGE_SIZE)->reverse()->values()
                ->map(fn (object $message): array => $this->message($actor, $message))->all(),
            'has_more' => $messages->count() > self::MESSAGE_PAGE_SIZE,
            'deletion_count' => $deletionCount,
        ]);
    }

    private function storeMessage(Request $request, ?User $member, bool $direct): JsonResponse
    {
        $actor = $request->user();
        $staffThread = $member !== null;
        $member = $this->resolveMember($actor, $member, $direct);
        abort_unless($request->isJson(), 415, 'Envoie le message au format JSON.');
        $fields = $request->validate(['body' => ['bail', 'required', 'string', 'max:3000']], [
            'body.required' => 'Écris un message.',
            'body.string' => 'Le message doit être du texte.',
            'body.max' => 'Le message doit contenir au maximum 3 000 caractères.',
        ]);
        $body = $fields['body'];

        $result = DB::transaction(function () use ($actor, $member, $staffThread, $body, $direct): array {
            [$actor, $member] = $this->lockParticipants($actor, $member);
            $this->resolveMember($actor, $staffThread ? $member : null, $direct);
            abort_if($actor->suspended_at !== null, 403, self::BLOCK_MESSAGES['suspended']);

            $directOpen = $direct && $this->thread($member, true)->exists();
            if (($block = $this->sendBlock($actor, $member, $direct, $directOpen)) !== null) {
                return [
                    'message' => self::BLOCK_MESSAGES[$block],
                    'code' => $block,
                    'conversation' => $this->conversation($actor, $member, $direct, $directOpen),
                ];
            }

            $now = now();
            if (!$direct && !$staffThread && !$this->hasPlan($member)) {
                $member->chat_question_sent_at = $now;
                $member->save();
            }
            $row = [
                'member_id' => $member->getKey(),
                'sender_id' => $actor->getKey(),
                'sent_by_staff' => $staffThread,
                'body' => $body,
                'created_at' => $now,
            ];
            $row['id'] = DB::table($this->messageTable($direct))->insertGetId($row);

            return ['conversation' => $this->conversation($actor, $member, $direct, $direct), 'message' => $this->message($actor, (object) $row)];
        }, 3);

        if (isset($result['code'])) {
            return $this->json($result, 403);
        }

        $this->publish((int) $member->getKey(), $direct);

        return $this->json($result, 201);
    }

    private function removeMessage(Request $request, User $member, string $message, bool $direct): Response
    {
        $actor = $request->user();
        abort_unless($actor->is_admin, 403);
        $messageId = filter_var($message, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($messageId === false, 404);

        $deleted = DB::transaction(function () use ($actor, $member, $messageId, $direct): bool {
            [$actor, $member] = $this->lockParticipants($actor, $member);
            abort_unless($actor->is_admin && $actor->suspended_at === null, 403);
            $this->resolveMember($actor, $member, $direct);

            $query = $this->thread($member, $direct)->where('id', $messageId);
            $row = $query->lockForUpdate()->first(['sender_id', 'sent_by_staff', 'deleted_at']);
            abort_unless($row, 404);
            abort_unless($this->canDelete($actor, $row), 403);
            if ($row->deleted_at !== null) {
                return false;
            }

            $query->update(['body' => '', 'deleted_at' => now()]);

            return true;
        }, 3);

        if ($deleted) {
            $this->publish((int) $member->getKey(), $direct);
        }

        return response()->noContent(204, ['Cache-Control' => 'private, no-store']);
    }

    public function moderate(Request $request, User $member, string $action): JsonResponse
    {
        $actor = $request->user();
        abort_unless($this->canModerate($actor, $member), 403);
        abort_unless(in_array($action, self::ACTIONS, true), 404);

        $conversation = DB::transaction(function () use ($actor, $member, $action): array {
            [$actor, $member] = $this->lockParticipants($actor, $member);
            abort_unless($actor->suspended_at === null && $this->canModerate($actor, $member), 403);

            match ($action) {
                'mute' => $member->chat_muted_until = now()->addHour(),
                'unmute' => $member->chat_muted_until = null,
                'ban' => $member->chat_banned_at = $member->chat_banned_at ?? now(),
                'unban' => $member->chat_banned_at = null,
                'suspend' => $member->suspended_at = $member->suspended_at ?? now(),
                'unsuspend' => $member->suspended_at = null,
            };
            $member->save();

            if ($action === 'suspend' && config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                    ->where('user_id', $member->getKey())->delete();
            }

            return $this->conversation($actor, $member);
        }, 3);

        $this->publish((int) $member->getKey());

        return $this->json(['conversation' => $conversation]);
    }

    private function resolveMember(User $actor, ?User $member, bool $direct): User
    {
        $staff = $direct ? $actor->is_admin : $actor->isChatStaff();
        if ($member !== null) {
            abort_unless($staff, 403);
            abort_if($direct && $member->is_admin, 404);

            return $member;
        }

        abort_if($staff, 403, 'Sélectionne une conversation.');

        return $actor;
    }

    private function thread(User $member, bool $direct): Builder
    {
        return DB::table($this->messageTable($direct))->where('member_id', $member->getKey());
    }

    private function messageTable(bool $direct): string
    {
        return $direct ? 'chat_direct_messages' : 'chat_messages';
    }

    private function lockParticipants(User $actor, User $member): array
    {
        $participants = User::query()->whereKey([$actor->getKey(), $member->getKey()])->orderBy('id')
            ->lockForUpdate()->get()->keyBy('id');
        $lockedActor = $participants->get($actor->getKey());
        $lockedMember = $participants->get($member->getKey());
        abort_unless($lockedActor && $lockedMember, 404);

        return [$lockedActor, $lockedMember];
    }

    private function conversation(User $actor, User $member, bool $direct = false, bool $directOpen = false): array
    {
        $mutedUntil = $member->chat_muted_until?->isFuture() ? $member->chat_muted_until->toISOString() : null;
        $banned = $member->chat_banned_at !== null;
        $suspended = $member->suspended_at !== null;
        $canModerate = !$direct && $this->canModerate($actor, $member);
        $sendBlock = $this->sendBlock($actor, $member, $direct, $directOpen);

        $conversation = [
            'id' => (int) $member->getKey(),
            'name' => $member->name,
            'plan' => $member->chat_plan,
            'is_admin' => $member->is_admin,
            'is_moderator' => $member->is_chat_moderator,
            'muted_until' => $mutedUntil,
            'banned' => $banned,
            'suspended' => $suspended,
            'can_send' => $sendBlock === null,
            'send_block' => $sendBlock,
            'send_block_until' => $sendBlock === 'muted' ? $actor->chat_muted_until->toISOString() : null,
            'can_moderate' => $canModerate,
            'allowed_actions' => $canModerate ? [
                $mutedUntil !== null ? 'unmute' : 'mute',
                $banned ? 'unban' : 'ban',
                $suspended ? 'unsuspend' : 'suspend',
            ] : [],
        ];

        if ($direct) {
            $conversation['direct_open'] = $directOpen;
        }

        return $conversation;
    }

    private function message(User $actor, object $message): array
    {
        return [
            'id' => (int) $message->id,
            'body' => $message->body,
            'from_staff' => (bool) $message->sent_by_staff,
            'mine' => (int) $message->sender_id === (int) $actor->getKey(),
            'can_delete' => $this->canDelete($actor, $message),
            'created_at' => CarbonImmutable::parse($message->created_at)->toISOString(),
        ];
    }

    private function canDelete(User $actor, object $message): bool
    {
        return $actor->is_admin && (bool) $message->sent_by_staff
            && (int) $message->sender_id === (int) $actor->getKey();
    }

    private function canModerate(User $actor, User $member): bool
    {
        return $actor->isChatStaff() && !$member->is_admin && ($actor->is_admin || !$member->is_chat_moderator);
    }

    private function sendBlock(User $actor, User $member, bool $direct, bool $directOpen): ?string
    {
        if ($direct && $member->suspended_at !== null) {
            return 'suspended';
        }

        if ($actor->is_admin || (!$direct && $actor->isChatStaff())) {
            return !$actor->is_admin && $actor->chat_muted_until?->isFuture() ? 'muted' : null;
        }

        return match (true) {
            $member->suspended_at !== null => 'suspended',
            $member->chat_banned_at !== null => 'banned',
            $member->chat_muted_until?->isFuture() === true => 'muted',
            $direct && !$directOpen => 'not_started',
            !$direct && !$this->hasPlan($member) && $member->chat_question_sent_at !== null => 'quota',
            default => null,
        };
    }

    private function hasPlan(User $member): bool
    {
        return in_array($member->chat_plan, ['basic', 'plus'], true);
    }

    private function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'private, no-store');
    }

    private function publish(int $memberId, bool $direct = false): void
    {
        defer(static fn () => Realtime::publish($memberId, $direct));
    }
}
