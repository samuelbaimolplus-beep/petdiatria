<?php

namespace App\Modulos\AgendaAtencion\Models;

use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[\Illuminate\Database\Eloquent\Attributes\UseFactory(\Database\Factories\CitaFactory::class)]
class Cita extends Model
{
    use HasFactory;

    public const ESTADOS_PROGRAMADOS = ['PENDIENTE', 'PROGRAMADA', 'CONFIRMADA'];

    protected $table = 'citas';

    protected $primaryKey = 'id_cita';

    public $timestamps = false;

    protected $fillable = [
        'id_cita', 'id_paciente', 'id_profesional', 'fecha_hora_inicio',
        'fecha_hora_fin', 'estado', 'motivo_cancelacion', 'origen',
    ];

    protected function casts(): array
    {
        return [
            'fecha_hora_inicio' => 'datetime',
            'fecha_hora_fin' => 'datetime',
        ];
    }

    public function getFechaHoraAttribute()
    {
        return $this->fecha_hora_inicio;
    }

    public function sesionContratada(): ?object
    {
        return Schema::hasTable('sesiones_suscripcion')
            ? DB::table('sesiones_suscripcion')->where('id_cita', $this->getKey())->first()
            : null;
    }

    public function admiteCambiosAgenda(): bool
    {
        return in_array($this->estado, self::ESTADOS_PROGRAMADOS, true);
    }

    public function admiteAdmision(): bool
    {
        return in_array($this->estado, ['CONFIRMADA', 'EN_ATENCION'], true);
    }

    public function admiteInasistencia(): bool
    {
        return $this->admiteCambiosAgenda()
            && $this->fecha_hora_fin !== null
            && $this->fecha_hora_fin->lte(now());
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'id_paciente', 'id_paciente');
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class, 'id_profesional', 'id_persona');
    }

    public function servicios(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Modulos\ServiciosProfesionales\Models\Servicio::class, 'detalle_citas', 'id_cita', 'id_servicio')
            ->withPivot('costo_estimado');
    }

    public function detalleCitas(): HasMany
    {
        return $this->hasMany(DetalleCita::class, 'id_cita', 'id_cita');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleCita::class, 'id_cita', 'id_cita');
    }

    public function servicioDomicilio(): HasOne
    {
        return $this->hasOne(ServicioDomicilio::class, 'id_cita', 'id_cita');
    }

    public function atenciones(): HasMany
    {
        return $this->hasMany(Atencion::class, 'id_cita', 'id_cita');
    }

    public function recordatorios(): HasMany
    {
        return $this->hasMany(Recordatorio::class, 'id_cita', 'id_cita');
    }
}
