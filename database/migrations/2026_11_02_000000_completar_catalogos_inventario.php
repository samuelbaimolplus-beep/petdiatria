<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $conocidos = ['detalle_ventas|tr_actualizar_stock_venta', 'detalle_compras|tr_agregar_inventario_compra', 'uso_producto_atencions|tr_descontar_inventario_atencion'];
            $triggers = DB::select("SELECT t.tgname, c.relname AS tabla, pg_get_functiondef(t.tgfoid) AS funcion FROM pg_trigger t JOIN pg_class c ON c.oid=t.tgrelid JOIN pg_namespace n ON n.oid=c.relnamespace WHERE NOT t.tgisinternal AND t.tgenabled<>'D' AND n.nspname=current_schema()");
            foreach ($triggers as $trigger) {
                if (stripos($trigger->funcion, 'movimiento_inventarios') !== false && ! in_array($trigger->tabla.'|'.$trigger->tgname, $conocidos, true)) {
                    throw new RuntimeException('Revise el automatismo de inventario no reconocido: '.$trigger->tgname);
                }
            }
        }
        Schema::table('productos', function (Blueprint $t) {
            $t->string('uso_catalogo', 10)->nullable()->index();
            $t->decimal('precio_compra', 10, 2)->nullable();
        });
        Schema::table('proveedores', function (Blueprint $t) {
            $t->string('tipo_productos', 255)->nullable();
            $t->string('nit_normalizado', 50)->nullable()->unique();
        });
        Schema::table('lotes', function (Blueprint $t) {
            $t->string('numero_normalizado', 50)->nullable();
            $t->unique(['id_producto', 'numero_normalizado']);
        });
        Schema::create('operaciones_inventario', function (Blueprint $t) {
            $t->id('id_operacion');
            $t->uuid('clave')->unique();
            $t->foreignId('id_usuario')->constrained('usuarios', 'id_usuario');
            $t->string('tipo', 30);
            $t->string('huella', 64);
            $t->text('resultado')->nullable();
            $t->dateTime('fecha_hora');
        });
        Schema::table('movimiento_inventarios', function (Blueprint $t) {
            $t->index(['id_producto', 'id_lote'], 'movimientos_producto_lote_idx');
            $t->text('justificacion')->nullable();
            $t->unsignedBigInteger('id_movimiento_origen')->nullable()->index();
            $t->foreignId('id_operacion')->nullable()->constrained('operaciones_inventario', 'id_operacion');
        });

        // Solo evidencia explícita. No se crean lotes ni costos históricos.
        DB::table('productos')->orderBy('id_producto')->chunkById(100, function ($productos) {
            foreach ($productos as $p) {
                $medico = in_array(strtoupper((string) $p->tipo), ['MEDICAMENTO', 'INSUMO'])
                    || DB::table('medicamentos')->where('id_producto', $p->id_producto)->exists()
                    || DB::table('uso_producto_atencions')->where('id_producto', $p->id_producto)->exists();
                $tienda = strtoupper((string) $p->tipo) === 'PETSHOP'
                    || DB::table('detalle_ventas')->where('id_producto', $p->id_producto)->exists();
                DB::table('productos')->where('id_producto', $p->id_producto)->update(['uso_catalogo' => $medico ? ($tienda ? 'AMBOS' : 'MEDICO') : ($tienda ? 'PETSHOP' : null)]);
            }
        }, 'id_producto');
        $grupos = DB::table('proveedores')->get()->groupBy(fn ($p) => preg_replace('/[\s-]+/u', '', strtoupper(trim((string) $p->nit))));
        foreach ($grupos as $nit => $filas) {
            if ($nit !== '' && $filas->count() === 1) {
                DB::table('proveedores')->where('id_proveedor', $filas->first()->id_proveedor)->update(['nit_normalizado' => (string) $nit]);
            }
        }
        foreach (DB::table('lotes')->get()->groupBy(fn ($l) => $l->id_producto.'|'.strtoupper(trim((string) $l->numero_lote))) as $filas) {
            $numero = strtoupper(trim((string) $filas->first()->numero_lote));
            if ($numero !== '' && $filas->count() === 1) {
                DB::table('lotes')->where('id_lote', $filas->first()->id_lote)->update(['numero_normalizado' => $numero]);
            }
        }
        if (DB::getDriverName() === 'pgsql') {
            foreach (['detalle_ventas' => 'tr_actualizar_stock_venta', 'detalle_compras' => 'tr_agregar_inventario_compra', 'uso_producto_atencions' => 'tr_descontar_inventario_atencion'] as $tabla => $trigger) {
                DB::statement('DROP TRIGGER IF EXISTS '.$trigger.' ON '.$tabla);
            }
        }
    }

    public function down(): void
    {
        Schema::table('movimiento_inventarios', function (Blueprint $t) {
            $t->dropIndex('movimientos_producto_lote_idx');
            $t->dropForeign(['id_operacion']);
            $t->dropIndex(['id_movimiento_origen']);
            $t->dropColumn(['justificacion', 'id_movimiento_origen', 'id_operacion']);
        });
        Schema::dropIfExists('operaciones_inventario');
        Schema::table('lotes', function (Blueprint $t) {
            $t->dropUnique(['id_producto', 'numero_normalizado']);
            $t->dropColumn('numero_normalizado');
        });
        Schema::table('proveedores', function (Blueprint $t) {
            $t->dropUnique(['nit_normalizado']);
            $t->dropColumn(['tipo_productos', 'nit_normalizado']);
        });
        Schema::table('productos', function (Blueprint $t) {
            $t->dropIndex(['uso_catalogo']);
            $t->dropColumn(['uso_catalogo', 'precio_compra']);
        });
        // No se reinstalan automatismos de stock que duplicarían las escrituras PHP.
    }
};
