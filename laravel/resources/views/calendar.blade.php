@extends('layout')

@section('body-class', 'calendar-page')
@section('page-title', 'Calendrier des démarches · MayttSup')

@push('styles')
    <link rel="stylesheet" href="{{ asset('calendar.css') }}?v={{ filemtime(public_path('calendar.css')) }}">
@endpush

@section('content')
<section class="calendar-admin" aria-labelledby="calendar-title">
    <div class="calendar-intro">
        <h1 id="calendar-title">Calendrier des <i>démarches</i></h1>
        <p>Choisis une règle par démarche. Sans date calculable, la fiche et le suivi affichent « Indéterminée ».</p>
    </div>
    @php
        $status = session('calendar-status');
    @endphp

    <div class="calendar-grid">
        @foreach ($steps as $step)
            @php
                $stepId = $step['id'];
                $rule = $rules->get($stepId);
                $ruleErrors = $errors->getBag('calendar-'.$stepId);
                $values = [
                    'mode' => $rule?->mode ?? 'fixed',
                    'fixed_on' => $rule?->fixed_on?->toDateString() ?? '',
                    'opening_on' => $rule?->opening_on?->toDateString() ?? '',
                    'reference_step' => $rule?->reference_step ?? '',
                    'delay_days' => $rule?->delay_days ?? 0,
                ];

                if ($ruleErrors->any()) {
                    foreach (array_keys($values) as $field) {
                        $oldValue = old($field);
                        $values[$field] = is_scalar($oldValue) ? (string) $oldValue : '';
                    }
                }
            @endphp
            <article class="calendar-rule" id="calendar-{{ $stepId }}" aria-labelledby="calendar-title-{{ $stepId }}" tabindex="-1">
                <img class="calendar-card-image" src="{{ asset('cartes/'.$stepId.'.webp') }}" width="620" height="334" alt="" @unless ($loop->first) loading="lazy" @endunless decoding="async">
                <div class="calendar-card-content">
                    <h2 id="calendar-title-{{ $stepId }}">{{ $step['title'] }}</h2>

                    @if (($status['step'] ?? null) === $stepId)
                        <p class="calendar-status" role="status">{{ $status['message'] }}</p>
                    @endif

                    @if ($ruleErrors->any())
                        <ul class="calendar-errors" id="calendar-errors-{{ $stepId }}" role="alert">
                            @foreach ($ruleErrors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif

                    <form class="calendar-rule-form" method="post" action="{{ route('admin.calendar.update', $stepId) }}" novalidate @if ($ruleErrors->any()) aria-describedby="calendar-errors-{{ $stepId }}" @endif>
                        @csrf
                        @method('PUT')
                        <label>
                            Type d’échéance
                            <select name="mode" required @if ($ruleErrors->has('mode')) aria-invalid="true" @endif>
                                @foreach ($modes as $mode => $label)
                                    <option value="{{ $mode }}" @selected($values['mode'] === $mode)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="calendar-fixed-field">
                            Échéance fixe
                            <input type="date" name="fixed_on" value="{{ $values['fixed_on'] }}" min="1900-01-01" max="9900-12-31" @if ($ruleErrors->has('fixed_on')) aria-invalid="true" @endif>
                        </label>
                        <label class="calendar-opening-field">
                            Ouverture
                            <input type="date" name="opening_on" value="{{ $values['opening_on'] }}" min="1900-01-01" max="9900-12-31" @if ($ruleErrors->has('opening_on')) aria-invalid="true" @endif>
                        </label>
                        <label class="calendar-reference-field">
                            Démarche de référence
                            <select name="reference_step" @if ($ruleErrors->has('reference_step')) aria-invalid="true" @endif>
                                <option value="">Choisir une démarche</option>
                                @foreach ($steps as $reference)
                                    <option value="{{ $reference['id'] }}" @selected($values['reference_step'] === $reference['id'])>{{ $reference['title'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="calendar-delay-field">
                            Délai en jours
                            <input type="number" name="delay_days" value="{{ $values['delay_days'] }}" min="0" max="3650" step="1" @if ($ruleErrors->has('delay_days')) aria-invalid="true" @endif>
                        </label>
                        <div class="calendar-actions">
                            <button class="cta" type="submit">Enregistrer</button>
                            @if ($rule)
                                <button class="calendar-clear" type="submit" form="calendar-clear-{{ $stepId }}">Supprimer la règle</button>
                            @endif
                        </div>
                    </form>
                    @if ($rule)
                        <form id="calendar-clear-{{ $stepId }}" method="post" action="{{ route('admin.calendar.destroy', $stepId) }}" hidden>
                            @csrf
                            @method('DELETE')
                        </form>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
</section>
@endsection
