<?php

namespace App\Models;

use Database\Factories\PostulacionVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostulacionVersion extends Model
{
    /** @use HasFactory<PostulacionVersionFactory> */
    use HasFactory;

    protected $table = 'postulacion_versiones';

    protected $fillable = [
        'postulacion_id',
        'numero_version',
        'informacion',
        'documentos',
        'enviado_por',
        'enviado_en',
    ];

    protected function casts(): array
    {
        return [
            'informacion' => 'array',
            'documentos' => 'array',
            'enviado_en' => 'datetime',
        ];
    }

    public function postulacion(): BelongsTo
    {
        return $this->belongsTo(Postulacion::class);
    }

    public function enviadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enviado_por')->withTrashed();
    }
}
