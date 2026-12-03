<?php

namespace Database\Factories;

use App\Modulos\AdministracionSeguridad\Models\Configuracion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Configuracion>
 */
class ConfiguracionFactory extends Factory
{
    protected $model = Configuracion::class;

    public function definition(): array
    {
        return [
            'clave' => fake()->unique()->word().'_'.fake()->randomNumber(4),
            'valor' => fake()->sentence(),
        ];
    }
}
