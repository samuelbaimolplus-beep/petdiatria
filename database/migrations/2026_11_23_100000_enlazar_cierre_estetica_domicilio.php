<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('atenciones', fn (Blueprint $tabla) => $tabla->decimal('costo_domicilio', 10, 2)->nullable());
        Schema::table('atencion_esteticas', fn (Blueprint $tabla) => $tabla->text('observaciones_cierre')->nullable());
        Schema::table('servicio_domicilios', function (Blueprint $tabla) {
            $tabla->text('notas_solicitud')->nullable();
            $tabla->text('conformidad')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('servicio_domicilios', fn (Blueprint $tabla) => $tabla->dropColumn(['notas_solicitud', 'conformidad']));
        Schema::table('atencion_esteticas', fn (Blueprint $tabla) => $tabla->dropColumn('observaciones_cierre'));
        Schema::table('atenciones', fn (Blueprint $tabla) => $tabla->dropColumn('costo_domicilio'));
    }
};
