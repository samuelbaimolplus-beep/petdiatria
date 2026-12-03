<?php

namespace Database\Factories;

use App\Modulos\ServiciosEspeciales\Models\Internacion;
use App\Modulos\ServiciosEspeciales\Models\SeguimientoInternacion;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeguimientoInternacion>
 */
class SeguimientoInternacionFactory extends Factory
{
    protected $model = SeguimientoInternacion::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_internacion' => Internacion::factory(),
            'id_profesional' => Profesional::factory(),
            'fecha_hora' => fake()->dateTimeBetween('-2 weeks', 'now'),
            'cuidados' => fake()->paragraph(),
            'observaciones' => fake()->optional()->sentence(),
        ];
    }
}
