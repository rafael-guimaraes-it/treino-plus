<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A sugestão fica gravada na sessão: reabrir a tela não chama a IA de novo
        // (cota do Gemini), e o histórico guarda o que foi sugerido x o que foi feito.
        Schema::table('session_exercises', function (Blueprint $table) {
            $table->decimal('suggested_load_kg', 6, 2)->nullable();
            $table->string('suggested_reps', 10)->nullable();
            $table->string('suggestion_reason', 255)->nullable();
            $table->string('suggestion_source', 10)->nullable(); // 'ia' ou 'regra'
        });
    }

    public function down(): void
    {
        Schema::table('session_exercises', function (Blueprint $table) {
            $table->dropColumn(['suggested_load_kg', 'suggested_reps', 'suggestion_reason', 'suggestion_source']);
        });
    }
};
