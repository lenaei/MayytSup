<?php

namespace App\Http\Controllers;

use App\Guide\Calendar;
use App\Guide\Catalog;
use App\Models\CalendarRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CalendarController
{
    public function index(Calendar $calendar, Catalog $catalog): Response
    {
        return response()->view('calendar', [
            'steps' => $catalog->steps(),
            'rules' => $calendar->rules(),
            'modes' => CalendarRule::MODES,
        ]);
    }

    public function update(Request $request, Catalog $catalog, string $step): RedirectResponse
    {
        $stepIds = array_column($catalog->steps(), 'id');
        abort_unless(in_array($step, $stepIds, true), 404);

        $dateRules = ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:9900-12-31'];
        $validator = Validator::make($request->all(), [
            'mode' => ['bail', 'required', 'string', Rule::in(array_keys(CalendarRule::MODES))],
            'fixed_on' => ['exclude_unless:mode,fixed', ...$dateRules],
            'opening_on' => ['exclude_unless:mode,opening', ...$dateRules],
            'reference_step' => ['exclude_unless:mode,completion', 'bail', 'required', 'string', Rule::in($stepIds)],
            'delay_days' => ['exclude_if:mode,fixed', 'bail', 'required', 'integer', 'between:0,3650'],
        ], [
            'mode.required' => 'Choisis un type d’échéance.',
            'mode.in' => 'Choisis un type d’échéance proposé.',
            'fixed_on.required' => 'Indique la date de l’échéance.',
            'opening_on.required' => 'Indique la date d’ouverture.',
            'reference_step.required' => 'Choisis une démarche de référence.',
            'reference_step.in' => 'Choisis une démarche de référence dans la liste.',
            'delay_days.required' => 'Indique le délai en jours.',
            'delay_days.integer' => 'Le délai doit être un nombre entier de jours.',
            'delay_days.between' => 'Le délai doit être compris entre 0 et 3 650 jours.',
            '*.date_format' => 'Vérifie la date saisie.',
            '*.after_or_equal' => 'La date doit être comprise entre 1900 et 9900.',
            '*.before_or_equal' => 'La date doit être comprise entre 1900 et 9900.',
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))
                ->errorBag('calendar-'.$step)
                ->redirectTo($this->ruleUrl($step));
        }
        $fields = $validator->validated();

        CalendarRule::query()->upsert([[
            'step' => $step,
            'mode' => $fields['mode'],
            'fixed_on' => $fields['fixed_on'] ?? null,
            'opening_on' => $fields['opening_on'] ?? null,
            'reference_step' => $fields['reference_step'] ?? null,
            'delay_days' => $fields['delay_days'] ?? 0,
        ]], ['step'], ['mode', 'fixed_on', 'opening_on', 'reference_step', 'delay_days']);

        return $this->backToRule($step, 'Règle enregistrée.');
    }

    public function destroy(Catalog $catalog, string $step): RedirectResponse
    {
        abort_unless($catalog->contains('step', $step), 404);

        CalendarRule::query()->whereKey($step)->delete();

        return $this->backToRule($step, 'Règle supprimée.');
    }

    private function backToRule(string $step, string $message): RedirectResponse
    {
        return redirect()->to($this->ruleUrl($step))->with('calendar-status', [
            'step' => $step,
            'message' => $message,
        ]);
    }

    private function ruleUrl(string $step): string
    {
        return route('admin.calendar').'#calendar-'.$step;
    }
}
