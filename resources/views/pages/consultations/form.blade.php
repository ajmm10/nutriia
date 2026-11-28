<?php

use App\Models\Consultation;
use App\Models\Measurement;
use App\Models\Patient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Consulta')] class extends Component {
    public Patient $patient;

    public ?Consultation $consultation = null;

    public string $consulted_at = '';
    public string $reason = '';
    public string $notes = '';

    // Mediciones (string para aceptar el campo vacío del formulario)
    public string $weight_kg = '';
    public string $height_cm = '';
    public string $waist_cm = '';
    public string $hip_cm = '';
    public string $body_fat_pct = '';

    public function mount(Patient $patient, ?Consultation $consultation = null): void
    {
        Gate::authorize('update', $patient);
        $this->patient = $patient;

        if ($consultation?->exists) {
            // Defensa extra además de scopeBindings: la consulta debe ser de este paciente.
            abort_unless($consultation->patient_id === $patient->id, 404);
            Gate::authorize('update', $consultation);

            $this->consultation = $consultation;
            $this->consulted_at = $consultation->consulted_at->format('Y-m-d\TH:i');
            $this->reason = $consultation->reason ?? '';
            $this->notes = $consultation->notes ?? '';

            if ($m = $consultation->measurement) {
                foreach (['weight_kg', 'height_cm', 'waist_cm', 'hip_cm', 'body_fat_pct'] as $field) {
                    $this->{$field} = $m->{$field} !== null ? (string) $m->{$field} : '';
                }
            }

            return;
        }

        // Consulta nueva: fecha de hoy y la talla de la última medición (casi nunca cambia en adultos).
        $this->consulted_at = now()->format('Y-m-d\TH:i');
        $last = $patient->consultations()->whereHas('measurement')->with('measurement')->first();
        $this->reason = $last ? 'Seguimiento' : 'Primera consulta';
        if ($last) {
            $this->height_cm = (string) $last->measurement->height_cm;
        }
    }

    protected function rules(): array
    {
        return [
            'consulted_at' => ['required', 'date', 'before_or_equal:'.now()->addDay()->toDateString()],
            'reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'weight_kg' => ['required', 'numeric', 'between:2,400'],
            'height_cm' => ['required', 'numeric', 'between:40,250'],
            'waist_cm' => ['nullable', 'numeric', 'between:20,250'],
            'hip_cm' => ['nullable', 'numeric', 'between:20,250'],
            'body_fat_pct' => ['nullable', 'numeric', 'between:1,75'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'consulted_at' => 'fecha',
            'weight_kg' => 'peso',
            'height_cm' => 'talla',
            'waist_cm' => 'cintura',
            'hip_cm' => 'cadera',
            'body_fat_pct' => '% de grasa',
        ];
    }

    /** Vista previa del IMC mientras se escribe (lo calcula el modelo, no la vista). */
    #[Computed]
    public function preview(): Measurement
    {
        return new Measurement([
            'weight_kg' => is_numeric($this->weight_kg) ? (float) $this->weight_kg : null,
            'height_cm' => is_numeric($this->height_cm) ? (float) $this->height_cm : null,
            'waist_cm' => is_numeric($this->waist_cm) ? (float) $this->waist_cm : null,
            'hip_cm' => is_numeric($this->hip_cm) ? (float) $this->hip_cm : null,
        ]);
    }

    public function save(): void
    {
        $data = $this->validate();
        $nullable = fn ($v) => $v === '' || $v === null ? null : $v;

        DB::transaction(function () use ($data, $nullable) {
            $consultation = $this->consultation ?? $this->patient->consultations()->make();
            $consultation->fill([
                'consulted_at' => $data['consulted_at'],
                'reason' => $nullable($data['reason']),
                'notes' => $nullable($data['notes']),
            ])->save();

            $consultation->measurement()->updateOrCreate([], [
                'weight_kg' => $data['weight_kg'],
                'height_cm' => $data['height_cm'],
                'waist_cm' => $nullable($data['waist_cm']),
                'hip_cm' => $nullable($data['hip_cm']),
                'body_fat_pct' => $nullable($data['body_fat_pct']),
            ]);
        });

        session()->flash('status', 'Consulta guardada.');
        $this->redirectRoute('patients.show', $this->patient, navigate: true);
    }

    public function delete(): void
    {
        abort_unless($this->consultation, 404);
        Gate::authorize('delete', $this->consultation);
        $this->consultation->delete();

        session()->flash('status', 'Consulta eliminada.');
        $this->redirectRoute('patients.show', $this->patient, navigate: true);
    }
}; ?>

<div class="flex w-full max-w-3xl flex-col gap-6">
    <div>
        <flux:link :href="route('patients.show', $patient)" wire:navigate class="text-sm">← {{ $patient->name }}</flux:link>
        <flux:heading size="xl" level="1" class="mt-2">{{ $consultation ? 'Consulta del '.$consultation->consulted_at->translatedFormat('j \d\e F') : 'Nueva consulta' }}</flux:heading>
    </div>

    <form wire:submit="save" class="flex flex-col gap-8" novalidate>
        <section class="grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="consulted_at" label="Fecha y hora" type="datetime-local" required />
            <flux:input wire:model="reason" label="Motivo" placeholder="Primera consulta, seguimiento…" />
            <div class="sm:col-span-2">
                <flux:textarea wire:model="notes" label="Notas de la consulta" rows="5"
                    placeholder="Cómo le fue con el plan, apego, síntomas, cambios en actividad física…" />
                <flux:text class="mt-1 text-xs">En el sprint 4 la IA propondrá un resumen de estas notas; tú lo apruebas.</flux:text>
            </div>
        </section>

        <section class="flex flex-col gap-4">
            <flux:heading size="lg">Mediciones</flux:heading>
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model.live.debounce.400ms="weight_kg" label="Peso (kg)" type="number" step="0.1" inputmode="decimal" required />
                <flux:input wire:model.live.debounce.400ms="height_cm" label="Talla (cm)" type="number" step="0.1" inputmode="decimal" required />
                <flux:input wire:model="body_fat_pct" label="% de grasa" type="number" step="0.1" inputmode="decimal" />
                <flux:input wire:model.live.debounce.400ms="waist_cm" label="Cintura (cm)" type="number" step="0.1" inputmode="decimal" />
                <flux:input wire:model.live.debounce.400ms="hip_cm" label="Cadera (cm)" type="number" step="0.1" inputmode="decimal" />
            </div>

            <div class="flex flex-wrap gap-6 rounded-xl bg-zinc-50 p-4 text-sm dark:bg-zinc-900">
                <div>
                    <div class="text-zinc-500">IMC</div>
                    <div class="text-lg font-semibold tabular-nums" data-test="bmi-preview">{{ $this->preview->bmi() ?? '—' }}</div>
                    <div class="text-zinc-500">{{ $this->preview->bmiCategory() }}</div>
                </div>
                <div>
                    <div class="text-zinc-500">Índice cintura-cadera</div>
                    <div class="text-lg font-semibold tabular-nums">{{ $this->preview->waistHipRatio() ?? '—' }}</div>
                </div>
            </div>
        </section>

        <div class="flex flex-wrap items-center gap-3">
            <flux:button variant="primary" type="submit" data-test="save-consultation">Guardar consulta</flux:button>
            <flux:button variant="ghost" :href="route('patients.show', $patient)" wire:navigate>Cancelar</flux:button>
            @if ($consultation)
                <flux:spacer />
                <flux:button variant="danger" size="sm" wire:click="delete" wire:confirm="¿Eliminar esta consulta y sus mediciones?">Eliminar consulta</flux:button>
            @endif
        </div>
    </form>
</div>
