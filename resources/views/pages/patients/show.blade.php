<?php

use App\Models\Food;
use App\Models\Patient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Expediente')] class extends Component {
    public Patient $patient;

    // Formulario para excluir alimentos
    public string $foodSearch = '';
    public ?int $foodId = null;
    public string $reason = 'allergy';

    public function mount(Patient $patient): void
    {
        // Primera capa: el global scope ya devolvió 404 si el paciente no es tuyo.
        // Segunda capa: la policy.
        Gate::authorize('view', $patient);
        $this->patient = $patient;
    }

    /** Consultas con su medición, de la más reciente a la más antigua. */
    #[Computed]
    public function consultations(): Collection
    {
        return $this->patient->consultations()->with('measurement')->get();
    }

    /** Mediciones en orden cronológico (para la gráfica y el cambio de peso). */
    #[Computed]
    public function history(): Collection
    {
        return $this->consultations->filter(fn ($c) => $c->measurement)->reverse()->values();
    }

    #[Computed]
    public function plans(): Collection
    {
        return $this->patient->nutritionPlans()->get();
    }

    #[Computed]
    public function excluded(): Collection
    {
        return $this->patient->excludedFoods()->with('subgroup')->orderBy('name')->get();
    }

    #[Computed]
    public function foodResults(): Collection
    {
        if (mb_strlen($this->foodSearch) < 2) {
            return collect();
        }

        return Food::query()
            ->where('name', 'like', '%'.$this->foodSearch.'%')
            ->where('smae_subgroup_code', '!=', 'LIB')
            ->whereNotIn('id', $this->excluded->pluck('id'))
            ->orderBy('name')
            ->limit(8)
            ->get();
    }

    public function updatedFoodSearch(): void
    {
        // Si vuelve a escribir, se descarta el alimento elegido antes.
        $this->foodId = null;
    }

    public function selectFood(int $id): void
    {
        $this->foodId = $id;
        $this->foodSearch = Food::find($id)?->name ?? '';
    }

    public function excludeFood(): void
    {
        Gate::authorize('update', $this->patient);

        $this->validate([
            'foodId' => ['required', 'integer', Rule::exists('foods', 'id')],
            'reason' => ['required', Rule::in(array_keys(Patient::EXCLUSION_REASONS))],
        ], [
            'foodId.required' => 'Elige un alimento de la lista.',
        ]);

        $this->patient->excludedFoods()->syncWithoutDetaching([$this->foodId => ['reason' => $this->reason]]);

        $this->reset('foodSearch', 'foodId');
        unset($this->excluded);
    }

    public function removeExcluded(int $foodId): void
    {
        Gate::authorize('update', $this->patient);
        $this->patient->excludedFoods()->detach($foodId);
        unset($this->excluded);
    }

    public function deletePatient(): void
    {
        Gate::authorize('delete', $this->patient);
        // Borrado lógico: el historial se conserva.
        $this->patient->delete();

        session()->flash('status', 'Paciente eliminado.');
        $this->redirectRoute('patients.index', navigate: true);
    }
}; ?>

@php
    $latest = $this->history->last()?->measurement;
    $first = $this->history->first()?->measurement;
    $weightChange = $latest && $first && $this->history->count() > 1 ? round($latest->weight_kg - $first->weight_kg, 1) : null;
@endphp

<div class="flex w-full flex-col gap-6">
    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    {{-- Encabezado --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-center gap-4">
            <span class="flex size-14 items-center justify-center rounded-full bg-emerald-100 text-lg font-semibold text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200">{{ $patient->initials() }}</span>
            <div>
                <flux:link :href="route('patients.index')" wire:navigate class="text-sm">← Pacientes</flux:link>
                <flux:heading size="xl" level="1">{{ $patient->name }}</flux:heading>
                <flux:text>
                    {{ $patient->age() }} años · {{ $patient->sexLabel() }}
                    @if ($patient->goal) · {{ $patient->goal }} @endif
                </flux:text>
                <div class="mt-2 flex flex-wrap gap-2 text-xs">
                    @if ($patient->is_vegetarian)
                        <span class="rounded-full bg-lime-100 px-2 py-0.5 font-medium text-lime-800 dark:bg-lime-900 dark:text-lime-200">Ovolactovegetariano</span>
                    @endif
                    @if ($patient->region_preference === 'yucateco')
                        <span class="rounded-full bg-amber-100 px-2 py-0.5 font-medium text-amber-800 dark:bg-amber-900 dark:text-amber-200">Comida yucateca</span>
                    @endif
                    @foreach ($this->excluded->where('pivot.reason', 'allergy') as $food)
                        <span class="rounded-full bg-red-100 px-2 py-0.5 font-medium text-red-800 dark:bg-red-900 dark:text-red-200">Alergia: {{ $food->name }}</span>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="flex gap-2">
            <flux:button :href="route('patients.edit', $patient)" wire:navigate icon="pencil-square">Editar datos</flux:button>
            <flux:button variant="primary" icon="plus" :href="route('consultations.create', $patient)" wire:navigate data-test="new-consultation">Nueva consulta</flux:button>
        </div>
    </div>

    {{-- Indicadores de la última medición --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text class="text-sm">Peso actual</flux:text>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ $latest ? number_format($latest->weight_kg, 1).' kg' : '—' }}</div>
            @if ($weightChange !== null)
                <div class="text-sm {{ $weightChange <= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                    {{ $weightChange > 0 ? '+' : '' }}{{ number_format($weightChange, 1) }} kg desde la primera consulta
                </div>
            @endif
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text class="text-sm">IMC</flux:text>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ $latest?->bmi() ?? '—' }}</div>
            <div class="text-sm text-zinc-500">{{ $latest?->bmiCategory() }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text class="text-sm">Cintura</flux:text>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ $latest?->waist_cm ? number_format($latest->waist_cm, 1).' cm' : '—' }}</div>
            @if ($latest?->waistHipRatio())
                <div class="text-sm text-zinc-500">Índice cintura-cadera {{ $latest->waistHipRatio() }}</div>
            @endif
        </div>
        <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:text class="text-sm">% de grasa</flux:text>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ $latest?->body_fat_pct ? number_format($latest->body_fat_pct, 1).' %' : '—' }}</div>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="flex min-w-0 flex-col gap-6 lg:col-span-2">
            {{-- Evolución del peso --}}
            @if ($this->history->count() > 1)
                @php
                    $weights = $this->history->map(fn ($c) => $c->measurement->weight_kg);
                    $min = $weights->min() - 1; $max = $weights->max() + 1; $range = max($max - $min, 0.1);
                    $n = $weights->count();
                    $points = $weights->values()->map(fn ($w, $i) => [round(40 + $i * (520 / max($n - 1, 1)), 1), round(150 - (($w - $min) / $range) * 120, 1)]);
                @endphp
                <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:heading size="lg">Evolución del peso</flux:heading>
                    <svg viewBox="0 0 600 180" class="mt-2 w-full" role="img" aria-label="Gráfica de peso por consulta">
                        <polyline fill="none" stroke="currentColor" stroke-width="2.5" class="text-emerald-600"
                            points="{{ $points->map(fn ($p) => implode(',', $p))->implode(' ') }}" />
                        @foreach ($points as $i => [$x, $y])
                            <circle cx="{{ $x }}" cy="{{ $y }}" r="4" class="fill-emerald-600" />
                            <text x="{{ $x }}" y="{{ $y - 10 }}" text-anchor="middle" class="fill-zinc-600 text-[12px] dark:fill-zinc-300">{{ number_format($weights[$i], 1) }}</text>
                            <text x="{{ $x }}" y="174" text-anchor="middle" class="fill-zinc-400 text-[11px]">{{ $this->history[$i]->consulted_at->translatedFormat('j M') }}</text>
                        @endforeach
                    </svg>
                </section>
            @endif

            {{-- Consultas --}}
            <section class="rounded-xl border border-zinc-200 dark:border-zinc-700">
                <div class="flex items-center justify-between p-4">
                    <flux:heading size="lg">Consultas</flux:heading>
                    <flux:text class="text-sm">{{ $this->consultations->count() }} en total</flux:text>
                </div>
                @if ($this->consultations->isEmpty())
                    <div class="border-t border-zinc-200 p-6 text-center dark:border-zinc-700">
                        <flux:text>Sin consultas todavía. Registra la primera con sus mediciones.</flux:text>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-zinc-200 border-t border-zinc-200 text-sm dark:divide-zinc-700 dark:border-zinc-700">
                            <thead class="bg-zinc-50 text-left text-xs font-medium uppercase tracking-wide text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">
                                <tr>
                                    <th class="px-4 py-2">Fecha</th>
                                    <th class="px-4 py-2">Motivo</th>
                                    <th class="px-4 py-2 text-right">Peso</th>
                                    <th class="px-4 py-2 text-right">IMC</th>
                                    <th class="px-4 py-2 text-right">Cintura</th>
                                    <th class="px-4 py-2"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                                @foreach ($this->consultations as $consultation)
                                    @php($m = $consultation->measurement)
                                    <tr wire:key="consultation-{{ $consultation->id }}">
                                        <td class="px-4 py-2 whitespace-nowrap">{{ $consultation->consulted_at->translatedFormat('j M Y') }}</td>
                                        <td class="px-4 py-2">
                                            {{ $consultation->reason ?? '—' }}
                                            @if ($consultation->notes)
                                                <div class="line-clamp-1 text-xs text-zinc-500">{{ $consultation->notes }}</div>
                                            @endif
                                        </td>
                                        <td class="px-4 py-2 text-right tabular-nums">{{ $m ? number_format($m->weight_kg, 1) : '—' }}</td>
                                        <td class="px-4 py-2 text-right tabular-nums">{{ $m?->bmi() ?? '—' }}</td>
                                        <td class="px-4 py-2 text-right tabular-nums">{{ $m?->waist_cm ? number_format($m->waist_cm, 1) : '—' }}</td>
                                        <td class="px-4 py-2 text-right">
                                            <flux:link :href="route('consultations.edit', [$patient, $consultation])" wire:navigate class="text-sm">Abrir</flux:link>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Plan de alimentación --}}
            <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="plan-section">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading size="lg">Plan de alimentación</flux:heading>
                    <flux:button size="sm" icon="plus" :href="route('plans.create', $patient)" wire:navigate>Nuevo plan</flux:button>
                </div>
                @if ($plan = $this->plans->firstWhere('status', 'active'))
                    <a href="{{ route('plans.show', [$patient, $plan]) }}" wire:navigate class="mt-3 block rounded-lg bg-emerald-50 p-4 hover:bg-emerald-100 dark:bg-emerald-950 dark:hover:bg-emerald-900">
                        <div class="text-xs font-medium text-emerald-700 dark:text-emerald-300">Vigente · {{ $plan->created_at->translatedFormat('j M Y') }}</div>
                        <div class="mt-1 text-xl font-semibold tabular-nums">{{ number_format($plan->target_kcal) }} kcal</div>
                        <div class="text-sm text-zinc-600 dark:text-zinc-300">P {{ $plan->protein_pct + 0 }} % · L {{ $plan->fat_pct + 0 }} % · HC {{ $plan->carbs_pct + 0 }} % · {{ $plan->formulaLabel() }}</div>
                    </a>
                    <div class="mt-2">
                        <flux:button size="sm" icon="printer" :href="route('plans.print', [$patient, $plan])" target="_blank">Imprimir plan y resumen</flux:button>
                    </div>
                @else
                    <flux:text class="mt-2 text-sm">Sin plan vigente. Calcula el gasto energético y reparte los equivalentes del SMAE.</flux:text>
                @endif
                @if ($this->plans->where('status', '!=', 'active')->isNotEmpty())
                    <ul class="mt-3 space-y-1 text-sm">
                        @foreach ($this->plans->where('status', '!=', 'active') as $old)
                            <li><flux:link :href="route('plans.show', [$patient, $old])" wire:navigate>{{ $old->created_at->translatedFormat('j M Y') }} · {{ number_format($old->target_kcal) }} kcal ({{ $old->statusLabel() }})</flux:link></li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <div class="flex flex-col gap-6">
            {{-- Antecedentes --}}
            <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:heading size="lg">Datos y antecedentes</flux:heading>
                <dl class="mt-3 space-y-2 text-sm">
                    <div><dt class="text-zinc-500">Nacimiento</dt><dd>{{ $patient->birth_date->translatedFormat('j \d\e F \d\e Y') }}</dd></div>
                    @if ($patient->phone)<div><dt class="text-zinc-500">Teléfono</dt><dd>{{ $patient->phone }}</dd></div>@endif
                    @if ($patient->email)<div><dt class="text-zinc-500">Correo</dt><dd>{{ $patient->email }}</dd></div>@endif
                    @if ($patient->occupation)<div><dt class="text-zinc-500">Ocupación</dt><dd>{{ $patient->occupation }}</dd></div>@endif
                    <div><dt class="text-zinc-500">Antecedentes médicos</dt><dd class="whitespace-pre-line">{{ $patient->medical_history ?: 'Sin registrar' }}</dd></div>
                    @if ($patient->notes)<div><dt class="text-zinc-500">Notas</dt><dd class="whitespace-pre-line">{{ $patient->notes }}</dd></div>@endif
                </dl>
            </section>

            {{-- Alimentos excluidos --}}
            <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:heading size="lg">Alimentos excluidos</flux:heading>
                <flux:text class="mt-1 text-sm">La IA nunca recibirá estos alimentos al armar menús.</flux:text>

                <ul class="mt-3 space-y-2">
                    @forelse ($this->excluded as $food)
                        <li wire:key="excluded-{{ $food->id }}" class="flex items-center justify-between gap-2 text-sm">
                            <span>
                                {{ $food->name }}
                                <span class="text-xs text-zinc-500">· {{ \App\Models\Patient::EXCLUSION_REASONS[$food->pivot->reason] ?? $food->pivot->reason }}</span>
                            </span>
                            <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeExcluded({{ $food->id }})" aria-label="Quitar {{ $food->name }}" />
                        </li>
                    @empty
                        <li class="text-sm text-zinc-500">Ninguno.</li>
                    @endforelse
                </ul>

                <form wire:submit="excludeFood" class="mt-4 space-y-3 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                    <div class="relative">
                        <flux:input wire:model.live.debounce.250ms="foodSearch" label="Alimento" placeholder="Escribe al menos 2 letras" autocomplete="off" />
                        @if ($this->foodResults->isNotEmpty() && ! $foodId)
                            <ul class="absolute z-10 mt-1 w-full overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
                                @foreach ($this->foodResults as $food)
                                    <li>
                                        <button type="button" wire:click="selectFood({{ $food->id }})" class="block w-full px-3 py-2 text-left text-sm hover:bg-zinc-100 dark:hover:bg-zinc-700">
                                            {{ $food->name }} <span class="text-xs text-zinc-500">{{ $food->subgroup?->label }}</span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @if (mb_strlen($foodSearch) >= 2 && ! $foodId && $this->foodResults->isEmpty())
                            <p class="mt-1 text-sm text-zinc-500">Ningún alimento coincide (o ya está excluido).</p>
                        @endif
                        @error('foodId') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <flux:select wire:model="reason" label="Motivo">
                        @foreach (\App\Models\Patient::EXCLUSION_REASONS as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:button type="submit" size="sm">Agregar</flux:button>
                </form>
            </section>

            <section class="rounded-xl border border-red-200 p-4 dark:border-red-900">
                <flux:heading>Eliminar paciente</flux:heading>
                <flux:text class="mt-1 text-sm">Se oculta de tu lista; el historial se conserva.</flux:text>
                <flux:button class="mt-3" size="sm" variant="danger" wire:click="deletePatient" wire:confirm="¿Eliminar a {{ $patient->name }}?">Eliminar</flux:button>
            </section>
        </div>
    </div>
</div>
