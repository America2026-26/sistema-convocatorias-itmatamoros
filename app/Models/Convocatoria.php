<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Convocatoria extends Model
{
    public const PUBLICATION_VALIDITY_DAYS = 60;

    public const REVIEW_MIN_BUSINESS_DAYS = 15;

    public const REVIEW_MAX_BUSINESS_DAYS = 30;

    public const INCONFORMITY_NATURAL_DAYS = 10;

    public const TEACHING_POSITIONS = [
        'E3617' => 'Nivel 17 · ½ Tiempo (+6a9 hrs)',
        'E3717' => 'Nivel 17 · ¾ Tiempo (+6a9 hrs)',
        'E3817' => 'Nivel 17 · Tiempo Completo',
        'E3615' => 'Nivel 15 · ½ Tiempo',
        'E3715' => 'Nivel 15 · ¾ Tiempo',
        'E3815' => 'Nivel 15 · Tiempo Completo',
        'E3613' => 'Nivel 13 · ½ Tiempo',
        'E3713' => 'Nivel 13 · ¾ Tiempo',
        'E3813' => 'Nivel 13 · Tiempo Completo',
        'E3611' => 'Nivel 11 · ½ Tiempo',
        'E3711' => 'Nivel 11 · ¾ Tiempo',
        'E3811' => 'Nivel 11 · Tiempo Completo',
        'E3609' => 'Nivel 09 · ½ Tiempo',
        'E3709' => 'Nivel 09 · ¾ Tiempo',
        'E3809' => 'Nivel 09 · Tiempo Completo',
        'E3607' => 'Nivel 07 · ½ Tiempo',
        'E3707' => 'Nivel 07 · ¾ Tiempo',
        'E3807' => 'Nivel 07 · Tiempo Completo',
    ];

    public const EVALUATION_TESTS = [
        'Crítica escrita del programa de estudios o investigación',
        'Exposición escrita de tema (máximo 20 cuartillas)',
        'Exposición oral de los puntos anteriores',
        'Interrogatorio sobre la materia',
        'Prueba didáctica (con al menos 48 horas de anticipación)',
        'Formulación de un proyecto de investigación',
        'Desarrollo de prácticas correspondientes',
    ];

    public const KNOWLEDGE_AREAS = [
        'Arte, Arquitectura y Diseño',
        'Ciencias Biológicas y Agropecuarias',
        'Ciencias de la Salud',
        'Ciencias Económico-Administrativas',
        'Ciencias Exactas e Ingenierías',
        'Ciencias Sociales y Humanidades',
    ];

    public const CLOSED_PROCESS_TYPES = [
        'promocion' => 'Promoción',
        'compactacion' => 'Compactación',
        'regularizacion' => 'Regularización',
    ];

    protected $fillable = [
        'titulo',
        'numero_convocatoria',
        'tipo_concurso',
        'tipo_personal',
        'categoria_nivel',
        'plaza_disponible',
        'jornada_horario',
        'salario',
        'fecha_inicio',
        'fecha_fin',
        'fecha_publicacion',
        'estatus',
        'requisitos_especificos',
        'detalles_especificos',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'fecha_publicacion' => 'datetime',
            'salario' => 'decimal:2',
            'detalles_especificos' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Convocatoria $convocatoria): void {
            if (($convocatoria->estatus ?? 'Activa') !== 'Borrador' && $convocatoria->fecha_publicacion === null) {
                $convocatoria->fecha_publicacion = now();
            }
        });
    }

    public function postulaciones(): HasMany
    {
        return $this->hasMany(Postulacion::class);
    }

    public function availablePositionsCount(): int
    {
        $configuredCount = filter_var(
            data_get($this->detalles_especificos, 'plazas_disponibles'),
            FILTER_VALIDATE_INT,
        );

        if ($configuredCount !== false) {
            return max(0, $configuredCount);
        }

        if (preg_match('/^\s*(-?\d+)/', (string) $this->plaza_disponible, $matches) === 1) {
            return max(0, (int) $matches[1]);
        }

        return 1;
    }

    public function isOpen(): bool
    {
        return $this->estatus === 'Activa'
            && now()->betweenIncluded(
                $this->fecha_inicio->copy()->startOfDay(),
                $this->fecha_fin->copy()->endOfDay(),
            );
    }

    public function isClosed(): bool
    {
        return $this->estatus === 'Cerrada'
            || $this->fecha_fin->startOfDay()->isBefore(today()->startOfDay());
    }

    public function correctionEditingDeadline(): Carbon
    {
        return $this->fecha_fin->copy()->startOfDay()->subDays(2)->endOfDay();
    }

    public function acceptsEditingCorrections(): bool
    {
        return $this->isOpen()
            && now()->lessThanOrEqualTo($this->correctionEditingDeadline());
    }

    /**
     * @return array<string, mixed>
     */
    public function schedule(): array
    {
        $storedSchedule = data_get(
            $this->detalles_especificos,
            'cronograma',
            [],
        );

        if (! is_array($storedSchedule)) {
            return [];
        }

        return $storedSchedule;
    }

    public function reviewerDeadline(): ?Carbon
    {
        if ($this->fecha_publicacion === null) {
            return null;
        }

        $storedDeadline = data_get($this->detalles_especificos, 'fecha_limite_dictamenes')
            ?? data_get($this->detalles_especificos, 'fecha_fin_vigencia');

        if (is_string($storedDeadline) && $storedDeadline !== '') {
            return Carbon::parse($storedDeadline)->startOfDay();
        }

        $deadline = $this->fecha_publicacion->copy()->startOfDay();

        return $deadline->addDays(self::PUBLICATION_VALIDITY_DAYS - 1);
    }

    public function isVisibleToReviewer(): bool
    {
        $deadline = $this->reviewerDeadline();

        return $this->estatus !== 'Borrador'
            && $deadline !== null
            && today()->lessThanOrEqualTo($deadline);
    }

    public function exceedsReviewerDeadline(): bool
    {
        $deadline = $this->reviewerDeadline();

        return $deadline !== null && $this->fecha_fin->greaterThan($deadline);
    }

    public function reviewerDeadlineUnit(): string
    {
        return 'días naturales';
    }

    /**
     * @return list<string>
     */
    public function availableClosedProcesses(): array
    {
        $processes = $this->detalles_especificos['procesos_cerrados'] ?? null;

        if (! is_array($processes) || $processes === []) {
            return array_keys(self::CLOSED_PROCESS_TYPES);
        }

        return array_values(array_filter(
            $processes,
            static fn (mixed $process): bool => is_string($process)
                && array_key_exists($process, self::CLOSED_PROCESS_TYPES),
        ));
    }

    public function scopeVisibleToReviewer(Builder $query): Builder
    {
        $naturalCutoff = today()->subDays(self::PUBLICATION_VALIDITY_DAYS - 1)->toDateString();
        $today = today()->toDateString();

        return $query
            ->whereNotNull('fecha_publicacion')
            ->where('estatus', '<>', 'Borrador')
            ->where(function (Builder $query) use ($naturalCutoff, $today): void {
                $query->whereDate('detalles_especificos->fecha_limite_dictamenes', '>=', $today)
                    ->orWhere(function (Builder $query) use ($today): void {
                        $query->whereNull('detalles_especificos->fecha_limite_dictamenes')
                            ->whereDate('detalles_especificos->fecha_fin_vigencia', '>=', $today);
                    })
                    ->orWhere(function (Builder $query) use ($naturalCutoff): void {
                        $query->whereNull('detalles_especificos->fecha_limite_dictamenes')
                            ->whereNull('detalles_especificos->fecha_fin_vigencia')
                            ->whereDate('fecha_publicacion', '>=', $naturalCutoff);
                    });
            });
    }

    /**
     * Obtiene las claves de plazas docentes ocupadas.
     *
     * @return list<string>
     */
    public function occupiedTeachingPositions(): array
    {
        $details = $this->detalles_especificos ?? [];
        $occupied = [];

        foreach ((array) ($details['plazas_ocupadas'] ?? []) as $code) {
            if (is_string($code) && array_key_exists($code, self::TEACHING_POSITIONS)) {
                $occupied[] = $code;
            }
        }

        return array_values(array_unique($occupied));
    }

    /**
     * @return array<string, array{label: string, description: string}>
     */
    public function applicantDocumentRequirements(): array
    {
        return match ([$this->tipo_personal, $this->tipo_concurso]) {
            ['Docente', 'Abierta'] => [
                'cv_documentado' => [
                    'label' => 'Currículum Vitae documentado en PDF',
                    'description' => 'Debe incluir constancias de experiencia docente y profesional.',
                ],
                'titulos_grados' => [
                    'label' => 'Título(s) profesional(es) y/o grado(s) académico(s) en PDF',
                    'description' => 'Copia del título de licenciatura, maestría o doctorado acorde a la disciplina y nivel a concursar.',
                ],
                'cedula_profesional' => [
                    'label' => 'Cédula profesional en PDF',
                    'description' => 'Documento legal que avale el ejercicio de su profesión.',
                ],
                'identificacion_oficial' => [
                    'label' => 'Identificación oficial vigente en PDF',
                    'description' => 'Credencial para votar (INE) o pasaporte.',
                ],
            ],
            ['Docente', 'Cerrada'] => [
                'antiguedad_definitiva' => [
                    'label' => 'Constancia de antigüedad definitiva en PDF',
                    'description' => 'Documento que avale al menos un año de servicio ininterrumpido en la categoría y nivel actual.',
                ],
                'cv_actualizacion_merito' => [
                    'label' => 'Currículum de actualización docente y mérito académico en PDF',
                    'description' => 'Comprobantes de cursos de superación, elaboración de material didáctico, publicaciones o proyectos recientes.',
                ],
                'evaluaciones_desempeno' => [
                    'label' => 'Evaluaciones del desempeño docente en PDF',
                    'description' => 'Constancias o historial de evaluaciones satisfactorias en su periodo activo.',
                ],
            ],
            ['No docente', 'Abierta'] => [
                'solicitud_cv' => [
                    'label' => 'Solicitud de empleo o Curriculum Vitae en PDF',
                    'description' => 'Detalle su historial laboral y sus datos generales.',
                ],
                'comprobante_estudios' => [
                    'label' => 'Comprobante de estudios en PDF',
                    'description' => 'Certificado, título o diploma que acredite la escolaridad mínima requerida para el puesto.',
                ],
                'identificacion_curp' => [
                    'label' => 'Identificación oficial y CURP en PDF',
                    'description' => 'Adjunte ambos documentos en un solo archivo PDF.',
                ],
                'certificado_medico' => [
                    'label' => 'Certificado médico general en PDF',
                    'description' => 'Documento requerido institucionalmente para descartar impedimentos físicos para el puesto.',
                ],
            ],
            ['No docente', 'Cerrada'] => [
                'constancia_base_antiguedad' => [
                    'label' => 'Constancia de base y antigüedad en PDF',
                    'description' => 'Documento oficial que avale un mínimo de seis meses de base en la categoría inmediata inferior.',
                ],
                'comprobantes_capacitacion_escolaridad' => [
                    'label' => 'Comprobantes de capacitación y escolaridad en PDF',
                    'description' => 'Diplomas o constancias de cursos internos que aporten puntos al factor de conocimientos.',
                ],
                'historial_laboral' => [
                    'label' => 'Constancia de historial laboral o expediente en PDF',
                    'description' => 'Emitida por Recursos Humanos para validar disciplina y puntualidad.',
                ],
            ],
        };
    }
}
