<?php

namespace App\Modulos\AdministracionSeguridad\Models;

use App\Modulos\AdministracionSeguridad\Services\PermisosSistema;
use App\Modulos\CajaPagos\Models\CierreCaja;
use App\Modulos\CajaPagos\Models\DevolucionPago;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\InventarioProductos\Models\MovimientoInventario;
use App\Modulos\InventarioProductos\Models\Venta;
use Database\Factories\UsuarioFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

#[UseFactory(UsuarioFactory::class)]
class Usuario extends Model implements AuthenticatableContract
{
    use Authenticatable;
    use HasFactory;

    public const INTERNO = 'INTERNO';
    public const CLIENTE = 'CLIENTE';
    public const PENDIENTE_ACTIVACION = 'PENDIENTE_ACTIVACION';

    protected $table = 'usuarios';

    protected $primaryKey = 'id_usuario';

    public $timestamps = false;

    protected $fillable = [
        'id_usuario', 'id_persona', 'nombre_usuario', 'password_hash',
        'estado', 'ultimo_acceso', 'tipo_cuenta', 'correo_seguridad',
        'email_verified_at', 'email_verification_token', 'email_verification_expires_at',
        'two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes',
    ];

    protected $hidden = [
        'password_hash',
        'correo_seguridad',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'email_verification_token',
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
            'email_verification_expires_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'ultimo_acceso' => 'datetime',
            'two_factor_recovery_codes' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $usuario): void {
            if (self::tiposDisponibles() && ! array_key_exists('correo_seguridad', $usuario->getAttributes())) {
                $usuario->correo_seguridad = $usuario->persona?->email;
            }
        });
    }

    public static function tiposDisponibles(): bool
    {
        $request = app()->bound('request') ? request() : null;
        if ($request?->attributes->has('usuarios_tipos_disponibles')) {
            return $request->attributes->get('usuarios_tipos_disponibles');
        }
        $disponible = Schema::hasColumn('usuarios', 'tipo_cuenta');
        $request?->attributes->set('usuarios_tipos_disponibles', $disponible);

        return $disponible;
    }

    public function esCliente(): bool
    {
        return ($this->getAttributes()['tipo_cuenta'] ?? self::INTERNO) === self::CLIENTE;
    }

    public function scopeInternas(Builder $query): Builder
    {
        return self::tiposDisponibles() ? $query->where('usuarios.tipo_cuenta', self::INTERNO) : $query;
    }

    public function correoDeSeguridad(): ?string
    {
        return array_key_exists('correo_seguridad', $this->getAttributes())
            ? $this->correo_seguridad : $this->persona?->email;
    }

    public function hasVerifiedEmail(): bool
    {
        return ! is_null($this->email_verified_at);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return ! is_null($this->two_factor_confirmed_at) && ! empty($this->two_factor_secret);
    }

    public function isAdministrator(): bool
    {
        return $this->hasRole(['SUPER_ADMIN', 'ADMIN']);
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getNameAttribute(): string
    {
        if ($this->persona) {
            return trim("{$this->persona->nombre} {$this->persona->apellido1}");
        }

        return $this->nombre_usuario;
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'id_persona', 'id_persona');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'usuario_rol', 'id_usuario', 'id_rol');
    }

    public function cierresCaja(): HasMany
    {
        return $this->hasMany(CierreCaja::class, 'id_usuario', 'id_usuario');
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'id_usuario', 'id_usuario');
    }

    public function movimientoInventarios(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'id_usuario', 'id_usuario');
    }

    public function devolucionesPago(): HasMany
    {
        return $this->hasMany(DevolucionPago::class, 'id_usuario', 'id_usuario');
    }

    public function getNombreCompletoAttribute(): string
    {
        if ($this->persona) {
            return trim("{$this->persona->nombre} {$this->persona->apellido1} {$this->persona->apellido2}");
        }

        return $this->nombre_usuario;
    }

    public function getRememberTokenName(): ?string
    {
        return null;
    }

    protected function twoFactorSecret(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                if (empty($value)) {
                    return null;
                }
                try {
                    return Crypt::decryptString($value);
                } catch (\Throwable) {
                    return $value;
                }
            },
            set: function ($value) {
                if (empty($value)) {
                    return null;
                }

                return Crypt::encryptString($value);
            }
        );
    }

    public function getRolPrincipalAttribute(): string
    {
        if ($this->esCliente()) {
            return self::CLIENTE;
        }

        $roles = PermisosSistema::rolesEfectivos($this)->pluck('nombre');
        $nombres = $roles->map(PermisosSistema::nombre(...));

        if ($nombres->contains('SUPER_ADMIN')) {
            return 'SUPER_ADMIN';
        }

        return $roles->first(fn ($r) => PermisosSistema::nombre($r) !== 'TRANSPORTE') ?? $roles->first() ?? 'SIN_ROL';
    }

    public function esSuperAdministrador(): bool
    {
        return ! $this->esCliente() && PermisosSistema::rolesVigentes($this)->contains(fn ($rol) => PermisosSistema::nombre($rol->nombre) === 'SUPER_ADMIN');
    }

    public function hasRole(string|array $roles): bool
    {
        if ($this->estado !== 'ACTIVO') {
            return false;
        }

        $normalizar = static fn ($nombre) => match (PermisosSistema::nombre($nombre)) {
            'ESTETICO' => 'SPA',
            'ADMINISTRADOR' => 'ADMIN',
            default => PermisosSistema::nombre($nombre),
        };

        if ($this->esCliente()) {
            return in_array(self::CLIENTE, array_map($normalizar, (array) $roles), true);
        }
        $buscados = array_map($normalizar, (array) $roles);

        return PermisosSistema::rolesEfectivos($this)->contains(fn ($rol) => in_array($normalizar($rol->nombre), $buscados, true));
    }

    public function puedeRegistrarUrgencia(): bool
    {
        return $this->hasRole(['SUPER_ADMIN', 'RECEPCION', 'VETERINARIO'])
            && $this->canAccessModule('atenciones', 'write');
    }

    public function canWriteClinical(): bool
    {
        return $this->canAccessModule('historial_clinico', 'write');
    }

    public function canAccessModule(string $module, string $action = 'view'): bool
    {
        return PermisosSistema::permite($this, $module, $action);
    }

    public function hasPermission(string $permiso): bool
    {
        if ($this->estado !== 'ACTIVO') {
            return false;
        }
        if ($this->hasRole('SUPER_ADMIN')) {
            return true;
        }

        return PermisosSistema::rolesEfectivos($this)->contains(fn ($rol) => $rol->permisos
            ->contains(fn ($p) => $p->nombre === $permiso || $p->codigo === $permiso));
    }
}
