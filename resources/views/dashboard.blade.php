@php
    // Todas las consultas pasan por Patient, que ya filtra por el nutriólogo en sesión.
    $patientIds = \App\Models\Patient::pluck('id');
    $patientsCount = $patientIds->count();
    $recent = \App\Models\Consultation::with('patient', 'measurement')
        ->whereIn('patient_id', $patientIds)
        ->orderByDesc('consulted_at')
        ->limit(5)
        ->get();
    $thisWeek = \App\Models\Consultation::whereIn('patient_id', $patientIds)
        ->where('consulted_at', '>=', now()->startOfWeek())
        ->count();
@endphp

<x-layouts::app title="Inicio">
    <div class="flex w-full flex-col gap-6">
        <div>
            <flux:heading size="xl" level="1">Hola, {{ auth()->user()->name }}</flux:heading>
            <flux:text class="mt-1">La IA sugiere; tú decides.</flux:text>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <a href="{{ route('patients.index') }}" wire:navigate class="rounded-xl border border-zinc-200 p-4 hover:border-emerald-400 dark:border-zinc-700">
                <flux:text class="text-sm">Pacientes</flux:text>
                <div class="mt-1 text-3xl font-semibold tabular-nums">{{ $patientsCount }}</div>
            </a>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:text class="text-sm">Consultas esta semana</flux:text>
                <div class="mt-1 text-3xl font-semibold tabular-nums">{{ $thisWeek }}</div>
            </div>
            <a href="{{ route('patients.create') }}" wire:navigate class="flex items-center justify-center rounded-xl border border-dashed border-emerald-400 p-4 font-medium text-emerald-700 hover:bg-emerald-50 dark:text-emerald-300 dark:hover:bg-emerald-950">
                + Nuevo paciente
            </a>
        </div>

        <section class="rounded-xl border border-zinc-200 dark:border-zinc-700">
            <div class="p-4"><flux:heading size="lg">Consultas recientes</flux:heading></div>
            <ul class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($recent as $consultation)
                    <li>
                        <a href="{{ route('patients.show', $consultation->patient) }}" wire:navigate class="flex items-center justify-between gap-4 px-4 py-3 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-900/50">
                            <span class="font-medium">{{ $consultation->patient->name }}</span>
                            <span class="text-zinc-500">
                                {{ $consultation->consulted_at->translatedFormat('j M Y') }}
                                @if ($consultation->measurement) · {{ number_format($consultation->measurement->weight_kg, 1) }} kg @endif
                            </span>
                        </a>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-sm text-zinc-500">Todavía no hay consultas.</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts::app>
