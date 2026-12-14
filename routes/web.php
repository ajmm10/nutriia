<?php

use App\Http\Controllers\PlanPrintController;
use Illuminate\Support\Facades\Route;

// La entrada lleva directo a la app: al inicio si ya hay sesión, si no, al login.
Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::livewire('perfil-profesional', 'pages::profile.professional')->name('professional.edit');

    // Fase 3 — Métricas del piloto (solo los datos del nutriólogo en sesión).
    Route::livewire('metricas', 'pages::metrics.index')->name('metrics.index');

    // Sprint 2 — Pacientes, expediente, consultas y mediciones.
    // {patient} se resuelve con el global scope: el paciente de otro nutriólogo da 404.
    Route::livewire('pacientes', 'pages::patients.index')->name('patients.index');
    Route::livewire('pacientes/nuevo', 'pages::patients.form')->name('patients.create');
    Route::livewire('pacientes/{patient}', 'pages::patients.show')->name('patients.show');
    Route::livewire('pacientes/{patient}/editar', 'pages::patients.form')->name('patients.edit');

    Route::scopeBindings()->group(function () {
        Route::livewire('pacientes/{patient}/consultas/nueva', 'pages::consultations.form')->name('consultations.create');
        Route::livewire('pacientes/{patient}/consultas/{consultation}/editar', 'pages::consultations.form')->name('consultations.edit');

        // Sprint 3 — Plan de alimentación (gasto energético, macros y equivalentes).
        Route::livewire('pacientes/{patient}/planes/nuevo', 'pages::plans.form')->name('plans.create');
        Route::livewire('pacientes/{patient}/planes/{plan}', 'pages::plans.show')->name('plans.show');
        Route::get('pacientes/{patient}/planes/{plan}/imprimir', PlanPrintController::class)->name('plans.print');

        // Fase 2 — Revisar, ajustar y aprobar un menú (de IA o de platillos).
        // Scoped binding: el plan debe ser del paciente y el menú del plan; si no, 404.
        Route::livewire('pacientes/{patient}/planes/{plan}/menus/{menu}', 'pages::menus.review')->name('menus.review');
    });
});

require __DIR__.'/settings.php';
