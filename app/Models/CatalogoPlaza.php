<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Hidden(['nombre', 'rfc', 'curp', 'diagonal'])]
class CatalogoPlaza extends Model
{
    public const PERSONNEL_TEACHING = 'Docente';

    public const PERSONNEL_NON_TEACHING = 'No docente';

    protected $fillable = [
        'tipo_personal',
        'clave_presupuestal',
        'nombre',
        'rfc',
        'curp',
        'diagonal',
        'categoria',
        'descripcion_plaza',
        'grupo_puesto',
        'horas_plaza',
        'dias_trabajo',
        'horario_labores',
        'area_conocimiento',
        'disciplina_area_conocimiento',
        'asignaturas',
        'adscripcion',
        'departamento_adscripcion',
        'perfil_academico_requerido',
        'requisitos_reglamentarios',
        'periodo_contratacion',
        'escolaridad_minima',
        'competencias',
        'requisitos_ingreso',
        'ur',
        'generales',
        'alternativa',
        'alternativa_i',
        'alternativa_ii',
        'tipo_alternativa',
    ];

    protected function casts(): array
    {
        return [
            'asignaturas' => 'array',
        ];
    }
}
