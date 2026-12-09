@php
    // Colores del Plato del Bien Comer; cada grupo lleva también su nombre,
    // para que la hoja se entienda impresa en blanco y negro.
    $color = fn (string $code) => match (true) {
        in_array($code, ['VER', 'FRU']) => '#16a34a',
        str_starts_with($code, 'CER') => '#d97706',
        $code === 'LEG' || str_starts_with($code, 'AOA') || str_starts_with($code, 'LEC') => '#dc2626',
        default => '#6b7280',
    };
    $latest = $measurements->first();
    $fmt = fn ($v, $d = 1) => $v === null ? '—' : number_format($v, $d);
    $eq = fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Plan de alimentación · {{ $patient->name }}</title>
    <style>
        @page { size: letter; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #111827; font-size: 11.5px; line-height: 1.4; background: #f4f4f5; }
        .hoja { max-width: 820px; margin: 24px auto; background: #fff; padding: 28px 32px; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
        .acciones { max-width: 820px; margin: 16px auto 0; display: flex; gap: 8px; justify-content: flex-end; }
        .acciones button, .acciones a { font: inherit; font-size: 13px; padding: 8px 14px; border-radius: 8px; border: 1px solid #d4d4d8; background: #fff; color: #111827; text-decoration: none; cursor: pointer; }
        .acciones button { background: #059669; border-color: #059669; color: #fff; font-weight: 600; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #059669; padding-bottom: 10px; margin-bottom: 14px; }
        h1 { font-size: 20px; margin: 0; }
        h2 { font-size: 13px; margin: 18px 0 6px; text-transform: uppercase; letter-spacing: .05em; color: #047857; }
        .muted { color: #6b7280; }
        .derecha { text-align: right; }
        .datos { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px 16px; }
        .datos div span { display: block; font-size: 10px; color: #6b7280; }
        .tarjetas { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
        .tarjeta { border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px; }
        .tarjeta b { display: block; font-size: 16px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 5px 6px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
        th { font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; }
        td.num, th.num { text-align: center; font-variant-numeric: tabular-nums; }
        .grupo { display: flex; align-items: center; gap: 6px; font-weight: 600; }
        .punto { width: 10px; height: 10px; border-radius: 999px; flex: none; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .lista { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 18px; }
        .lista .bloque { break-inside: avoid; border-left: 3px solid; padding-left: 8px; }
        .lista ul { margin: 3px 0 0; padding-left: 14px; }
        .alerta { border: 1px solid #fca5a5; background: #fef2f2; border-radius: 6px; padding: 6px 10px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .firma { margin-top: 36px; display: flex; justify-content: flex-end; }
        .firma div { width: 260px; border-top: 1px solid #111827; text-align: center; padding-top: 4px; }
        footer { margin-top: 18px; font-size: 9.5px; color: #6b7280; border-top: 1px solid #e5e7eb; padding-top: 6px; }
        section { break-inside: avoid; }
        @media print {
            body { background: #fff; }
            .hoja { margin: 0; padding: 0; box-shadow: none; max-width: none; }
            .acciones { display: none; }
        }
    </style>
</head>
<body>
    <div class="acciones">
        <a href="{{ route('plans.show', [$patient, $plan]) }}">← Volver al plan</a>
        <button type="button" onclick="window.print()" data-test="print-button">Imprimir o guardar PDF</button>
    </div>

    <main class="hoja">
        <header>
            <div>
                <h1>Plan de alimentación</h1>
                <div class="muted">{{ $plan->created_at->translatedFormat('j \d\e F \d\e Y') }}</div>
            </div>
            <div class="derecha">
                <strong>{{ $nutritionist->name }}</strong>
                @if ($nutritionist->professional_license)
                    <div class="muted">Cédula profesional {{ $nutritionist->professional_license }}</div>
                @endif
                <div class="muted">{{ $nutritionist->email }}</div>
            </div>
        </header>

        <section>
            <h2>Paciente</h2>
            <div class="datos">
                <div><span>Nombre</span>{{ $patient->name }}</div>
                <div><span>Edad · sexo</span>{{ $patient->age() }} años · {{ $patient->sexLabel() }}</div>
                <div><span>Objetivo</span>{{ $patient->goal ?? '—' }}</div>
                <div><span>Alimentación</span>{{ $patient->is_vegetarian ? 'Ovolactovegetariana' : 'Sin restricción' }}{{ $patient->region_preference === 'yucateco' ? ' · comida yucateca' : '' }}</div>
            </div>
            @if ($excluded->isNotEmpty())
                <p class="alerta" style="margin-top:8px">
                    <strong>No consumir:</strong>
                    {{ $excluded->map(fn ($f) => $f->name.' ('.mb_strtolower(\App\Models\Patient::EXCLUSION_REASONS[$f->pivot->reason] ?? $f->pivot->reason).')')->implode(', ') }}
                </p>
            @endif
        </section>

        @if ($latest)
            <section>
                <h2>Mediciones</h2>
                <table>
                    <thead><tr><th>Fecha</th><th class="num">Peso (kg)</th><th class="num">Talla (cm)</th><th class="num">IMC</th><th class="num">Cintura (cm)</th><th class="num">% grasa</th></tr></thead>
                    <tbody>
                        @foreach ($measurements as $m)
                            <tr>
                                <td>{{ $m->consultation->consulted_at->translatedFormat('j M Y') }}</td>
                                <td class="num">{{ $fmt($m->weight_kg) }}</td>
                                <td class="num">{{ $fmt($m->height_cm) }}</td>
                                <td class="num">{{ $m->bmi() ?? '—' }}{{ $loop->first && $m->bmiCategory() ? ' · '.$m->bmiCategory() : '' }}</td>
                                <td class="num">{{ $fmt($m->waist_cm) }}</td>
                                <td class="num">{{ $fmt($m->body_fat_pct) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        <section>
            <h2>Tu plan diario</h2>
            <div class="tarjetas">
                <div class="tarjeta"><span class="muted">Energía</span><b>{{ number_format($plan->target_kcal) }} kcal</b></div>
                <div class="tarjeta"><span class="muted">Proteínas · {{ $plan->protein_pct + 0 }} %</span><b>{{ $goal['protein'] }} g</b></div>
                <div class="tarjeta"><span class="muted">Lípidos · {{ $plan->fat_pct + 0 }} %</span><b>{{ $goal['fat'] }} g</b></div>
                <div class="tarjeta"><span class="muted">Hidratos · {{ $plan->carbs_pct + 0 }} %</span><b>{{ $goal['carbs'] }} g</b></div>
            </div>
        </section>

        <section>
            <h2>Equivalentes por tiempo de comida</h2>
            <table data-test="print-equivalents">
                <thead>
                    <tr>
                        <th>Grupo</th>
                        @foreach ($times as $time)<th class="num">{{ $time }}</th>@endforeach
                        <th class="num">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($codes as $code)
                        <tr>
                            <td><span class="grupo"><span class="punto" style="background: {{ $color($code) }}"></span>{{ $subgroups[$code]->label }}</span></td>
                            @foreach ($times as $time)
                                <td class="num">{{ isset($grid[$time][$code]) ? $eq($grid[$time][$code]) : '' }}</td>
                            @endforeach
                            <td class="num"><strong>{{ $eq($totals->bySubgroup[$code]) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="muted" style="margin-top:4px">
                El número indica cuántos equivalentes (porciones) de cada grupo comes en ese tiempo de comida.
            </p>
        </section>

        @if ($menu)
            <section data-test="print-menu">
                <h2>Menú sugerido
                    @if ($menu->status !== 'approved')
                        <span data-test="print-menu-draft" style="margin-left:.5rem; padding:.1rem .5rem; border:1px solid #d97706; border-radius:999px; color:#b45309; font-size:.75rem; font-weight:600; vertical-align:middle">Borrador, sin aprobar</span>
                    @endif
                </h2>
                <table>
                    <tbody>
                        @foreach ($menu->meals as $meal)
                            <tr>
                                <td style="width: 26%"><strong>{{ $meal->meal_time }}</strong><br><span class="muted">{{ $meal->dish_name }}</span></td>
                                <td>
                                    {{ $meal->items->map(fn ($i) => $i->food->name.' ('.$i->food->portionFor($i->equivalents).')')->implode(' · ') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        <section>
            <h2>Lista de intercambio: 1 equivalente es…</h2>
            <p class="muted" style="margin-top:0">Puedes cambiar un alimento por otro del mismo grupo en la misma cantidad de equivalentes.</p>
            <div class="lista">
                @foreach ($codes as $code)
                    <div class="bloque" style="border-color: {{ $color($code) }}">
                        <strong>{{ $subgroups[$code]->label }}</strong>
                        <ul>
                            @forelse ($examples[$code] as $food)
                                <li>{{ $food->name }}: {{ $food->portion() }}</li>
                            @empty
                                <li class="muted">Consulta opciones con tu nutriólogo.</li>
                            @endforelse
                        </ul>
                    </div>
                @endforeach
            </div>
        </section>

        @if ($plan->notes)
            <section>
                <h2>Indicaciones</h2>
                <p style="white-space: pre-line; margin: 0">{{ $plan->notes }}</p>
            </section>
        @endif

        <div class="firma"><div>{{ $nutritionist->name }}{{ $nutritionist->professional_license ? ' · Céd. '.$nutritionist->professional_license : '' }}</div></div>

        <footer>
            Porciones según el Sistema Mexicano de Alimentos Equivalentes (SMAE, 4.ª ed.). Plan elaborado y aprobado por tu nutriólogo con apoyo de NutriIA.
            Este documento contiene datos personales de salud: guárdalo en un lugar seguro.
        </footer>
    </main>
</body>
</html>
