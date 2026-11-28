<?php

namespace App\Models;

use Database\Factories\ConsultationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Consultation extends Model
{
    /** @use HasFactory<ConsultationFactory> */
    use HasFactory;

    public const SUMMARY_STATUSES = ['none' => 'Sin resumen', 'draft' => 'Borrador', 'approved' => 'Aprobado'];

    protected $fillable = ['consulted_at', 'reason', 'notes', 'ai_summary', 'summary_status'];

    protected function casts(): array
    {
        return [
            'consulted_at' => 'datetime',
            'ai_summary' => 'array',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function measurement(): HasOne
    {
        return $this->hasOne(Measurement::class);
    }
}
