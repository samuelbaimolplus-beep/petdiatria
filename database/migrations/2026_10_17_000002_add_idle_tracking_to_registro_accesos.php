<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('registro_accesos')) {
            return;
        }

        Schema::table('registro_accesos', function (Blueprint $table) {
            if (! Schema::hasColumn('registro_accesos', 'session_id')) {
                $table->string('session_id', 120)->nullable()->index();
            }
            if (! Schema::hasColumn('registro_accesos', 'last_activity_at')) {
                $table->timestamp('last_activity_at')->nullable()->index();
            }
        });

        // Give existing active records a deployment grace period; subsequent
        // requests keep this timestamp current and the scheduler closes stale ones.
        DB::table('registro_accesos')
            ->where('estado', 'ACTIVA')
            ->whereNull('last_activity_at')
            ->update(['last_activity_at' => now()]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('registro_accesos')) {
            return;
        }

        Schema::table('registro_accesos', function (Blueprint $table) {
            if (Schema::hasColumn('registro_accesos', 'session_id')) {
                $table->dropIndex(['session_id']);
                $table->dropColumn('session_id');
            }
            if (Schema::hasColumn('registro_accesos', 'last_activity_at')) {
                $table->dropIndex(['last_activity_at']);
                $table->dropColumn('last_activity_at');
            }
        });
    }
};
