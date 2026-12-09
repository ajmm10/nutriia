<?php

use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Models\SmaeSubgroup;
use App\Models\Menu;
use App\Nutrition\Ai\AiMenuException;
use App\Nutrition\Ai\AiMenuGenerator;
use App\Nutrition\MenuBuilder;
use App\Nutrition\PlanTotals;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Plan de alimentación')] class extends Component {
    public Patient $patient;

    public NutritionPlan $plan;

    /** Cada "Generar otro menú" pide la siguiente variante. */
    public int $variant = 0;

    public function mount(Patient $patient, NutritionPlan $plan): void
    {
        abort_unless($plan->patient_id === $patient->id, 404);
        Gate::authorize('view', $plan);

        $this->patient = $patient;
        $this->plan = $plan->load('equivalents');
    }

    /** Menú destacado: el aprobado más reciente; si no hay, el borrador más reciente. */
    #[Computed]
    public function menu(): ?Menu
    {
        return $this->plan->menus()->with('meals.items.food')->where('status', 'approved')->latest('approved_at')->latest('id')->first()
            ?? $this->plan->menus()->with('meals.items.food')->latest('id')->first();
    }

    /** Todos los menús del plan (IA y platillos), del más reciente al más antiguo. */
    #[Computed]
    public function menus()
    {
        return $this->plan->menus()->latest('id')->get();
    }

    /** "Crear menú de platillos" / "Generar otro menú": reemplaza solo el borrador de platillos anterior. */
    public function buildMenu(): void
    {
        Gate::authorize('update', $this->plan);

        if ($this->plan->menus()->where('origin', 'auto')->exists()) {
            $this->variant++;
        }
        MenuBuilder::createFor($this->plan, $this->variant);
        unset($this->menu, $this->menus);
    }

    /** "Proponer menú con IA": la IA sugiere, el sistema valida y el nutriólogo revisa antes de aprobar. */
    public function proposeAiMenu(AiMenuGenerator $generator): void
    {
        Gate::authorize('update', $this->plan);
        set_time_limit(120);

        try {
            $result = $generator->generate($this->plan);
        } catch (AiMenuException $e) {
            $this->dispatch('plan-progress:error', message: $e->getMessage());

            return;
        }

        if (! $result->valid) {
            $errors = array_slice($result->errors, 0, 3);
            $more = count($result->errors) - count($errors);
            $this->dispatch('plan-progress:error', message: 'La IA no logró un menú que cumpla con el plan, ni después de corregirlo. No se guardó nada; intenta de nuevo o usa el menú de platillos. '
                .'Detalle: '.implode(' · ', $errors).($more > 0 ? " (y {$more} más)" : ''));

            return;
        }

        unset($this->menu, $this->menus);
        $this->dispatch('plan-progress:done',
            message: 'Menú listo para tu revisión',
            url: route('menus.review', [$this->patient, $this->plan, $result->menu]),
        );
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

    <section class="rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="menu-section">
        <div class="flex flex-wrap items-center justify-between gap-3 p-4">
            <div class="min-w-0">
                <flux:heading size="lg">Menús</flux:heading>
                <flux:text class="mt-1 text-sm">Crea un menú de platillos de Mérida con reglas fijas, o pide a la IA que proponga uno. Tú lo revisas y lo apruebas.</flux:text>
            </div>
            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" icon="arrow-path" wire:click="buildMenu" data-test="build-menu">
                    {{ $this->menus->contains('origin', 'auto') ? 'Generar otro menú de platillos' : 'Crear menú de platillos' }}
                </flux:button>
                <flux:button size="sm" variant="primary" icon="sparkles"
                    x-on:click="$dispatch('plan-progress:start', { tipo: 'menu' })"
                    wire:click="proposeAiMenu" wire:loading.attr="disabled" wire:target="proposeAiMenu"
                    data-test="propose-ai-menu">
                    Proponer menú con IA
                </flux:button>
            </div>
        </div>

        @if ($this->menu)
            @php $featured = $this->menu; @endphp
            <div class="border-t border-zinc-200 p-4 dark:border-zinc-700" data-test="featured-menu">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading>{{ $featured->origin === 'ai' ? 'Menú con IA' : 'Menú de platillos' }}</flux:heading>
                        <flux:badge size="sm" :color="$featured->status === 'approved' ? 'green' : 'amber'">{{ $featured->status === 'approved' ? 'Aprobado' : 'Borrador' }}</flux:badge>
                    </div>
                    <flux:link :href="route('menus.review', [$patient, $plan, $featured])" wire:navigate class="text-sm">
                        {{ $featured->status === 'approved' ? 'Ver' : 'Revisar y aprobar' }} →
                    </flux:link>
                </div>
                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($featured->meals as $meal)
                        <div wire:key="meal-{{ $meal->id }}" class="min-w-0 rounded-lg bg-zinc-50 p-3 dark:bg-zinc-900">
                            <div class="text-xs font-medium uppercase tracking-wide text-emerald-700 dark:text-emerald-300">{{ $meal->meal_time }}</div>
                            <div class="mt-0.5 break-words font-semibold">{{ $meal->dish_name }}</div>
                            <ul class="mt-2 space-y-0.5 text-sm">
                                @foreach ($meal->items as $item)
                                    <li class="flex justify-between gap-3">
                                        <span class="min-w-0 break-words">{{ $item->food->name }}</span>
                                        <span class="whitespace-nowrap text-zinc-500">{{ $item->food->portionFor($item->equivalents) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
                <p class="mt-3 text-xs text-zinc-500">Cada alimento cubre exactamente los equivalentes del plan.</p>
            </div>

            <div class="overflow-x-auto border-t border-zinc-200 dark:border-zinc-700">
                <table class="min-w-full text-sm" data-test="menu-list">
                    <thead class="bg-zinc-50 text-left text-xs text-zinc-500 dark:bg-zinc-900">
                        <tr>
                            <th class="px-4 py-2">Origen</th>
                            <th class="px-3 py-2">Estado</th>
                            <th class="px-3 py-2">Fecha</th>
                            <th class="px-4 py-2 text-right"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700/60">
                        @foreach ($this->menus as $row)
                            <tr wire:key="menu-row-{{ $row->id }}">
                                <td class="px-4 py-2">{{ $row->origin === 'ai' ? 'IA' : 'Platillos' }}</td>
                                <td class="px-3 py-2">{{ $row->status === 'approved' ? 'Aprobado' : 'Borrador' }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-zinc-500">{{ ($row->approved_at ?? $row->created_at)->translatedFormat('j M Y, H:i') }}</td>
                                <td class="px-4 py-2 text-right">
                                    <flux:link :href="route('menus.review', [$patient, $plan, $row])" wire:navigate>Revisar</flux:link>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="border-t border-zinc-200 p-4 text-sm text-zinc-500 dark:border-zinc-700">Aún no hay menú para este plan.</p>
        @endif
    </section>
</div>
