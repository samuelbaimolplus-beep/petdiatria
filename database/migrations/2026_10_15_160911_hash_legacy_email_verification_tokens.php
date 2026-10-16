<?php

use App\Services\LegacyActivationOtp;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $legacyActivationOtp = new LegacyActivationOtp;
        $now = now();

        DB::table('usuarios')
            ->whereNotNull('email_verification_token')
            ->whereNull('email_verified_at')
            ->whereNotNull('email_verification_expires_at')
            ->where('email_verification_expires_at', '>', $now)
            ->select(['id_usuario', 'email_verification_token', 'email_verification_expires_at'])
            ->orderBy('id_usuario')
            ->chunkById(100, function ($users) use ($legacyActivationOtp, $now): void {
                foreach ($users as $user) {
                    if (! $legacyActivationOtp->shouldHash(
                        $user->email_verification_token,
                        $user->email_verification_expires_at ?? null,
                        null,
                        $now,
                    )) {
                        continue;
                    }

                    DB::table('usuarios')
                        ->where('id_usuario', $user->id_usuario)
                        ->where('email_verification_token', $user->email_verification_token)
                        ->whereNull('email_verified_at')
                        ->where('email_verification_expires_at', '>', $now)
                        ->update([
                            'email_verification_token' => Hash::make($user->email_verification_token),
                        ]);
                }
            }, 'id_usuario');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Activation OTP hashes cannot be reversed.');
    }
};
