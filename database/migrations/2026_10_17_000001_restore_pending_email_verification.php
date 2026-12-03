<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Corrige las cuentas marcadas como verificadas al crearse aunque aún
     * conservaran su código OTP pendiente de uso.
     */
    public function up(): void
    {
        DB::table('usuarios')
            ->whereNotNull('email_verified_at')
            ->whereNotNull('email_verification_token')
            ->update(['email_verified_at' => null]);
    }

    /**
     * No se restaura el estado anterior: un OTP pendiente no demuestra
     * que el usuario haya verificado la dirección de correo.
     */
    public function down(): void
    {
        // Intencionalmente sin reversión de datos.
    }
};
