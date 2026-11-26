<?php

namespace App\Http\Controllers;

use App\Guide\Calendar;
use App\Guide\Catalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GuideController
{
    public function show(Catalog $catalog, Calendar $calendar): Response
    {
        return response()->view('guide', [
            'steps' => $catalog->steps(),
            'deadlines' => $calendar->deadlines([]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function showTracking(Request $request, Catalog $catalog, Calendar $calendar): Response
    {
        $progress = $request->user()->guideProgress()->get(['kind', 'item', 'status', 'completed_on'])->groupBy('kind');
        $steps = $progress->get('step');
        $completedDates = $steps?->where('status', 'done')->whereNotNull('completed_on')->pluck('completed_on', 'item')->all() ?? [];

        return response()->view('tracking', [
            'steps' => $catalog->steps(),
            'documents' => Catalog::DOCUMENTS,
            'statuses' => Catalog::STATUSES,
            'stepStatuses' => $steps?->pluck('status', 'item')->all() ?? [],
            'completedDocuments' => $progress->get('document')?->pluck('item')->all() ?? [],
            'deadlines' => $calendar->deadlines($completedDates),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, Catalog $catalog, Calendar $calendar, string $kind, string $item): Response|JsonResponse
    {
        abort_unless($catalog->contains($kind, $item), 404);
        $user = $request->user();
        if ($kind === 'step' && $request->has('status')) {
            $fields = $request->validate(['status' => ['required', 'string', Rule::in(array_keys(Catalog::STATUSES))]]);
            $status = $fields['status'];
        } else {
            $fields = $request->validate(['checked' => ['required', 'boolean']]);
            $status = $fields['checked'] ? 'done' : 'todo';
        }

        DB::transaction(function () use ($user, $kind, $item, $status) {
            $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $entry = $user->guideProgress()->where('kind', $kind)->where('item', $item);
            if ($status === 'todo') {
                $entry->delete();
                return;
            }

            $completedOn = null;
            if ($kind === 'step' && $status === 'done') {
                $original = $entry->first(['status', 'completed_on']);
                $completedOn = $original?->status === 'done'
                    ? $original->completed_on
                    : CarbonImmutable::today('Indian/Mayotte')->toDateString();
            }

            $user->guideProgress()->upsert([
                'user_id' => $user->getKey(),
                'kind' => $kind,
                'item' => $item,
                'status' => $status,
                'completed_on' => $completedOn,
            ], ['user_id', 'kind', 'item'], ['status', 'completed_on']);
        }, 3);

        if ($kind === 'step' && $request->header('Prefer') === 'return=representation') {
            $completedDates = $user->guideProgress()->where('kind', 'step')->where('status', 'done')
                ->whereNotNull('completed_on')->pluck('completed_on', 'item')->all();

            return response()->json(['deadlines' => (object) $calendar->deadlines($completedDates)])
                ->header('Preference-Applied', 'return=representation')
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->noContent();
    }
}
