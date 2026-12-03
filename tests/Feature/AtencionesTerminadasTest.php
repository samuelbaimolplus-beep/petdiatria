<?php

namespace Tests\Feature;

use App\Modulos\AgendaAtencion\Models\Atencion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AtencionesTerminadasTest extends TestCase
{
    public function test_se_cuentan_ambos_estados_y_se_distinguen_mascotas(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('atenciones', function (Blueprint $table) {
            $table->id('id_atencion');
            $table->unsignedBigInteger('id_paciente');
            $table->string('estado');
        });
        Schema::create('atencion_servicios', function (Blueprint $table) {
            $table->id('id_atencion_servicio');
            $table->unsignedBigInteger('id_atencion');
            $table->unsignedBigInteger('id_servicio');
        });

        DB::table('atenciones')->insert([
            ['id_atencion' => 1, 'id_paciente' => 10, 'estado' => 'FINALIZADA'],
            ['id_atencion' => 2, 'id_paciente' => 10, 'estado' => 'COMPLETADA'],
            ['id_atencion' => 3, 'id_paciente' => 20, 'estado' => 'EN_CURSO'],
            ['id_atencion' => 4, 'id_paciente' => 20, 'estado' => 'CANCELADA'],
        ]);
        DB::table('atencion_servicios')->insert([
            ['id_atencion' => 1, 'id_servicio' => 5],
            ['id_atencion' => 2, 'id_servicio' => 5],
            ['id_atencion' => 3, 'id_servicio' => 5],
        ]);

        $terminadas = Atencion::terminadas()->get();
        $this->assertCount(2, $terminadas);
        $this->assertSame(1, $terminadas->pluck('id_paciente')->unique()->count());
        $this->assertSame(2, Atencion::terminadas()->whereHas('atencionServicios',
            fn ($q) => $q->where('id_servicio', 5))->count());
    }
}
