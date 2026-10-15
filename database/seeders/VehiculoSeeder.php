<?php

namespace Database\Seeders;

use App\Models\Vehiculo;
use Illuminate\Database\Seeder;

class VehiculoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Vehiculo::updateOrCreate(
            ['placa' => '7412-VAN'],
            ['modelo' => 'Van de transporte', 'estado' => 'ACTIVO']
        );
    }
}
