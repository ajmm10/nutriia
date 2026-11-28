<?php

use App\Models\Patient;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Paciente')] class extends Component {
    public ?Patient $patient = null;

    public string $name = '';
    public string $birth_date = '';
    public string $sex = '';
    public string $phone = '';
    public string $email = '';
    public string $occupation = '';
    public string $goal = '';
    public string $medical_history = '';
    public bool $is_vegetarian = false;
    public string $region_preference = 'general';
    public string $notes = '';

    public function mount(?Patient $patient = null): void
    {
        if ($patient?->exists) {
            Gate::authorize('update', $patient);

            $this->patient = $patient;
            // Las propiedades son string: los null de la base de datos se convierten en ''.
            $this->fill(array_map(fn ($v) => $v ?? '', $patient->only([
                'name', 'sex', 'occupation', 'goal', 'medical_history', 'region_preference', 'notes', 'phone', 'email',
            ])));
            $this->birth_date = $patient->birth_date->format('Y-m-d');
            $this->is_vegetarian = $patient->is_vegetarian;
        } else {
            Gate::authorize('create', Patient::class);
        }
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'sex' => ['required', Rule::in(array_keys(Patient::SEXES))],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'goal' => ['nullable', 'string', 'max:255'],
            'medical_history' => ['nullable', 'string', 'max:5000'],
            'is_vegetarian' => ['boolean'],
            'region_preference' => ['required', Rule::in(array_keys(Patient::REGIONS))],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'nombre',
            'birth_date' => 'fecha de nacimiento',
            'sex' => 'sexo',
            'phone' => 'teléfono',
            'email' => 'correo',
            'region_preference' => 'preferencia regional',
        ];
    }

    public function save(): void
    {
        $data = $this->validate();
        // Cadenas vacías → null para no guardar "" en la base de datos.
        $data = array_map(fn ($v) => $v === '' ? null : $v, $data);

        if ($this->patient) {
            Gate::authorize('update', $this->patient);
            $this->patient->update($data);
            $patient = $this->patient;
        } else {
            // nutritionist_id se asigna solo (trait BelongsToNutritionist).
            $patient = Patient::create($data);
        }

        session()->flash('status', 'Paciente guardado.');
        $this->redirectRoute('patients.show', $patient, navigate: true);
    }
}; ?>

<div class="flex w-full max-w-3xl flex-col gap-6">
    <div>
        <flux:link :href="$patient ? route('patients.show', $patient) : route('patients.index')" wire:navigate class="text-sm">
            ← {{ $patient ? 'Volver al expediente' : 'Volver a pacientes' }}
        </flux:link>
        <flux:heading size="xl" level="1" class="mt-2">{{ $patient ? 'Editar paciente' : 'Nuevo paciente' }}</flux:heading>
        <flux:text class="mt-1">Los datos personales nunca se envían a la IA: solo el plan y los alimentos permitidos.</flux:text>
    </div>

    <form wire:submit="save" class="flex flex-col gap-8" novalidate>
        <section class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <flux:input wire:model="name" label="Nombre completo" required autofocus />
            </div>
            <flux:input wire:model="birth_date" label="Fecha de nacimiento" type="date" required />
            <flux:select wire:model="sex" label="Sexo" placeholder="Selecciona…" required>
                @foreach (\App\Models\Patient::SEXES as $value => $label)
                    <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="phone" label="Teléfono" type="tel" />
            <flux:input wire:model="email" label="Correo" type="email" />
            <flux:input wire:model="occupation" label="Ocupación" />
            <flux:input wire:model="goal" label="Objetivo" placeholder="Bajar de peso, control de glucosa…" />
        </section>

        <section class="flex flex-col gap-4">
            <flux:heading size="lg">Alimentación</flux:heading>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="region_preference" label="Preferencia regional">
                    @foreach (\App\Models\Patient::REGIONS as $value => $label)
                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="flex items-end pb-2">
                    <flux:checkbox wire:model="is_vegetarian" label="Ovolactovegetariano" />
                </div>
            </div>
            <flux:text class="text-sm">Las alergias y alimentos que no come se registran en el expediente, después de guardar.</flux:text>
        </section>

        <section class="flex flex-col gap-4">
            <flux:heading size="lg">Antecedentes</flux:heading>
            <flux:textarea wire:model="medical_history" label="Antecedentes médicos" rows="3" placeholder="Enfermedades, medicamentos, cirugías…" />
            <flux:textarea wire:model="notes" label="Notas" rows="3" />
        </section>

        <div class="flex gap-3">
            <flux:button variant="primary" type="submit" data-test="save-patient">Guardar</flux:button>
            <flux:button variant="ghost" :href="$patient ? route('patients.show', $patient) : route('patients.index')" wire:navigate>Cancelar</flux:button>
        </div>
    </form>
</div>
