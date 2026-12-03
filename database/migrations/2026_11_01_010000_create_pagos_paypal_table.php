<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos_paypal', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('token_acceso', 64);
            $table->foreignId('id_usuario')->constrained('usuarios', 'id_usuario');
            $table->foreignId('id_atencion')->nullable()->constrained('atenciones', 'id_atencion');
            $table->foreignId('id_pago')->nullable()->unique()->constrained('pagos', 'id_pago');
            $table->decimal('monto_bob', 10, 2);
            $table->decimal('monto_usd', 10, 2);
            $table->decimal('tipo_cambio', 14, 6);
            $table->string('estado', 20)->default('CREADO');
            $table->string('proveedor_order_id', 64)->nullable()->unique();
            $table->string('proveedor_capture_id', 64)->nullable()->unique();
            $table->text('approval_url')->nullable();
            $table->text('observaciones')->nullable();
            $table->text('detalle_revision')->nullable();
            $table->timestamps();
            $table->index(['id_atencion', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_paypal');
    }
};
