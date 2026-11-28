<?php

use App\Models\Patient;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Pacientes')] class extends Component {
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Pacientes del nutriólogo en sesión. No hace falta filtrar por nutritionist_id:
     * el global scope de Patient ya lo hace.
     */
    #[Computed]
    public function patients(): LengthAwarePaginator
    {
        return Patient::query()
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->with('latestConsultation.measurement')
            ->withCount('consultations')
            ->orderBy('name')
            ->paginate(15);
    }
}; ?>

<div class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Pacientes</flux:heading>
            <flux:text class="mt-1">Solo ves a tus pacientes. Abre un expediente para registrar consultas y mediciones.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" :href="route('patients.create')" wire:navigate data-test="new-patient">
            Nuevo paciente
        </flux:button>
    </div>

    <div class="max-w-sm">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Buscar por nombre" aria-label="Buscar paciente" />
    </div>

    @if ($this->patients->isEmpty())
        <div class="rounded-xl border border-dashed border-zinc-300 p-10 text-center dark:border-zinc-600">
            @if ($search !== '')
                <flux:text>No hay pacientes que coincidan con “{{ $search }}”.</flux:text>
            @else
                <flux:heading size="lg">Aún no tienes pacientes</flux:heading>
                <flux:text class="mt-1">Registra al primero para abrir su expediente.</flux:text>
                <flux:button class="mt-4" variant="primary" :href="route('patients.create')" wire:navigate>Registrar paciente</flux:button>
            @endif
        </div>
    @else
        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs font-medium uppercase tracking-wide text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3">Paciente</th>
                        <th class="px-4 py-3">Edad</th>
                        <th class="px-4 py-3">Objetivo</th>
                        <th class="px-4 py-3">Última consulta</th>
                        <th class="px-4 py-3 text-right">Peso</th>
                        <th class="px-4 py-3 text-right">IMC</th>
                        <th class="px-4 py-3 text-right">Consultas</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($this->patients as $patient)
                        @php($last = $patient->latestConsultation)
                        @php($m = $last?->measurement)
                        <tr wire:key="patient-{{ $patient->id }}" class="hover:bg-zinc-50 dark:hover:bg-zinc-900/50">
                            <td class="px-4 py-3">
                                <a href="{{ route('patients.show', $patient) }}" wire:navigate class="flex items-center gap-3 font-medium text-zinc-900 hover:underline dark:text-white">
                                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-xs font-semibold text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200">{{ $patient->initials() }}</span>
                                    {{ $patient->name }}
                                </a>
                            </td>
                            <td class="px-4 py-3">{{ $patient->age() }} años</td>
                            <td class="px-4 py-3">{{ $patient->goal ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $last?->consulted_at->translatedFormat('j M Y') ?? 'Sin consultas' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $m ? number_format($m->weight_kg, 1).' kg' : '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $m?->bmi() ?? '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $patient->consultations_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $this->patients->links() }}
    @endif
</div>
