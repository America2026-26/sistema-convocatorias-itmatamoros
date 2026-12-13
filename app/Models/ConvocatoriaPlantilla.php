<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConvocatoriaPlantilla extends Model
{
    public const TYPE_OPEN = 'Abierta';

    public const TYPE_CLOSED = 'Cerrada';

    public const TYPE_NON_TEACHING = 'No docente';

    public const TYPES = [
        self::TYPE_OPEN,
        self::TYPE_CLOSED,
        self::TYPE_NON_TEACHING,
    ];

    public const ORIGIN_SYSTEM = 'sistema';

    public const ORIGIN_UPLOAD = 'docx';

    protected $fillable = [
        'tipo_concurso',
        'origen',
        'archivo_nombre',
        'archivo_path',
        'storage_disk',
        'es_actual',
        'publicado_por',
    ];

    protected function casts(): array
    {
        return [
            'es_actual' => 'boolean',
        ];
    }

    public function publicador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publicado_por')->withTrashed();
    }

    public function isSystemTemplate(): bool
    {
        return $this->origen === self::ORIGIN_SYSTEM;
    }

    public function isUploadedDocx(): bool
    {
        return $this->origen === self::ORIGIN_UPLOAD;
    }
}
