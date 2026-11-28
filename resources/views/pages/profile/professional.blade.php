<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Perfil profesional')] class extends Component {
    public string $professional_license = '';

    public bool $saved = false;

    public function mount(): void
    {
        $this->professional_license = Auth::user()->professional_license ?? '';
    }

    public function save(): void
    {
        $data = $this->validate([
            'professional_license' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z-]+$/'],
        ], [
            'professional_license.regex' => 'La cédula solo puede tener números, letras y guiones.',
        ], ['professional_license' => 'cédula profesional']);

        Auth::user()->update(['professional_license' => $data['professional_license'] ?: null]);
        $this->saved = true;
    }
}; ?>

<div class="flex w-full max-w-xl flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Perfil profesional</flux:heading>
        <flux:text class="mt-1">Estos datos aparecen en el encabezado y la firma de los planes impresos.</flux:text>
    </div>

    <form wire:submit="save" class="flex flex-col gap-4" novalidate>
        <flux:input label="Nombre" :value="auth()->user()->name" disabled description="Se cambia en Configuración → Perfil." />
        <flux:input wire:model="professional_license" label="Cédula profesional" placeholder="Ej. 12345678" />
        <div class="flex items-center gap-3">
            <flux:button variant="primary" type="submit" data-test="save-license">Guardar</flux:button>
            @if ($saved)
                <span class="text-sm text-emerald-600 dark:text-emerald-400">Guardado.</span>
            @endif
        </div>
    </form>
</div>
