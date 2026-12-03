<?php

namespace Database\Factories;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rol>
 */
class RolFactory extends Factory
{
    protected $model = Rol::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->regexify('[A-Z]{4,8}_[A-Z_]{4,12}'),
            'descripcion' => fake()->optional()->sentence(),
        ];
    }
}
