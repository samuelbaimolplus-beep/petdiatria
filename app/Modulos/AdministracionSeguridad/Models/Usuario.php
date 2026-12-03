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

    protected $table = 'usuarios';

    protected $primaryKey = 'id_usuario';

    public $timestamps = false;

    protected $fillable = [
        'id_usuario', 'id_persona', 'nombre_usuario', 'password_hash',
        'estado', 'ultimo_acceso',
        'email_verified_at', 'email_verification_token', 'email_verification_expires_at',
        'two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes',
    ];

    protected $hidden = [
        'password_hash',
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
        $roles = PermisosSistema::rolesVigentes($this)->pluck('nombre');
        $realRoles = $roles->map(fn ($nombre) => PermisosSistema::nombre($nombre))->all();

        $isRealSuperAdmin = in_array('SUPER_ADMIN', $realRoles, true);
        $isRealAdmin = in_array('ADMIN', $realRoles, true) || in_array('ADMINISTRADOR', $realRoles, true);

        // SEC: Solo en entorno local o tests — si hay un rol activo en sesión para demos
        if ((app()->isLocal() || app()->runningUnitTests()) && session()->has('demo_role')) {
            $demoRole = (string) session('demo_role');

            // Seguridad jerárquica:
            // 1. Roles operativos no pueden usar simulación
            if (! $isRealSuperAdmin && ! $isRealAdmin) {
                session()->forget('demo_role');
            } elseif (! $isRealSuperAdmin && $demoRole === 'SUPER_ADMIN') {
                // 2. Un Admin NO puede simular a Super-Admin
                session()->forget('demo_role');
            } else {
                return $demoRole;
            }
        }

        return $isRealSuperAdmin ? 'SUPER_ADMIN' : ($roles->first() ?? 'SIN_ROL');
    }

    private function rolesVigentes(): BelongsToMany
    {
        return $this->roles()->where(fn ($q) => $q->whereNull('roles.estado')->orWhere('roles.estado', '!=', 'INACTIVO'));
    }

    public function esSuperAdministrador(): bool
    {
        return PermisosSistema::rolesVigentes($this)->pluck('nombre')
            ->contains(fn ($nombre) => PermisosSistema::nombre($nombre) === 'SUPER_ADMIN');
    }

    public function hasRole(string|array $roles): bool
    {
        $roles = is_array($roles) ? $roles : [$roles];
        $normalizedTargets = array_map(PermisosSistema::nombre(...), $roles);
        if (in_array('SUPER_ADMIN', $normalizedTargets, true) && $this->esSuperAdministrador()) {
            return true;
        }

        $currentRole = PermisosSistema::nombre($this->rol_principal);
        if ($currentRole === 'SIN_ROL' || empty($currentRole)) {
            return false;
        }

        if ($currentRole === 'ESTETICO' && in_array('SPA', $normalizedTargets, true)) {
            return true;
        }
        if ($currentRole === 'SPA' && in_array('ESTETICO', $normalizedTargets, true)) {
            return true;
        }

        return in_array($currentRole, $normalizedTargets, true);
    }

    public function canWriteClinical(): bool
    {
        if ($this->estado !== 'ACTIVO') {
            return false;
        }
        $roles = PermisosSistema::rolesVigentes($this);
        if ($roles->contains(fn ($r) => PermisosSistema::nombre($r->nombre) === 'SUPER_ADMIN')) {
            return true;
        }
        $veterinarios = $roles->filter(fn ($r) => PermisosSistema::nombre($r->nombre) === 'VETERINARIO');
        if ($veterinarios->isEmpty()) {
            return false;
        }
        if ($veterinarios->contains(fn ($r) => ! $r->permisos_configurados)) {
            return true;
        }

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
        if ($this->esSuperAdministrador()) {
            return true;
        }

        return $this->rolesVigentes()
            ->whereHas('permisos', function ($q) use ($permiso) {
                $q->where('nombre', $permiso)->orWhere('codigo', $permiso);
            })
            ->exists();
    }
}
