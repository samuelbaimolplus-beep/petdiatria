<?php

use App\Modulos\AdministracionSeguridad\Services\PermisosSistema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', fn (Blueprint $t) => $t->boolean('permisos_configurados')->default(false));
        Schema::table('tratamientos', function (Blueprint $t) {
            foreach (['medicamento', 'dosis', 'frecuencia', 'via_administracion'] as $campo) {
                $t->string($campo, 255)->nullable();
            }
            $t->unsignedInteger('duracion_dias')->nullable();
        });
        Schema::table('cirugias', fn (Blueprint $t) => $t->text('medicamentos_administrados')->nullable());
        Schema::table('controles_cirugia', function (Blueprint $t) {
            $t->text('observaciones')->nullable();
            $t->text('medicamentos_administrados')->nullable();
        });
        Schema::table('atenciones', function (Blueprint $t) {
            $t->boolean('es_urgencia')->default(false);
            $t->string('motivo_urgencia', 255)->nullable();
        });
        DB::table('atenciones')->whereIn('id_atencion', DB::table('atencion_veterinarias')->where('tipo', 'EMERGENCIA')->select('id_atencion'))->update(['es_urgencia' => true]);
        DB::table('atenciones')->where('observaciones', 'like', 'Ingreso de urgencia: %')->update(['es_urgencia' => true]);
        Schema::table('pagos', function (Blueprint $t) {
            $t->string('clave_operacion', 64)->nullable()->unique();
            $t->string('operacion_huella', 64)->nullable();
            $t->string('concepto', 255)->nullable();
        });
        Schema::table('pago_atencions', function (Blueprint $t) {
            $t->decimal('descuento_aplicado', 10, 2)->nullable();
            $t->string('motivo_descuento', 255)->nullable();
        });
        Schema::table('cierre_cajas', function (Blueprint $t) {
            $t->dateTime('periodo_desde')->nullable()->index();
            $t->dateTime('periodo_hasta')->nullable()->index();
            foreach (['total_ingresos', 'total_egresos', 'efectivo_esperado', 'efectivo_contado'] as $campo) {
                $t->decimal($campo, 12, 2)->nullable();
            }
            $t->string('huella', 64)->nullable();
        });
        Schema::create('cierre_metodos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('id_cierre')->constrained('cierre_cajas', 'id_cierre');
            $t->unsignedBigInteger('id_metodo_pago')->nullable();
            $t->string('metodo', 100);
            $t->decimal('total', 12, 2);
        });
        Schema::create('control_caja', fn (Blueprint $t) => $t->unsignedInteger('id')->primary());
        DB::table('control_caja')->insert(['id' => 1]);
        PermisosSistema::inicializar();
    }

    public function down(): void
    {
        Schema::dropIfExists('cierre_metodos');
        Schema::dropIfExists('control_caja');
        Schema::table('cierre_cajas', function (Blueprint $t) {
            $t->dropIndex(['periodo_desde']);
            $t->dropIndex(['periodo_hasta']);
            $t->dropColumn(['periodo_desde', 'periodo_hasta', 'total_ingresos', 'total_egresos', 'efectivo_esperado', 'efectivo_contado', 'huella']);
        });
        Schema::table('pago_atencions', fn (Blueprint $t) => $t->dropColumn(['descuento_aplicado', 'motivo_descuento']));
        Schema::table('pagos', function (Blueprint $t) {
            $t->dropUnique(['clave_operacion']);
            $t->dropColumn(['clave_operacion', 'operacion_huella', 'concepto']);
        });
        Schema::table('atenciones', fn (Blueprint $t) => $t->dropColumn(['es_urgencia', 'motivo_urgencia']));
        Schema::table('controles_cirugia', fn (Blueprint $t) => $t->dropColumn(['observaciones', 'medicamentos_administrados']));
        Schema::table('cirugias', fn (Blueprint $t) => $t->dropColumn('medicamentos_administrados'));
        Schema::table('tratamientos', fn (Blueprint $t) => $t->dropColumn(['medicamento', 'dosis', 'frecuencia', 'via_administracion', 'duracion_dias']));
        Schema::table('roles', fn (Blueprint $t) => $t->dropColumn('permisos_configurados'));
    }
};
