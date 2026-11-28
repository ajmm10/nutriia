<?php

use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Models\SmaeSubgroup;
use App\Nutrition\EnergyCalculator;
use App\Nutrition\EquivalentSuggester;
use App\Nutrition\MenuBuilder;
use App\Nutrition\PlanTotals;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Plan de alimentación')] class extends Component {
    public Patient $patient;

    // Datos de la última medición (solo lectura)
    public ?float $weight = null;
    public ?float $height = null;
    public int $age = 0;
    public ?int $consultationId = null;

    // Gasto energético
    public string $formula = EnergyCalculator::DEFAULT_FORMULA;
    public string $activity_factor = '1.2';
    public bool $include_thermic_effect = false;
    public string $manual_bmr = '';
    public string $kcal_adjustment = '0';

    // Distribución de macronutrimentos (%)
    public string $protein_pct = '20';
    public string $fat_pct = '30';
    public string $carbs_pct = '50';

    /** @var array<int, string> */
    public array $mealTimes = NutritionPlan::MEAL_TIMES;

    /** Equivalentes: índice del tiempo de comida => [código del subgrupo => equivalentes] */
    public array $grid = [];

    public string $notes = '';

    public function mount(Patient $patient): void
    {
        Gate::authorize('update', $patient);
        $this->patient = $patient;
        $this->age = $patient->age();

        $measurement = $patient->latestMeasurement();
        if ($measurement) {
            $this->weight = $measurement->weight_kg;
            $this->height = $measurement->height_cm;
            $this->consultationId = $measurement->consultation_id;
        }

        if ($this->age < EnergyCalculator::ADULT_AGE) {
            $this->formula = 'manual';
        }

        // "Nuevo plan a partir de este": ?desde={id} copia los valores de un plan anterior del mismo paciente.
        if ($fromId = request()->integer('desde')) {
            $source = $patient->nutritionPlans()->with('equivalents')->find($fromId);
            if ($source) {
                $this->prefillFrom($source);
            }
        }
    }

    private function prefillFrom(NutritionPlan $source): void
    {
        if (array_key_exists($source->formula, EnergyCalculator::availableFor($this->age))) {
            $this->formula = $source->formula;
        }
        if ($source->formula === 'manual') {
            $this->manual_bmr = (string) $source->bmr_kcal;
        }
        $this->activity_factor = (string) $source->activity_factor;
        $this->include_thermic_effect = $source->include_thermic_effect;
        $this->kcal_adjustment = (string) $source->kcal_adjustment;
        $this->protein_pct = (string) $source->protein_pct;
        $this->fat_pct = (string) $source->fat_pct;
        $this->carbs_pct = (string) $source->carbs_pct;

        $times = $source->equivalents->pluck('meal_time')->unique()->values()->all();
        $this->mealTimes = $times ?: NutritionPlan::MEAL_TIMES;
        foreach ($source->equivalents as $row) {
            $index = array_search($row->meal_time, $this->mealTimes, true);
            $this->grid[$index][$row->smae_subgroup_code] = (string) $row->equivalents;
        }
    }

    #[Computed]
    public function subgroups(): Collection
    {
        return SmaeSubgroup::where('code', '!=', 'LIB')->orderBy('sort_order')->get()->keyBy('code');
    }

    #[Computed]
    public function formulas(): array
    {
        return EnergyCalculator::availableFor($this->age);
    }

    #[Computed]
    public function bmr(): ?float
    {
        if ($this->formula === 'manual') {
            return is_numeric($this->manual_bmr) ? round((float) $this->manual_bmr, 1) : null;
        }
        if (! $this->weight || ! $this->height || ! array_key_exists($this->formula, $this->formulas)) {
            return null;
        }

        return EnergyCalculator::bmr($this->formula, $this->patient->sex, $this->weight, $this->height, $this->age);
    }

    #[Computed]
    public function tdee(): ?float
    {
        if ($this->bmr === null || ! is_numeric($this->activity_factor)) {
            return null;
        }

        return EnergyCalculator::tdee($this->bmr, (float) $this->activity_factor, $this->include_thermic_effect);
    }

    #[Computed]
    public function target(): ?float
    {
        if ($this->tdee === null) {
            return null;
        }

        return round($this->tdee + (is_numeric($this->kcal_adjustment) ? (float) $this->kcal_adjustment : 0));
    }

    #[Computed]
    public function pctSum(): float
    {
        return round(collect([$this->protein_pct, $this->fat_pct, $this->carbs_pct])
            ->sum(fn ($v) => is_numeric($v) ? (float) $v : 0), 1);
    }

    #[Computed]
    public function goalGrams(): ?array
    {
        if ($this->target === null) {
            return null;
        }

        return PlanTotals::macroGrams($this->target, (float) $this->protein_pct, (float) $this->fat_pct, (float) $this->carbs_pct);
    }

    #[Computed]
    public function totals(): PlanTotals
    {
        return PlanTotals::fromGrid($this->grid, $this->subgroups);
    }

    /** Equivalentes por tiempo y subgrupo, con el nombre del tiempo como clave. */
    private function namedGrid(): array
    {
        $named = [];
        foreach ($this->mealTimes as $i => $time) {
            foreach ($this->grid[$i] ?? [] as $code => $value) {
                if (is_numeric($value) && (float) $value > 0) {
                    $named[$time][$code] = (float) $value;
                }
            }
        }

        return $named;
    }

    protected function rules(): array
    {
        return [
            'formula' => ['required', Rule::in(array_keys($this->formulas))],
            'manual_bmr' => ['required_if:formula,manual', 'nullable', 'numeric', 'between:300,6000'],
            'activity_factor' => ['required', 'numeric', 'between:1,2.5'],
            'include_thermic_effect' => ['boolean'],
            'kcal_adjustment' => ['required', 'numeric', 'between:-2000,2000'],
            'protein_pct' => ['required', 'numeric', 'between:0,100'],
            'fat_pct' => ['required', 'numeric', 'between:0,100'],
            'carbs_pct' => ['required', 'numeric', 'between:0,100'],
            'grid.*.*' => ['nullable', 'numeric', 'between:0,30'],
            'mealTimes.*' => ['required', 'string', 'max:40', 'distinct'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'formula' => 'fórmula',
            'manual_bmr' => 'GEB',
            'activity_factor' => 'factor de actividad',
            'kcal_adjustment' => 'ajuste',
            'protein_pct' => 'proteínas',
            'fat_pct' => 'lípidos',
            'carbs_pct' => 'hidratos de carbono',
            'grid.*.*' => 'equivalentes',
            'mealTimes.*' => 'tiempo de comida',
        ];
    }

    public function addMealTime(): void
    {
        $this->mealTimes[] = 'Tiempo '.(count($this->mealTimes) + 1);
    }

    public function removeMealTime(int $index): void
    {
        $times = [];
        $grid = [];
        foreach ($this->mealTimes as $i => $time) {
            if ($i === $index) {
                continue;
            }
            $times[] = $time;
            $grid[] = $this->grid[$i] ?? [];
        }
        $this->mealTimes = $times;
        $this->grid = $grid;
    }

    /**
     * Botón "Sugerir equivalentes": reparte la meta de kcal y macros entre los tiempos de comida
     * (cálculo determinista, sin IA). Reemplaza lo capturado; el nutriólogo lo ajusta después.
     */
    public function suggestEquivalents(): void
    {
        $this->resetErrorBag('grid');

        if ($this->target === null) {
            $this->addError('grid', 'Primero calcula la meta de energía: se necesitan peso y talla, o el GEB manual.');

            return;
        }
        if (abs($this->pctSum - 100) > 0.05) {
            $this->addError('grid', "Para sugerir, proteínas, lípidos e hidratos deben sumar 100 % (ahora suman {$this->pctSum} %).");

            return;
        }

        $this->grid = EquivalentSuggester::suggest(
            $this->target,
            (float) $this->protein_pct,
            (float) $this->fat_pct,
            (float) $this->carbs_pct,
            $this->mealTimes,
            $this->subgroups,
            (bool) $this->patient->is_vegetarian,
        );
        unset($this->totals);
    }

    /**
     * Guarda el plan. Con $withMenu ("Crear plan con platillos") también arma un menú de platillos
     * como borrador; si la tabla está vacía, primero sugiere los equivalentes.
     */
    public function save(bool $withMenu = false): void
    {
        if ($withMenu && $this->namedGrid() === []) {
            $this->suggestEquivalents();
        }

        try {
            $this->validatePlan();
        } catch (ValidationException $e) {
            // La alerta muestra el primer problema; el resto queda marcado en el formulario.
            $first = collect($e->errors())->flatten()->first();
            $this->dispatch('plan-progress:error', message: $first ?: 'Revisa los campos marcados en rojo.');
            throw $e;
        }

        $plan = DB::transaction(function () {
            // Solo un plan vigente por paciente: el anterior pasa a "Anterior".
            $this->patient->nutritionPlans()->where('status', 'active')->update(['status' => 'archived']);

            $plan = $this->patient->nutritionPlans()->create([
                'consultation_id' => $this->consultationId,
                'weight_kg' => $this->weight,
                'height_cm' => $this->height,
                'age_years' => $this->age,
                'formula' => $this->formula,
                'activity_factor' => (float) $this->activity_factor,
                'include_thermic_effect' => $this->include_thermic_effect,
                'bmr_kcal' => $this->bmr,
                'tdee_kcal' => $this->tdee,
                'kcal_adjustment' => (float) $this->kcal_adjustment,
                'target_kcal' => $this->target,
                'protein_pct' => (float) $this->protein_pct,
                'fat_pct' => (float) $this->fat_pct,
                'carbs_pct' => (float) $this->carbs_pct,
                'status' => 'active',
                'notes' => $this->notes !== '' ? $this->notes : null,
            ]);

            $order = 0;
            foreach ($this->namedGrid() as $time => $codes) {
                foreach ($codes as $code => $equivalents) {
                    $plan->equivalents()->create([
                        'meal_time' => $time,
                        'smae_subgroup_code' => $code,
                        'equivalents' => $equivalents,
                        'meal_order' => $order,
                    ]);
                }
                $order++;
            }

            return $plan;
        });

        if ($withMenu) {
            MenuBuilder::createFor($plan);
        }

        $this->dispatch('plan-progress:done',
            message: ($withMenu ? 'Plan y menú listos: ' : 'Plan guardado: ').number_format($plan->target_kcal).' kcal',
            url: route('plans.show', [$this->patient, $plan]),
        );
    }

    /** Validación de reglas + reglas clínicas que no caben en una regla simple. */
    private function validatePlan(): void
    {
        $this->validate();
        $errors = [];

        if ($this->formula !== 'manual' && (! $this->weight || ! $this->height)) {
            $errors['formula'] = 'Registra una consulta con peso y talla antes de calcular el plan.';
        }
        if (abs($this->pctSum - 100) > 0.05) {
            $errors['protein_pct'] = "Proteínas, lípidos e hidratos deben sumar 100 % (ahora suman {$this->pctSum} %).";
        }
        foreach ($this->grid as $i => $codes) {
            foreach ($codes as $code => $value) {
                if (is_numeric($value) && fmod((float) $value * 2, 1) != 0.0) {
                    $errors["grid.$i.$code"] = 'Usa múltiplos de 0.5.';
                }
            }
        }
        if ($this->namedGrid() === []) {
            $errors['grid'] = 'Captura al menos un equivalente.';
        }
        if ($this->target !== null && $this->target < 800) {
            $errors['kcal_adjustment'] = 'La meta queda por debajo de 800 kcal; revisa el ajuste.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }
}; ?>

@php
    $totals = $this->totals;
    $target = $this->target;
    $goal = $this->goalGrams;
    $badge = fn (?float $pct) => $pct === null ? 'text-zinc-400'
        : (\App\Nutrition\PlanTotals::isAdequate($pct) ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400');
    $num = fn ($v, $d = 0) => $v === null ? '—' : number_format($v, $d);
@endphp

<div class="flex w-full flex-col gap-6">
    <div>
        <flux:link :href="route('patients.show', $patient)" wire:navigate class="text-sm">← {{ $patient->name }}</flux:link>
        <flux:heading size="xl" level="1" class="mt-2">Nuevo plan de alimentación</flux:heading>
        <flux:text class="mt-1">
            {{ $age }} años · {{ $patient->sexLabel() }}
            @if ($weight) · {{ number_format($weight, 1) }} kg · {{ number_format($height, 1) }} cm (última medición) @endif
        </flux:text>
    </div>

    @if (! $weight && $formula !== 'manual')
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200">
            El paciente no tiene mediciones. <a class="underline" href="{{ route('consultations.create', $patient) }}" wire:navigate>Registra una consulta</a> con peso y talla para calcular el gasto energético.
        </div>
    @endif

    @if ($age < \App\Nutrition\EnergyCalculator::ADULT_AGE)
        <div class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200">
            Paciente menor de 18 años: las ecuaciones pediátricas (Schofield, FAO/OMS, IOM) aún no están en el sistema. Captura el GEB a mano.
        </div>
    @endif

    <form wire:submit="save" class="flex flex-col gap-6" novalidate>
        {{-- 1. Gasto energético --}}
        <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg">1. Gasto energético</flux:heading>
            <div class="mt-4 grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                <div class="lg:col-span-2">
                    <flux:select wire:model.live="formula" label="Ecuación del GEB">
                        @foreach ($this->formulas as $key => $f)
                            <flux:select.option value="{{ $key }}">{{ $f['label'] }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:text class="mt-1 text-xs">{{ $this->formulas[$formula]['note'] ?? '' }}</flux:text>
                </div>
                @if ($formula === 'manual')
                    <flux:input wire:model.live.debounce.400ms="manual_bmr" label="GEB (kcal)" type="number" step="1" />
                @endif
                <div>
                    <flux:input wire:model.live.debounce.400ms="activity_factor" label="Factor de actividad" type="number" step="0.025" list="activity-levels" />
                    <datalist id="activity-levels">
                        @foreach (\App\Nutrition\EnergyCalculator::ACTIVITY_LEVELS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </datalist>
                    <flux:text class="mt-1 text-xs">1.2 sedentario · 1.375 ligera · 1.55 moderada · 1.725 intensa · 1.9 muy intensa</flux:text>
                </div>
                <div class="flex items-end pb-2">
                    <flux:checkbox wire:model.live="include_thermic_effect" label="Sumar efecto térmico (10 %)" />
                </div>
                <flux:input wire:model.live.debounce.400ms="kcal_adjustment" label="Ajuste (kcal)" type="number" step="50" description="Negativo para déficit, positivo para superávit." />
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-3">
                <div class="rounded-lg bg-zinc-50 p-3 dark:bg-zinc-900">
                    <div class="text-xs text-zinc-500">GEB</div>
                    <div class="text-xl font-semibold tabular-nums" data-test="bmr">{{ $num($this->bmr) }} kcal</div>
                </div>
                <div class="rounded-lg bg-zinc-50 p-3 dark:bg-zinc-900">
                    <div class="text-xs text-zinc-500">GET = GEB × {{ $activity_factor ?: '—' }}{{ $include_thermic_effect ? ' + 10 %' : '' }}</div>
                    <div class="text-xl font-semibold tabular-nums" data-test="tdee">{{ $num($this->tdee) }} kcal</div>
                </div>
                <div class="rounded-lg bg-emerald-50 p-3 dark:bg-emerald-950">
                    <div class="text-xs text-emerald-700 dark:text-emerald-300">Meta del plan</div>
                    <div class="text-xl font-semibold tabular-nums text-emerald-800 dark:text-emerald-200" data-test="target">{{ $num($target) }} kcal</div>
                </div>
            </div>
            @error('formula') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
        </section>

        {{-- 2. Macronutrimentos --}}
        <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg">2. Distribución de macronutrimentos</flux:heading>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                @foreach (['protein_pct' => ['Proteínas', 'protein'], 'fat_pct' => ['Lípidos', 'fat'], 'carbs_pct' => ['Hidratos de carbono', 'carbs']] as $field => [$label, $key])
                    <div>
                        <flux:input wire:model.live.debounce.400ms="{{ $field }}" label="{{ $label }} (%)" type="number" step="1" />
                        <flux:text class="mt-1 text-xs">Meta: {{ $goal ? number_format($goal[$key], 1).' g' : '—' }}</flux:text>
                    </div>
                @endforeach
            </div>
            <p class="mt-2 text-sm {{ abs($this->pctSum - 100) <= 0.05 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                Suma: {{ $this->pctSum }} %
            </p>
        </section>

        {{-- 3. Equivalentes por tiempo de comida --}}
        <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:heading size="lg">3. Equivalentes del SMAE por tiempo de comida</flux:heading>
                <div class="flex flex-wrap gap-2">
                    <flux:button size="sm" icon="sparkles" wire:click="suggestEquivalents" data-test="suggest-equivalents">Sugerir equivalentes</flux:button>
                    <flux:button size="sm" variant="ghost" icon="plus" wire:click="addMealTime">Tiempo de comida</flux:button>
                </div>
            </div>
            <flux:text class="mt-1 text-sm">Captura en múltiplos de 0.5, o usa «Sugerir equivalentes» para partir de una propuesta calculada con tu meta y ajustarla. Las sumas usan el aporte promedio de la tabla 2 del SMAE.</flux:text>
            @error('grid') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror

            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-zinc-500">
                            <th class="sticky left-0 bg-white py-2 pr-3 dark:bg-zinc-800">Grupo</th>
                            @foreach ($mealTimes as $i => $time)
                                <th class="min-w-24 px-1 py-2" wire:key="mt-{{ $i }}">
                                    <div class="flex items-center gap-1">
                                        <input wire:model.blur="mealTimes.{{ $i }}" class="w-full rounded border border-transparent bg-transparent px-1 py-0.5 text-xs font-medium hover:border-zinc-300 focus:border-emerald-500 dark:hover:border-zinc-600" aria-label="Nombre del tiempo de comida" />
                                        @if (count($mealTimes) > 1)
                                            <button type="button" wire:click="removeMealTime({{ $i }})" class="text-zinc-400 hover:text-red-600" aria-label="Quitar {{ $time }}">×</button>
                                        @endif
                                    </div>
                                </th>
                            @endforeach
                            <th class="px-2 py-2 text-right">Total</th>
                            <th class="px-2 py-2 text-right">kcal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->subgroups as $code => $sg)
                            @if ($sg->is_combined && $loop->first === false && ! $this->subgroups->values()[$loop->index - 1]->is_combined)
                                <tr><td colspan="{{ count($mealTimes) + 3 }}" class="pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-zinc-500">Grupos combinados (opcional)</td></tr>
                            @endif
                            @php $rowTotal = $totals->bySubgroup[$code] ?? 0; @endphp
                            <tr wire:key="row-{{ $code }}" class="border-t border-zinc-100 dark:border-zinc-700/60 {{ $rowTotal > 0 ? 'bg-emerald-50/50 dark:bg-emerald-950/30' : '' }}">
                                <td class="sticky left-0 bg-white py-1 pr-3 dark:bg-zinc-800">
                                    <div class="font-medium">{{ $sg->label }}</div>
                                    <div class="text-xs text-zinc-500">{{ number_format($sg->kcal, 0) }} kcal · P {{ $sg->protein_g + 0 }} · L {{ $sg->fat_g + 0 }} · HC {{ $sg->carbs_g + 0 }}</div>
                                </td>
                                @foreach ($mealTimes as $i => $time)
                                    <td class="px-1 py-1">
                                        <input type="number" min="0" step="0.5" inputmode="decimal"
                                            wire:model.live.debounce.500ms="grid.{{ $i }}.{{ $code }}"
                                            aria-label="{{ $sg->label }}, {{ $time }}"
                                            class="w-full min-w-16 rounded-md border px-2 py-1 text-right tabular-nums dark:bg-zinc-900 {{ $errors->has("grid.$i.$code") ? 'border-red-500' : 'border-zinc-200 dark:border-zinc-600' }}" />
                                    </td>
                                @endforeach
                                <td class="px-2 py-1 text-right font-medium tabular-nums">{{ $rowTotal ? $rowTotal + 0 : '' }}</td>
                                <td class="px-2 py-1 text-right tabular-nums text-zinc-500">{{ $rowTotal ? number_format($rowTotal * $sg->kcal) : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- 4. Comparación con la meta --}}
        @php
            $rows = [
                ['Energía', $totals->kcal, $target, 'kcal', 0],
                ['Proteínas', $totals->protein, $goal['protein'] ?? null, 'g', 1],
                ['Lípidos', $totals->fat, $goal['fat'] ?? null, 'g', 1],
                ['Hidratos de carbono', $totals->carbs, $goal['carbs'] ?? null, 'g', 1],
            ];
        @endphp
        <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="adequacy">
            <flux:heading size="lg">4. Plan contra la meta</flux:heading>
            <flux:text class="mt-1 text-sm">Adecuación recomendada: 95 % a 105 %.</flux:text>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($rows as [$label, $actual, $goalValue, $unit, $dec])
                    @php $pct = $goalValue ? \App\Nutrition\PlanTotals::adequacy($actual, $goalValue) : null; @endphp
                    <div class="rounded-lg bg-zinc-50 p-3 dark:bg-zinc-900">
                        <div class="text-xs text-zinc-500">{{ $label }}</div>
                        <div class="text-lg font-semibold tabular-nums">{{ number_format($actual, $dec) }} <span class="text-sm font-normal text-zinc-500">/ {{ $num($goalValue, $dec) }} {{ $unit }}</span></div>
                        <div class="text-sm font-medium tabular-nums {{ $badge($pct) }}">{{ $pct !== null ? $pct.' %' : '—' }}</div>
                    </div>
                @endforeach
            </div>
        </section>

        <flux:textarea wire:model="notes" label="Notas del plan" rows="2" placeholder="Indicaciones generales, hidratación, horarios…" />

        <div class="flex gap-3">
            <flux:button variant="primary" type="submit" data-test="save-plan"
                x-on:click="$dispatch('plan-progress:start', { tipo: 'plan' })">
                Guardar plan
            </flux:button>
            <flux:button type="button" icon="cake" data-test="save-plan-with-menu"
                x-on:click="$dispatch('plan-progress:start', { tipo: 'platillos' })"
                wire:click="save(true)">
                Crear plan con platillos
            </flux:button>
            <flux:button variant="ghost" :href="route('patients.show', $patient)" wire:navigate>Cancelar</flux:button>
        </div>
    </form>
</div>
