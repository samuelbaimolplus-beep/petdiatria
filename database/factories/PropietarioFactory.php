<?php

namespace Database\Factories;

use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ClientesMascotas\Models\Propietario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Propietario>
 */
class PropietarioFactory extends Factory
{
    protected $model = Propietario::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_persona' => Persona::factory(),
        ];
    }
}
