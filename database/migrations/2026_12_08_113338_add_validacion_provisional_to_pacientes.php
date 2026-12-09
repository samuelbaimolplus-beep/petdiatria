<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pacientes', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_raza')->nullable()->change();
            $table->foreignId('id_especie_sin_raza')->nullable()->constrained('especies', 'id_especie');
            $table->boolean('pendiente_validacion')->default(false);
            $table->string('huella_registro_n8n', 64)->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pacientes ADD CONSTRAINT pacientes_especie_sin_raza_check CHECK (id_raza IS NULL OR id_especie_sin_raza IS NULL)');
        }

        Schema::table('n8n_contactos_recepcion', function (Blueprint $table): void {
            $table->foreignId('id_paciente')->nullable()->constrained('pacientes', 'id_paciente')->nullOnDelete();
            $table->foreignId('id_servicio')->nullable()->constrained('servicios', 'id_servicio')->nullOnDelete();
            $table->date('fecha_preferida')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('pacientes')->whereNull('id_raza')->exists()) {
            throw new RuntimeException('Hay pacientes sin raza. El esquema anterior no puede conservar esos registros.');
        }

        Schema::table('n8n_contactos_recepcion', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('id_paciente');
            $table->dropConstrainedForeignId('id_servicio');
            $table->dropColumn('fecha_preferida');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pacientes DROP CONSTRAINT pacientes_especie_sin_raza_check');
        }

        Schema::table('pacientes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('id_especie_sin_raza');
            $table->dropColumn(['pendiente_validacion', 'huella_registro_n8n']);
            $table->unsignedBigInteger('id_raza')->nullable(false)->change();
        });
    }
};
