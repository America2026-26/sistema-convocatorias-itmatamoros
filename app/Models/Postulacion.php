<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Postulacion extends Model
{
    protected $table = 'postulaciones';

    public const STATUS_PENDING = 'pendiente';

    public const STATUS_APPROVED = 'aprobada';

    public const STATUS_REJECTED = 'rechazada';

    public const STATUS_RETURNED = 'devuelta';

    public const STATUS_ADMIN_APPROVED = 'validada_administrativamente';

    public const STATUS_ADMIN_REJECTED = 'rechazada_administrativamente';

    public const FINAL_STATUS_APPROVED = 'aprobada';

    public const FINAL_STATUS_NOT_APPROVED = 'no_aprobada';

    public const INCONFORMITY_PERIOD_DAYS = 10;

    public const DOCUMENT_STORAGE_DISK_LOCAL = 'local';

    public const DOCUMENT_STORAGE_DISK_ONEDRIVE = 'onedrive';

    public const DOCUMENT_STORAGE_DISK_ONEDRIVE_SYNC = 'onedrive_sync';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_RETURNED,
        self::STATUS_ADMIN_APPROVED,
        self::STATUS_ADMIN_REJECTED,
    ];

    protected $fillable = [
        'convocatoria_id',
        'user_id',
        'estatus',
        'informacion',
        'documento_path',
        'documento_storage_disk',
        'revisado_por',
        'revisado_en',
        'comentarios_revision',
        'devolucion_solicitada_en',
        'resultado_final',
        'documento_resultado_path',
        'documento_resultado_storage_disk',
        'resultado_revisado_por',
        'resultado_revisado_en',
        'documento_resultado_definitivo_path',
        'documento_resultado_definitivo_storage_disk',
        'resultado_definitivo_revisado_por',
        'resultado_definitivo_en',
    ];

    protected function casts(): array
    {
        return [
            'informacion' => 'array',
            'revisado_en' => 'datetime',
            'devolucion_solicitada_en' => 'datetime',
            'resultado_revisado_en' => 'datetime',
            'resultado_definitivo_en' => 'datetime',
        ];
    }

    public function convocatoria(): BelongsTo
    {
        return $this->belongsTo(Convocatoria::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisado_por')->withTrashed();
    }

    public function revisorResultadoFinal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resultado_revisado_por')->withTrashed();
    }

    public function revisorResultadoDefinitivo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resultado_definitivo_revisado_por')->withTrashed();
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(PostulacionDocumento::class);
    }

    public function versiones(): HasMany
    {
        return $this->hasMany(PostulacionVersion::class)->orderBy('numero_version');
    }

    public function inconformidad(): HasOne
    {
        return $this->hasOne(Inconformidad::class);
    }

    public function hasAppealablePreliminaryResult(): bool
    {
        return $this->estatus === self::STATUS_APPROVED
            && $this->resultado_final === self::FINAL_STATUS_NOT_APPROVED
            && $this->resultado_revisado_en !== null
            && $this->resultado_definitivo_en === null;
    }

    public function awaitsDefinitiveResult(): bool
    {
        return $this->hasAppealablePreliminaryResult()
            && ! $this->isInconformidadPeriodOpen()
            && ! $this->inconformidad()->exists();
    }

    public function inconformidadDeadline(): ?Carbon
    {
        if (! $this->hasAppealablePreliminaryResult()) {
            return null;
        }

        return $this->resultado_revisado_en?->copy()
            ->startOfDay()
            ->addDays(self::INCONFORMITY_PERIOD_DAYS)
            ->endOfDay();
    }

    public function isInconformidadPeriodOpen(): bool
    {
        $deadline = $this->inconformidadDeadline();

        return $deadline !== null && now()->lessThanOrEqualTo($deadline);
    }
}
