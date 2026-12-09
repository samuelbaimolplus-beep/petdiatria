<?php

namespace App\Modulos\ServiciosProfesionales\Models;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\BloqueoAgenda;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\ParticipacionAtencion;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ServiciosEspeciales\Models\SeguimientoInternacion;
use Database\Factories\ProfesionalFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[UseFactory(ProfesionalFactory::class)]
class Profesional extends Model
{
    use HasFactory;

    public function esEstetico(): bool
    {
        $especialidad = Str::lower(Str::ascii((string) $this->especialidad));

        return (bool) preg_match('/\b(?:estetic[oa]s?|peluquer\w*|groom\w*)\b/', $especialidad)
            || $this->servicios()->where('categoria', 'ESTETICA')->exists();
    }

    /** Respeta las especies nombradas expresamente en la especialidad. */
    public function atiendeEspecie(string $especie): bool
    {
        if ($this->esEstetico()) {
            return (new \App\Modulos\ClientesMascotas\Models\Especie(['nombre' => $especie]))->admiteEstetica();
        }
        $patrones = [
            'perro' => '/\b(?:canin[oa]s?|perr[oa]s?)\b/',
            'gato' => '/\b(?:felin[oa]s?|gat[oa]s?)\b/',
            'conejo' => '/\b(?:conej[oa]s?|lagomorf[oa]s?)\b/',
            'ave' => '/\b(?:aves?|aviar|aviares)\b/',
        ];
        $especialidad = Str::lower(Str::ascii((string) $this->especialidad));
        $nombreEspecie = Str::lower(Str::ascii($especie));
        $especificadas = array_keys(array_filter($patrones, fn ($patron) => preg_match($patron, $especialidad)));
        if ($especificadas === []) {
            return true;
        }
        foreach ($patrones as $grupo => $patron) {
            if (preg_match($patron, $nombreEspecie)) {
                return in_array($grupo, $especificadas, true);
            }
        }

        return false;
    }

    protected $table = 'profesionales';

    protected $primaryKey = 'id_persona';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'id_persona', 'especialidad', 'registro_profesional', 'estado',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'id_persona', 'id_persona');
    }

    public function usuario(): HasOne
    {
        return $this->hasOne(Usuario::class, 'id_persona', 'id_persona')->internas();
    }

    public function servicios(): BelongsToMany
    {
        return $this->belongsToMany(
            Servicio::class,
            'profesional_servicio',
            'id_profesional',
            'id_servicio',
            'id_persona'
        );
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'id_profesional', 'id_persona');
    }

    public function horarios(): HasMany
    {
        return $this->hasMany(HorarioProfesional::class, 'id_profesional', 'id_persona');
    }

    public function bloqueosAgenda(): HasMany
    {
        return $this->hasMany(BloqueoAgenda::class, 'id_profesional', 'id_persona');
    }

    public function participacionesAtencion(): HasMany
    {
        return $this->hasMany(ParticipacionAtencion::class, 'id_profesional', 'id_persona');
    }

    public function seguimientosInternacion(): HasMany
    {
        return $this->hasMany(SeguimientoInternacion::class, 'id_profesional', 'id_persona');
    }
}
