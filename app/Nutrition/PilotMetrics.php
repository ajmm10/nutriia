<?php

namespace App\Nutrition;

use App\Models\AiGeneration;
use App\Models\Menu;
use App\Models\NutritionPlan;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Métricas del piloto: son los resultados de la tesis.
 *
 * Calcula todo con consultas explícitas (sin depender del global scope de sesión), así sirve igual
 * para la página de un nutriólogo, para el comando de consola y para las pruebas. Nunca divide entre
 * cero: sin datos devuelve 0 en los conteos y null en porcentajes y promedios.
 *
 * Nada aquí calcula nutrición ni toca a la IA: solo cuenta lo que ya quedó registrado.
 */
class PilotMetrics
{
    /**
     * @param  int|null  $nutritionistId  null = todos los nutriólogos
     * @return array<string, mixed>
     */
    public function summary(?int $nutritionistId = null, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $rows = $this->generations($nutritionistId, $from, $to);
        $total = $rows->count();
        $failed = $rows->where('valid_final', false)->count();

        $approved = $rows->where('approved', true);
        $unchanged = $approved->where('edited', false)->count();
        $changed = $approved->where('edited', true)->count();

        return [
            'generations_total' => $total,
            'generations_failed' => $failed,
            'valid_first_try_pct' => $this->pct($rows->where('valid_first_try', true)->count(), $total),
            'valid_final_pct' => $this->pct($rows->where('valid_final', true)->count(), $total),
            'avg_attempts' => $this->avg($rows->pluck('attempts')),
            'avg_latency_s' => $this->avg($rows->pluck('latency_ms'), 1 / 1000, 2),
            'avg_input_tokens' => $this->avg($rows->pluck('input_tokens'), 1, 0),
            'avg_output_tokens' => $this->avg($rows->pluck('output_tokens'), 1, 0),
            'ai_menus_approved' => $approved->count(),
            'ai_approved_unchanged' => $unchanged,
            'ai_approved_changed' => $changed,
            'ai_approved_unchanged_pct' => $this->pct($unchanged, $approved->count()),
            'ai_approved_changed_pct' => $this->pct($changed, $approved->count()),
            'avg_minutes_to_approval' => $this->avg($approved->pluck('minutes_to_approval')->filter(fn ($m) => $m !== null)),
            'origin' => $this->byOrigin($nutritionistId, $from, $to),
            'patients_created' => $this->scoped('patients', $nutritionistId, $from, $to)->count(),
            'consultations_created' => $this->scoped('consultations', $nutritionistId, $from, $to, 'consultations.patient_id')->count(),
            'plans_created' => $this->scoped('nutrition_plans', $nutritionistId, $from, $to, 'nutrition_plans.patient_id')->count(),
        ];
    }

    /**
     * Resumen de cada nutriólogo con actividad en el periodo (o con cuenta creada).
     *
     * @return array<int, array{name: string, metrics: array<string, mixed>}>
     */
    public function perNutritionist(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $out = [];
        foreach (User::query()->orderBy('id')->get(['id', 'name']) as $user) {
            $out[$user->id] = ['name' => $user->name, 'metrics' => $this->summary($user->id, $from, $to)];
        }

        return $out;
    }

    /**
     * Una fila por uso de la IA, de la más reciente a la más antigua. Sin datos personales:
     * solo identificadores. patient_initials se resuelve únicamente cuando se pide un límite
     * (tabla de la página), con las iniciales del paciente.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function generations(?int $nutritionistId = null, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?int $limit = null, bool $withInitials = false): Collection
    {
        $generations = AiGeneration::query()
            ->withoutGlobalScopes()
            ->when($nutritionistId, fn ($q) => $q->where('nutritionist_id', $nutritionistId))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->toImmutable()->startOfDay()))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to->toImmutable()->endOfDay()))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->when($limit, fn ($q) => $q->limit($limit))
            ->get();

        $menuType = (new Menu)->getMorphClass();
        $planType = (new NutritionPlan)->getMorphClass();

        $menus = Menu::query()
            ->whereIn('id', $generations->where('generatable_type', $menuType)->pluck('generatable_id'))
            ->get()->keyBy('id');

        $planIds = $generations->map(fn ($g) => match ($g->generatable_type) {
            $menuType => $menus->get($g->generatable_id)?->nutrition_plan_id,
            $planType => $g->generatable_id,
            default => null,
        });

        $initials = $withInitials ? $this->initialsByPlan($planIds->filter()->unique()->all()) : [];

        return $generations->values()->map(function (AiGeneration $g, int $i) use ($menus, $menuType, $planIds, $initials) {
            $menu = $g->generatable_type === $menuType ? $menus->get($g->generatable_id) : null;
            $approved = $menu?->status === 'approved';

            return [
                'id' => $g->id,
                'date' => $g->created_at,
                'nutritionist_id' => $g->nutritionist_id,
                'provider' => $g->provider,
                'attempts' => (int) $g->attempts,
                'valid_first_try' => (bool) $g->valid_first_try,
                'valid_final' => (bool) $g->valid_final,
                'latency_ms' => (int) $g->latency_ms,
                'input_tokens' => (int) $g->input_tokens,
                'output_tokens' => (int) $g->output_tokens,
                'approved' => $approved,
                'edited' => $menu ? (bool) $menu->edited_after_ai : null,
                'minutes_to_approval' => $approved && $menu->approved_at
                    ? abs($menu->approved_at->getTimestamp() - $menu->created_at->getTimestamp()) / 60
                    : null,
                'patient_initials' => $initials[$planIds[$i]] ?? null,
            ];
        });
    }

    /** @return array{ai: array{total: int, approved: int}, auto: array{total: int, approved: int}} */
    private function byOrigin(?int $nutritionistId, ?CarbonInterface $from, ?CarbonInterface $to): array
    {
        $out = ['ai' => ['total' => 0, 'approved' => 0], 'auto' => ['total' => 0, 'approved' => 0]];

        $q = DB::table('menus')
            ->join('nutrition_plans', 'nutrition_plans.id', '=', 'menus.nutrition_plan_id')
            ->join('patients', 'patients.id', '=', 'nutrition_plans.patient_id')
            ->whereIn('menus.origin', ['ai', 'auto'])
            ->when($nutritionistId, fn (Builder $q) => $q->where('patients.nutritionist_id', $nutritionistId));
        $this->dates($q, 'menus.created_at', $from, $to);

        foreach ($q->get(['menus.origin', 'menus.status']) as $row) {
            $out[$row->origin]['total']++;
            if ($row->status === 'approved') {
                $out[$row->origin]['approved']++;
            }
        }

        return $out;
    }

    /** Cuenta filas de $table creadas en el periodo, filtradas por el nutriólogo dueño del paciente. */
    private function scoped(string $table, ?int $nutritionistId, ?CarbonInterface $from, ?CarbonInterface $to, ?string $patientKey = null): Builder
    {
        $q = DB::table($table);
        if ($patientKey) {
            $q->join('patients', 'patients.id', '=', $patientKey);
        }
        $q->when($nutritionistId, fn (Builder $q) => $q->where('patients.nutritionist_id', $nutritionistId));

        return $this->dates($q, "$table.created_at", $from, $to);
    }

    private function dates(Builder $q, string $column, ?CarbonInterface $from, ?CarbonInterface $to): Builder
    {
        return $q
            ->when($from, fn (Builder $q) => $q->where($column, '>=', $from->toImmutable()->startOfDay()))
            ->when($to, fn (Builder $q) => $q->where($column, '<=', $to->toImmutable()->endOfDay()));
    }

    /** @return array<int, string> plan_id => iniciales del paciente */
    private function initialsByPlan(array $planIds): array
    {
        if ($planIds === []) {
            return [];
        }

        return DB::table('nutrition_plans')
            ->join('patients', 'patients.id', '=', 'nutrition_plans.patient_id')
            ->whereIn('nutrition_plans.id', $planIds)
            ->pluck('patients.name', 'nutrition_plans.id')
            ->map(fn (string $name) => (new Patient(['name' => $name]))->initials())
            ->all();
    }

    private function pct(int $part, int $whole): ?float
    {
        return $whole === 0 ? null : round($part / $whole * 100, 1);
    }

    private function avg(Collection $values, float $factor = 1, int $decimals = 1): ?float
    {
        return $values->isEmpty() ? null : round($values->avg() * $factor, $decimals);
    }
}
