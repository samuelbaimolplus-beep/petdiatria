<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('n8n_vinculos_recepcion', function (Blueprint $table): void {
            $table->string('canal_id', 100)->primary();
            $table->foreignId('id_propietario')->constrained('propietarios', 'id_persona');
            $table->uuid('vinculo')->unique();
        });
        Schema::table('n8n_contactos_recepcion', function (Blueprint $table): void {
            $table->string('estado_chat', 16)->default('PENDIENTE');
            $table->foreignId('id_recepcionista')->nullable()->constrained('usuarios', 'id_usuario');
            $table->uuid('vinculo_chat')->nullable();
            $table->index(['estado_chat', 'id_contacto']);
        });
        DB::table('n8n_contactos_recepcion')->whereNotNull('atendido_en')->update(['estado_chat' => 'CERRADA']);
        DB::statement("CREATE UNIQUE INDEX n8n_recepcion_un_chat_activo ON n8n_contactos_recepcion (canal_id) WHERE estado_chat = 'EN_ATENCION'");

        Schema::create('n8n_mensajes_recepcion', function (Blueprint $table): void {
            $table->id('id_mensaje');
            $table->foreignId('id_contacto')->constrained('n8n_contactos_recepcion', 'id_contacto');
            $table->foreignId('id_recepcionista')->nullable()->constrained('usuarios', 'id_usuario');
            $table->string('remitente', 16);
            $table->string('referencia', 100)->unique();
            $table->text('texto');
            $table->timestamp('leido_en')->nullable();
            $table->string('estado', 16)->nullable();
            $table->unsignedInteger('intentos')->default(0);
            $table->uuid('reclamo')->nullable();
            $table->timestamp('disponible_en')->nullable();
            $table->timestamp('reclamado_en')->nullable();
            $table->timestamps();
            $table->index(['id_contacto', 'id_mensaje']);
            $table->index(['estado', 'disponible_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('n8n_mensajes_recepcion');
        DB::statement('DROP INDEX n8n_recepcion_un_chat_activo');
        Schema::table('n8n_contactos_recepcion', function (Blueprint $table): void {
            $table->dropIndex(['estado_chat', 'id_contacto']);
            $table->dropConstrainedForeignId('id_recepcionista');
            $table->dropColumn(['estado_chat', 'vinculo_chat']);
        });
        Schema::dropIfExists('n8n_vinculos_recepcion');
    }
};
