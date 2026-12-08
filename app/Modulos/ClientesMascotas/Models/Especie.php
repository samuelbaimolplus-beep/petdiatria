<?php

namespace App\Modulos\ClientesMascotas\Models;

use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

#[\Illuminate\Database\Eloquent\Attributes\UseFactory(\Database\Factories\EspecieFactory::class)]
class Especie extends Model
{
    use HasFactory;

    protected $table = 'especies';

    protected $primaryKey = 'id_especie';

    public $timestamps = false;

    protected $fillable = [
        'id_especie', 'nombre',
    ];

    public function admiteEstetica(): bool
    {
        return (bool) preg_match('/^(?:perr[oa]s?|canin[oa]s?|gat[oa]s?|felin[oa]s?)$/', Str::lower(Str::ascii(trim($this->nombre))));
    }

    public static function validarEstetica(?self $especie, string $campo = 'id_paciente'): void
    {
        if (! $especie?->admiteEstetica()) {
            throw ValidationException::withMessages([$campo => 'Los servicios de estética solo están disponibles para perros y gatos, de cualquier raza.']);
        }
    }

    public function razas(): HasMany
    {
        return $this->hasMany(Raza::class, 'id_especie', 'id_especie');
    }

    public function tiemposEstimados(): HasMany
    {
        return $this->hasMany(TiempoEstimado::class, 'id_especie', 'id_especie');
    }
}
