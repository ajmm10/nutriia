<?php

use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Models\SmaeSubgroup;
use App\Nutrition\PlanTotals;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Plan de alimentación')] class extends Component {
    public Patient $patient;

    public NutritionPlan $plan;

    public function mount(Patient $patient, NutritionPlan $plan): void
    {
        abort_unless($plan->patient_id === $patient->id, 404);
        Gate::authorize('view', $plan);

        $this->patient = $patient;
        $this->plan = $plan->load('equivalents');
    }
}; ?>

@php
    $subgroups = SmaeSubgroup::orderBy('sort_order')->get()->keyBy('code');
    $grid = $plan->grid();
    $times = array_keys($grid);
    $totals = PlanTotals::fromGrid($grid, $subgroups);
    $goal = $plan->macroGrams();
    $codes = $subgroups->keys()->filter(fn ($c) => isset($totals->bySubgroup[$c]));
    $rows = [
        ['Energía', $totals->kcal, $plan->target_kcal, 'kcal', 0],
        ['Proteínas', $totals->protein, $goal['protein'], 'g', 1],
        ['Lípidos', $totals->fat, $goal['fat'], 'g', 1],
        ['Hidratos de carbono', $totals->carbs, $goal['carbs'], 'g', 1],
    ];
@endphp

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:link :href="route('patients.show', $patient)" wire:navigate class="text-sm">← {{ $patient->name }}</flux:link>
            <flux:heading size="xl" level="1" class="mt-2">Plan de alimentación · {{ number_format($plan->target_kcal) }} kcal</flux:heading>
            <flux:text class="mt-1">
                {{ $plan->statusLabel() }} · creado el {{ $plan->created_at->translatedFormat('j \d\e F \d\e Y') }}
            </flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button variant="primary" icon="printer" :href="route('plans.print', [$patient, $plan])" target="_blank" data-test="print-plan">
                Imprimir plan
            </flux:button>
            <flux:button icon="document-duplicate" :href="route('plans.create', $patient).'?desde='.$plan->id" wire:navigate>
                Nuevo plan a partir de este
            </flux:button>
        </div>
    </div>

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text class="text-sm">GEB · {{ $plan->formulaLabel() }}</flux:text>
            <div class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($plan->bmr_kcal) }} kcal</div>
            @if ($plan->weight_kg)
                <div class="text-xs text-zinc-500">{{ number_format($plan->weight_kg, 1) }} kg · {{ number_format($plan->height_cm, 1) }} cm · {{ $plan->age_years }} años</div>
            @endif
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text class="text-sm">GET (× {{ $plan->activity_factor + 0 }}{{ $plan->include_thermic_effect ? ' + ETA 10 %' : '' }})</flux:text>
            <div class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($plan->tdee_kcal) }} kcal</div>
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text class="text-sm">Ajuste</flux:text>
            <div class="mt-1 text-xl font-semibold tabular-nums">{{ $plan->kcal_adjustment > 0 ? '+' : '' }}{{ number_format($plan->kcal_adjustment) }} kcal</div>
        </div>
        <div class="rounded-xl bg-emerald-50 p-4 dark:bg-emerald-950">
            <flux:text class="text-sm">Distribución</flux:text>
            <div class="mt-1 font-semibold tabular-nums">P {{ $plan->protein_pct + 0 }} % · L {{ $plan->fat_pct + 0 }} % · HC {{ $plan->carbs_pct + 0 }} %</div>
            <div class="text-xs text-zinc-500">{{ $goal['protein'] }} g · {{ $goal['fat'] }} g · {{ $goal['carbs'] }} g</div>
        </div>
    </section>

    <section class="rounded-xl border border-zinc-200 dark:border-zinc-700">
        <div class="p-4"><flux:heading size="lg">Equivalentes por tiempo de comida</flux:heading></div>
        <div class="overflow-x-auto">
            <table class="min-w-full border-t border-zinc-200 text-sm dark:border-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs text-zinc-500 dark:bg-zinc-900">
                    <tr>
                        <th class="px-4 py-2">Grupo</th>
                        @foreach ($times as $time)<th class="px-3 py-2 text-right">{{ $time }}</th>@endforeach
                        <th class="px-4 py-2 text-right">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700/60">
                    @foreach ($codes as $code)
                        <tr>
                            <td class="px-4 py-2">{{ $subgroups[$code]->label }}</td>
                            @foreach ($times as $time)
                                <td class="px-3 py-2 text-right tabular-nums">{{ isset($grid[$time][$code]) ? $grid[$time][$code] + 0 : '' }}</td>
                            @endforeach
                            <td class="px-4 py-2 text-right font-medium tabular-nums">{{ $totals->bySubgroup[$code] + 0 }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading size="lg">Plan contra la meta</flux:heading>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($rows as [$label, $actual, $goalValue, $unit, $dec])
                @php $pct = PlanTotals::adequacy($actual, $goalValue); @endphp
                <div class="rounded-lg bg-zinc-50 p-3 dark:bg-zinc-900">
                    <div class="text-xs text-zinc-500">{{ $label }}</div>
                    <div class="text-lg font-semibold tabular-nums">{{ number_format($actual, $dec) }} <span class="text-sm font-normal text-zinc-500">/ {{ number_format($goalValue, $dec) }} {{ $unit }}</span></div>
                    <div class="text-sm font-medium tabular-nums {{ PlanTotals::isAdequate($pct) ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">{{ $pct }} %</div>
                </div>
            @endforeach
        </div>
    </section>

    @if ($plan->notes)
        <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading>Notas</flux:heading>
            <p class="mt-1 whitespace-pre-line text-sm">{{ $plan->notes }}</p>
        </section>
    @endif

    <section class="rounded-xl border border-dashed border-zinc-300 p-4 dark:border-zinc-600">
        <flux:heading>Menú con IA</flux:heading>
        <flux:text class="mt-1 text-sm">En el sprint 4 la IA propondrá el menú a partir de este plan; tú lo revisas y lo apruebas.</flux:text>
    </section>
</div>
