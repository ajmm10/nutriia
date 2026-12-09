<?php

use App\Models\Food;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Nutrition\Ai\MenuValidation;
use App\Nutrition\Ai\MenuValidator;
use App\Nutrition\PlanTotals;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Revisión de un menú: el nutriólogo ajusta alimentos y nombres de platillo,
 * el sistema vuelve a validar contra el plan y solo un menú válido se puede aprobar.
 * "La IA sugiere, el nutriólogo decide."
 */
new #[Title('Revisar menú')] class extends Component {
    public Patient $patient;

    public NutritionPlan $plan;

    public Menu $menu;

    /** Nombre editable del platillo de cada tiempo: id de MenuMeal => nombre. */
    public array $dishNames = [];

    /** Alimento que se está cambiando (id de MenuItem) y su reemplazo elegido. */
    public ?int $changing = null;

    public ?int $replacement = null;

    public function mount(Patient $patient, NutritionPlan $plan, Menu $menu): void
    {
        // Las rutas usan scoped bindings; esto es una segunda barrera.
        abort_unless($plan->patient_id === $patient->id && $menu->nutrition_plan_id === $plan->id, 404);
        Gate::authorize('view', $plan);

        $this->patient = $patient;
        $this->plan = $plan->load('equivalents');
        $this->menu = $menu->load('meals.items.food');
        $this->dishNames = $this->menu->meals->mapWithKeys(fn ($meal) => [$meal->id => (string) $meal->dish_name])->all();
    }

    #[Computed]
    public function validator(): MenuValidator
    {
        return MenuValidator::forPlan($this->plan);
    }

    #[Computed]
    public function validation(): MenuValidation
    {
        return $this->validator->validateMenu($this->menu);
    }

    public function isDraft(): bool
    {
        return $this->menu->status === 'draft';
    }

    /**
     * Alimentos que pueden sustituir a un alimento del menú: permitidos para el paciente y que cuentan
     * para el mismo código del plan en ese tiempo (mismo subgrupo o miembros del grupo combinado).
     *
     * @return Collection<int, Food>
     */
    public function optionsFor(MenuItem $item): Collection
    {
        $validator = $this->validator;
        $food = $validator->foods->get($item->food_id);
        $meal = $this->menu->meals->firstWhere('id', $item->menu_meal_id);
        if ($food === null || $meal === null) {
            return collect();
        }

        if ($food->smae_subgroup_code === MenuValidator::FREE_CODE) {
            $members = [MenuValidator::FREE_CODE];
        } else {
            $code = $validator->planCodeFor($food, $validator->plan[$meal->meal_time] ?? []);
            if ($code === null) {
                return collect();
            }
            $members = $validator->memberCodes($code);
        }

        $yucateco = $validator->region === 'yucateco';

        return $validator->allowedFoods()
            ->filter(fn (Food $f) => in_array($f->smae_subgroup_code, $members, true) && $f->id !== $food->id)
            ->sortBy([
                fn (Food $a, Food $b) => $yucateco ? (($b->region === 'yucateco') <=> ($a->region === 'yucateco')) : 0,
                fn (Food $a, Food $b) => strcoll($a->name, $b->name),
            ])
            ->values();
    }

    public function startChange(int $itemId): void
    {
        $this->ensureEditable();
        $this->findItem($itemId);
        $this->changing = $itemId;
        $this->replacement = null;
        $this->resetErrorBag();
    }

    public function cancelChange(): void
    {
        $this->changing = null;
        $this->replacement = null;
        $this->resetErrorBag();
    }

    /** Cambia el alimento conservando los mismos equivalentes. */
    public function applyChange(): void
    {
        $this->ensureEditable();
        $item = $this->findItem((int) $this->changing);

        $allowedIds = $this->optionsFor($item)->pluck('id')->all();
        if (! in_array((int) $this->replacement, $allowedIds, true)) {
            $this->addError('replacement', 'Elige un alimento de la lista.');

            return;
        }

        $item->update(['food_id' => (int) $this->replacement]);
        $this->markEdited();
        $this->cancelChange();
        $this->refreshMenu();
    }

    public function saveDish(int $mealId): void
    {
        $this->ensureEditable();
        $meal = $this->menu->meals->firstWhere('id', $mealId);
        abort_if($meal === null, 404);

        $this->validate(["dishNames.{$mealId}" => ['required', 'string', 'max:255']], [], ["dishNames.{$mealId}" => 'nombre del platillo']);

        $name = trim($this->dishNames[$mealId]);
        if ($name !== $meal->dish_name) {
            $meal->update(['dish_name' => $name]);
            $this->markEdited();
            $this->refreshMenu();
        }
    }

    public function approve(): void
    {
        $this->ensureEditable();
        if (! $this->validation->valid) {
            $this->addError('approve', 'El menú no cumple con el plan: corrige los errores antes de aprobarlo.');

            return;
        }

        $this->menu->update(['status' => 'approved', 'approved_at' => now()]);
        $this->cancelChange();
        $this->refreshMenu();
    }

    public function discard(): void
    {
        $this->ensureEditable();
        $this->menu->delete();

        $this->redirectRoute('plans.show', [$this->patient, $this->plan], navigate: true);
    }

    private function ensureEditable(): void
    {
        Gate::authorize('update', $this->plan);
        abort_unless($this->isDraft(), 403, 'Un menú aprobado ya no se puede editar.');
    }

    private function findItem(int $itemId): MenuItem
    {
        $item = $this->menu->meals->flatMap->items->firstWhere('id', $itemId);
        abort_if($item === null, 404);

        return $item;
    }

    /** Cualquier cambio del nutriólogo a un menú de IA queda registrado (métrica del piloto). */
    private function markEdited(): void
    {
        if ($this->menu->origin === 'ai' && ! $this->menu->edited_after_ai) {
            $this->menu->update(['edited_after_ai' => true]);
        }
    }

    private function refreshMenu(): void
    {
        $this->menu->load('meals.items.food');
        unset($this->validation);
    }
}; ?>

@php
    $validation = $this->validation;
    $draft = $this->isDraft();
    $goal = $plan->macroGrams();
    $rows = [
        ['Energía', $validation->kcal, $plan->target_kcal, 'kcal', 0],
        ['Proteínas', $validation->protein, $goal['protein'], 'g', 1],
        ['Lípidos', $validation->fat, $goal['fat'], 'g', 1],
        ['Hidratos de carbono', $validation->carbs, $goal['carbs'], 'g', 1],
    ];
    $badge = match (true) {
        ! $draft => ['Aprobado el '.$menu->approved_at?->translatedFormat('j \d\e F \d\e Y, H:i'), 'green'],
        $menu->origin === 'ai' => ['Borrador generado con IA', 'violet'],
        default => ['Borrador de platillos', 'amber'],
    };
@endphp

<div class="flex w-full min-w-0 flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <flux:link :href="route('plans.show', [$patient, $plan])" wire:navigate class="text-sm">← Plan de {{ $patient->name }}</flux:link>
            <flux:heading size="xl" level="1" class="mt-2 break-words">Menú · {{ $patient->name }}</flux:heading>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <flux:badge :color="$badge[1]" size="sm" data-test="menu-badge">{{ $badge[0] }}</flux:badge>
                @if ($menu->origin === 'ai' && $menu->edited_after_ai)
                    <flux:badge color="zinc" size="sm">Ajustado por ti</flux:badge>
                @endif
                <flux:text class="text-sm">Plan de {{ number_format($plan->target_kcal) }} kcal</flux:text>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($draft)
                <flux:button variant="primary" icon="check" wire:click="approve"
                    wire:confirm="¿Aprobar este menú? Ya no podrá editarse."
                    :disabled="! $validation->valid" data-test="approve-menu">
                    Aprobar menú
                </flux:button>
                <flux:button variant="danger" icon="trash" wire:click="discard"
                    wire:confirm="¿Descartar este borrador? Se borrará el menú." data-test="discard-menu">
                    Descartar borrador
                </flux:button>
            @else
                <flux:button variant="primary" icon="printer" :href="route('plans.print', [$patient, $plan])" target="_blank" data-test="print-plan">
                    Imprimir plan
                </flux:button>
            @endif
        </div>
    </div>

    @if ($draft)
        <flux:callout icon="information-circle" color="zinc">
            <flux:callout.text>
                La IA sugiere, tú decides. Puedes cambiar alimentos por otros del mismo grupo (se conservan los equivalentes)
                y renombrar los platillos. Cada cambio se vuelve a validar contra el plan.
            </flux:callout.text>
        </flux:callout>
    @endif

    @if (! $validation->valid)
        <flux:callout icon="x-circle" color="red" data-test="menu-errors">
            <flux:callout.heading>El menú no cumple con el plan; no se puede aprobar</flux:callout.heading>
            <flux:callout.text>
                <ul class="mt-1 list-disc space-y-0.5 ps-5">
                    @foreach ($validation->errors as $error)
                        <li class="break-words">{{ $error }}</li>
                    @endforeach
                </ul>
            </flux:callout.text>
        </flux:callout>
    @endif
    @error('approve') <flux:text class="text-sm text-red-600 dark:text-red-400">{{ $message }}</flux:text> @enderror

    @if ($validation->warnings !== [])
        <flux:callout icon="exclamation-triangle" color="amber" data-test="menu-warnings">
            <flux:callout.heading>Conviene revisar</flux:callout.heading>
            <flux:callout.text>
                <ul class="mt-1 list-disc space-y-0.5 ps-5">
                    @foreach ($validation->warnings as $warning)
                        <li class="break-words">{{ $warning }}</li>
                    @endforeach
                </ul>
            </flux:callout.text>
        </flux:callout>
    @endif

    <section class="grid gap-4 lg:grid-cols-2">
        @foreach ($menu->meals as $meal)
            <div wire:key="meal-{{ $meal->id }}" class="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-xs font-medium uppercase tracking-wide text-emerald-700 dark:text-emerald-300">{{ $meal->meal_time }}</div>
                @if ($draft)
                    <div class="mt-1">
                        <flux:input size="sm" wire:model="dishNames.{{ $meal->id }}" wire:change="saveDish({{ $meal->id }})"
                            aria-label="Nombre del platillo de {{ $meal->meal_time }}" data-test="dish-name-{{ $meal->id }}" />
                        @error('dishNames.'.$meal->id) <flux:text class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</flux:text> @enderror
                    </div>
                @else
                    <div class="mt-0.5 break-words font-semibold">{{ $meal->dish_name }}</div>
                @endif

                <ul class="mt-3 divide-y divide-zinc-100 text-sm dark:divide-zinc-700/60">
                    @foreach ($meal->items as $item)
                        <li wire:key="item-{{ $item->id }}" class="py-2">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                <span class="min-w-0 break-words font-medium">{{ $item->food->name }}</span>
                                <span class="flex items-center gap-2 whitespace-nowrap text-zinc-500 dark:text-zinc-400">
                                    <span>{{ $item->food->portionFor($item->equivalents) }}</span>
                                    <span class="tabular-nums">· {{ MenuValidator::fmt($item->equivalents) }} eq.</span>
                                    @if ($draft && $changing !== $item->id)
                                        <flux:button size="xs" variant="ghost" icon="arrows-right-left" wire:click="startChange({{ $item->id }})" data-test="change-{{ $item->id }}">
                                            Cambiar
                                        </flux:button>
                                    @endif
                                </span>
                            </div>

                            @if ($draft && $changing === $item->id)
                                @php $options = $this->optionsFor($item); @endphp
                                <div class="mt-2 flex flex-col gap-2 rounded-lg bg-zinc-50 p-3 sm:flex-row sm:items-start dark:bg-zinc-900">
                                    <div class="min-w-0 flex-1">
                                        @if ($options->isEmpty())
                                            <flux:text class="text-sm">No hay otros alimentos permitidos de este grupo para el paciente.</flux:text>
                                        @else
                                            <flux:select size="sm" wire:model="replacement" placeholder="Elige un alimento…" aria-label="Alimento de reemplazo" data-test="replacement">
                                                @foreach ($options as $option)
                                                    <flux:select.option :value="$option->id" wire:key="opt-{{ $item->id }}-{{ $option->id }}">
                                                        {{ $option->name }}{{ $option->region === 'yucateco' ? ' (yucateco)' : '' }} — {{ $option->portionFor($item->equivalents) }}
                                                    </flux:select.option>
                                                @endforeach
                                            </flux:select>
                                            @error('replacement') <flux:text class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</flux:text> @enderror
                                        @endif
                                    </div>
                                    <div class="flex gap-2">
                                        @if ($options->isNotEmpty())
                                            <flux:button size="sm" variant="primary" wire:click="applyChange" data-test="apply-change">Cambiar</flux:button>
                                        @endif
                                        <flux:button size="sm" wire:click="cancelChange">Cancelar</flux:button>
                                    </div>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </section>

    <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading size="lg">Menú contra la meta</flux:heading>
        <flux:text class="mt-1 text-sm">Calculado por el sistema con el aporte de cada alimento del SMAE (la IA no calcula).</flux:text>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($rows as [$label, $actual, $goalValue, $unit, $dec])
                @php $pct = PlanTotals::adequacy($actual, $goalValue); @endphp
                <div class="rounded-lg bg-zinc-50 p-3 dark:bg-zinc-900">
                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $label }}</div>
                    <div class="text-lg font-semibold tabular-nums">{{ number_format($actual, $dec) }} <span class="text-sm font-normal text-zinc-500 dark:text-zinc-400">/ {{ number_format($goalValue, $dec) }} {{ $unit }}</span></div>
                    <div class="text-sm font-medium tabular-nums {{ PlanTotals::isAdequate($pct) ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">{{ $pct }} %</div>
                </div>
            @endforeach
        </div>
    </section>
</div>
