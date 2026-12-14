<?php

use App\Nutrition\PilotMetrics;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Métricas')] class extends Component {
    /** Periodo: '7' o '30' días, o 'todo'. */
    #[Url(as: 'periodo')]
    public string $period = '30';

    public function updatedPeriod(): void
    {
        if (! in_array($this->period, ['7', '30', 'todo'], true)) {
            $this->period = '30';
        }
    }

    private function from(): ?CarbonInterface
    {
        return in_array($this->period, ['7', '30'], true) ? now()->subDays((int) $this->period - 1)->startOfDay() : null;
    }

    /** Solo el nutriólogo en sesión: el id sale de la sesión, nunca de la URL. */
    #[Computed]
    public function metrics(): array
    {
        return app(PilotMetrics::class)->summary(auth()->id(), $this->from(), null);
    }

    #[Computed]
    public function recent()
    {
        return app(PilotMetrics::class)->generations(auth()->id(), $this->from(), null, 20, true);
    }
}; ?>

@php
    $m = $this->metrics;
    $fmt = fn ($v, $suffix = '') => $v === null ? '—' : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.').$suffix;
    $cards = [
        ['Menús generados con IA', $m['generations_total'], 'Cuántas veces pediste una propuesta a la IA en el periodo.', 'generated'],
        ['Fallidos', $m['generations_failed'], 'Veces en que la IA no logró una propuesta válida (o hubo un error de conexión).', 'failed'],
        ['Válidos a la primera', $fmt($m['valid_first_try_pct'], ' %'), 'Porcentaje de propuestas que cumplieron el plan sin necesitar un reintento.', 'first'],
        ['Válidos al final', $fmt($m['valid_final_pct'], ' %'), 'Porcentaje de propuestas que cumplieron el plan, contando el reintento automático.', 'final'],
        ['Intentos promedio', $fmt($m['avg_attempts']), 'Cuántas veces, en promedio, se consultó a la IA por cada menú.', 'attempts'],
        ['Latencia promedio', $fmt($m['avg_latency_s'], ' s'), 'Segundos que tarda la IA en responder, sumando los intentos.', 'latency'],
        ['Tokens promedio', ($m['avg_input_tokens'] === null ? '—' : number_format($m['avg_input_tokens']).' ent. / '.number_format($m['avg_output_tokens']).' sal.'), 'Tamaño promedio de lo que se envía a la IA (entrada) y de lo que responde (salida).', 'tokens'],
        ['Menús de IA aprobados', $m['ai_menus_approved'], 'Menús propuestos por la IA que revisaste y aprobaste.', 'approved'],
        ['Aprobados sin cambios', $fmt($m['ai_approved_unchanged_pct'], ' %'), 'De los aprobados, los que aceptaste tal cual los propuso la IA.', 'unchanged'],
        ['Aprobados con cambios', $fmt($m['ai_approved_changed_pct'], ' %'), 'De los aprobados, los que ajustaste antes de aprobar.', 'changed'],
        ['Minutos hasta aprobar', $fmt($m['avg_minutes_to_approval'], ' min'), 'Tiempo promedio entre que se creó el menú de IA y que lo aprobaste.', 'minutes'],
    ];
@endphp

<div class="flex w-full flex-col gap-6" data-test="metrics-page">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Métricas del piloto</flux:heading>
            <flux:text class="mt-1">Solo se cuentan tus propios menús y pacientes. La IA sugiere y tú decides: estas cifras muestran qué tanto te ayudó.</flux:text>
        </div>

        <flux:radio.group wire:model.live="period" variant="segmented" aria-label="Periodo" data-test="period-filter">
            <flux:radio value="7" label="Últimos 7 días" />
            <flux:radio value="30" label="Últimos 30 días" />
            <flux:radio value="todo" label="Todo" />
        </flux:radio.group>
    </div>

    @if ($m['generations_total'] === 0)
        <div class="rounded-xl border border-dashed border-zinc-300 p-6 text-center dark:border-zinc-600" data-test="metrics-empty">
            <flux:heading size="lg">Aún no hay menús con IA en este periodo</flux:heading>
            <flux:text class="mt-1">Cuando propongas un menú con IA desde un plan, aquí verás cómo le fue.</flux:text>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($cards as [$title, $value, $help, $key])
            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" data-test="metric-{{ $key }}">
                <flux:text class="text-sm">{{ $title }}</flux:text>
                <div class="mt-1 text-2xl font-semibold text-zinc-900 dark:text-white" data-test="metric-{{ $key }}-value">{{ $value }}</div>
                <flux:text class="mt-2 text-xs">{{ $help }}</flux:text>
            </div>
        @endforeach
    </div>

    <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading size="lg">IA contra menú de platillos</flux:heading>
        <flux:text class="mt-1 text-sm">Cuántos menús creaste de cada tipo y cuántos aprobaste. El de platillos se arma con el catálogo, sin IA.</flux:text>
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
            @foreach (['ai' => 'Menús con IA', 'auto' => 'Menús de platillos'] as $origin => $label)
                <div class="rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800" data-test="origin-{{ $origin }}">
                    <flux:text class="text-sm">{{ $label }}</flux:text>
                    <div class="mt-1 text-lg font-semibold text-zinc-900 dark:text-white">{{ $m['origin'][$origin]['approved'] }} aprobados de {{ $m['origin'][$origin]['total'] }}</div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        @foreach ([['Pacientes nuevos', $m['patients_created'], 'patients'], ['Consultas registradas', $m['consultations_created'], 'consultations'], ['Planes creados', $m['plans_created'], 'plans']] as [$title, $value, $key])
            <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900" data-test="metric-{{ $key }}">
                <flux:text class="text-sm">{{ $title }}</flux:text>
                <div class="mt-1 text-2xl font-semibold text-zinc-900 dark:text-white">{{ $value }}</div>
                <flux:text class="mt-1 text-xs">En el periodo seleccionado.</flux:text>
            </div>
        @endforeach
    </div>

    <div>
        <flux:heading size="lg">Últimas 20 generaciones con IA</flux:heading>
        <flux:text class="mt-1 text-sm">Del paciente solo se muestran las iniciales.</flux:text>

        @if ($this->recent->isEmpty())
            <flux:text class="mt-3" data-test="recent-empty">Sin generaciones en este periodo.</flux:text>
        @else
            <div class="mt-3 overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                <table class="w-full min-w-[40rem] text-left text-sm" data-test="recent-table">
                    <thead class="bg-zinc-50 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                        <tr>
                            <th class="px-3 py-2 font-medium">Fecha</th>
                            <th class="px-3 py-2 font-medium">Paciente</th>
                            <th class="px-3 py-2 font-medium">Intentos</th>
                            <th class="px-3 py-2 font-medium">Válido a la primera</th>
                            <th class="px-3 py-2 font-medium">Válido final</th>
                            <th class="px-3 py-2 font-medium">Latencia</th>
                            <th class="px-3 py-2 font-medium">Aprobado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($this->recent as $row)
                            <tr wire:key="gen-{{ $row['id'] }}">
                                <td class="px-3 py-2 whitespace-nowrap">{{ $row['date']->translatedFormat('j M Y, H:i') }}</td>
                                <td class="px-3 py-2">{{ $row['patient_initials'] ?? '—' }}</td>
                                <td class="px-3 py-2">{{ $row['attempts'] }}</td>
                                <td class="px-3 py-2">{{ $row['valid_first_try'] ? 'Sí' : 'No' }}</td>
                                <td class="px-3 py-2">{{ $row['valid_final'] ? 'Sí' : 'No' }}</td>
                                <td class="px-3 py-2 whitespace-nowrap">{{ number_format($row['latency_ms'] / 1000, 1) }} s</td>
                                <td class="px-3 py-2">{{ $row['approved'] ? ($row['edited'] ? 'Sí, con cambios' : 'Sí') : 'No' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
