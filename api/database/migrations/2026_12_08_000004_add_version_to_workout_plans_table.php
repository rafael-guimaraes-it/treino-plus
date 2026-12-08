<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Controle de concorrência OTIMISTA: cada edição salva soma 1.
        // Quem salva diz "editei a partir da versão 3"; se o banco já está na 4,
        // outra pessoa salvou no meio — a edição é recusada (409) em vez de apagar a dela.
        Schema::table('workout_plans', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('workout_plans', function (Blueprint $table) {
            $table->dropColumn('version');
        });
    }
};
