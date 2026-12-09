<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('n8n_verificaciones', function (Blueprint $table) {
            $table->id('id_verificacion');

            $table->unsignedBigInteger('id_propietario');
            $table->string('canal_id', 100);
            $table->string('codigo_hash', 255);
            $table->unsignedSmallInteger('intentos')->default(0);

            $table->timestamp('expira_en');
            $table->timestamp('verificado_en')->nullable();

            $table->string('sesion_hash', 64)->nullable()->unique();
            $table->timestamp('sesion_expira_en')->nullable();

            $table->timestamps();

            $table->foreign('id_propietario')
                ->references('id_persona')
                ->on('propietarios')
                ->cascadeOnDelete();

            $table->unique(['id_propietario', 'canal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('n8n_verificaciones');
    }
};
