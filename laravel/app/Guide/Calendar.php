<?php

namespace App\Guide;

use App\Models\CalendarRule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

final class Calendar
{
    public function __construct(private Catalog $catalog) {}

    /** @return Collection<string, CalendarRule> */
    public function rules(): Collection
    {
        return CalendarRule::query()->whereIn('step', array_column($this->catalog->steps(), 'id'))->get()->keyBy('step');
    }

    /**
     * @param array<string, string> $completedDates Completion dates by step, in YYYY-MM-DD format.
     * @return array<string, string> Due dates by step, in YYYY-MM-DD format.
     */
    public function deadlines(array $completedDates): array
    {
        $activeSteps = array_column($this->catalog->steps(), 'id');
        $completedDates = array_intersect_key($completedDates, array_flip($activeSteps));
        $deadlines = [];

        foreach ($this->rules() as $rule) {
            $completedOn = $completedDates[$rule->reference_step] ?? null;
            $dueOn = match ($rule->mode) {
                CalendarRule::FIXED => $rule->fixed_on,
                CalendarRule::OPENING => $rule->opening_on?->addDays($rule->delay_days),
                CalendarRule::COMPLETION => $completedOn === null ? null : Carbon::createFromFormat('!Y-m-d', $completedOn)->addDays($rule->delay_days),
                default => null,
            };

            if ($dueOn !== null) {
                $deadlines[$rule->step] = $dueOn->toDateString();
            }
        }

        return $deadlines;
    }
}
