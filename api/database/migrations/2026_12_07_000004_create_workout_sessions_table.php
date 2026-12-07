<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uma sessão = o treino de UM dia do plano, executado numa DATA específica.
        // O plano é o modelo que se repete; a sessão é o que de fato aconteceu.
        Schema::create('workout_sessions', function (Blueprint $table) {
            $table->id();
            // nullOnDelete (e não cascade): excluir o plano NÃO apaga o histórico.
            $table->foreignId('plan_day_id')->nullable()->constrained()->nullOnDelete();
            $table->string('day_name'); // cópia do nome do dia no momento do treino
            $table->date('date');
            $table->timestamps();

            // Um treino por dia do plano por data: "Treinar hoje" duas vezes
            // reabre a mesma sessão em vez de criar outra.
            $table->unique(['plan_day_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_sessions');
    }
};
