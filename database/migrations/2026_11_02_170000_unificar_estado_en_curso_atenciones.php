<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('atenciones')->where('estado', 'EN_PROCESO')->update(['estado' => 'EN_CURSO']);
    }

    public function down(): void
    {
        // La unificación de nombres no se revierte: no se puede distinguir un
        // EN_CURSO original de un EN_PROCESO histórico sin inventar información.
    }
};
