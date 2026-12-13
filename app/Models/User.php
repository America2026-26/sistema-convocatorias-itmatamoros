<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Hidden(['password', 'remember_token', 'sexo', 'rfc', 'curp', 'diagonal', 'account_status'])]
class User extends Authenticatable
{
    public const ROLE_USER = 'usuario';

    public const ROLE_REVIEWER = 'dictaminador';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_HR = 'recursos_humanos';

    public const ACCOUNT_STATUS_PENDING = 'pending';

    public const ACCOUNT_STATUS_APPROVED = 'approved';

    public const ACCOUNT_STATUS_REJECTED = 'rejected';

    public const ACCOUNT_REVIEW_STATUSES = [
        self::ACCOUNT_STATUS_PENDING,
    ];

    public const ACCOUNT_STATUS_LABELS = [
        self::ACCOUNT_STATUS_PENDING => 'Pendiente',
        self::ACCOUNT_STATUS_APPROVED => 'Aprobada',
        self::ACCOUNT_STATUS_REJECTED => 'Rechazada',
    ];

    public const ROLE_LABELS = [
        self::ROLE_USER => 'Usuario',
        self::ROLE_REVIEWER => 'Dictaminador',
        self::ROLE_ADMIN => 'Administrador',
        self::ROLE_HR => 'Recursos Humanos',
    ];

    public const ADMINISTRATIVE_ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_HR,
    ];

    public const ROLES = [
        self::ROLE_USER,
        self::ROLE_REVIEWER,
        self::ROLE_ADMIN,
        self::ROLE_HR,
    ];

    public const MANAGED_ROLES = [
        self::ROLE_USER,
        self::ROLE_REVIEWER,
        self::ROLE_HR,
    ];

    public const SEX_MAN = 'hombre';

    public const SEX_WOMAN = 'mujer';

    public const SEXES = [
        self::SEX_MAN,
        self::SEX_WOMAN,
    ];

    public const SEX_LABELS = [
        self::SEX_MAN => 'Hombre',
        self::SEX_WOMAN => 'Mujer',
    ];

    public const APPLICANT_TYPES = [
        'aspirante_docente',
        'aspirante_no_docente',
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'curp',
        'rfc',
        'diagonal',
        'tipo_usuario',
        'plaza_jornada',
        'clave_presupuestal',
        'role',
        'sexo',
        'profile_photo_path',
    ];

    protected $attributes = [
        'account_status' => self::ACCOUNT_STATUS_APPROVED,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isUser(): bool
    {
        return $this->role === self::ROLE_USER;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isHumanResources(): bool
    {
        return $this->role === self::ROLE_HR;
    }

    public function hasAdministrativeAccess(): bool
    {
        return in_array($this->role, self::ADMINISTRATIVE_ROLES, true);
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? ucfirst($this->role);
    }

    public function accountStatusLabel(): string
    {
        return self::ACCOUNT_STATUS_LABELS[$this->account_status] ?? ucfirst($this->account_status);
    }

    public function isDictaminador(): bool
    {
        return $this->role === self::ROLE_REVIEWER;
    }

    public function postulaciones(): HasMany
    {
        return $this->hasMany(Postulacion::class);
    }
}
