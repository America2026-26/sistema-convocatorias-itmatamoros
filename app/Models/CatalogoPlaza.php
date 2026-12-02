<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogoPlaza extends Model
{
    public const PERSONNEL_TEACHING = 'Docente';

    public const PERSONNEL_NON_TEACHING = 'No docente';

    protected $fillable = [
        'tipo_personal',
        'clave_presupuestal',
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
    ];

    protected function casts(): array
    {
        return [
            'asignaturas' => 'array',
        ];
    }
}
