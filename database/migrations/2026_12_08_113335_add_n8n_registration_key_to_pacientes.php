<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pacientes', function (Blueprint $table): void {
            $table->string('clave_registro_n8n', 100)->nullable();
            $table->unique(['id_propietario', 'clave_registro_n8n']);
        });
    }

    public function down(): void
    {
        Schema::table('pacientes', function (Blueprint $table): void {
            $table->dropUnique(['id_propietario', 'clave_registro_n8n']);
            $table->dropColumn('clave_registro_n8n');
        });
    }
};
