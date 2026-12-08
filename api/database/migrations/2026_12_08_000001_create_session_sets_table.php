<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Uma linha por SÉRIE executada: "série 2 do supino: 32,5 kg × 8".
        // É o dado que a IA vai usar para ajustar a carga — a queda de reps
        // entre as séries é o melhor sinal de que a carga está no limite.
        Schema::create('session_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_exercise_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('set_number');
            // decimal e não float: 32,5 kg tem que voltar 32,5, não 32,4999...
            // nullable: exercício com o peso do corpo (flexão, barra) não tem carga.
            $table->decimal('load_kg', 6, 2)->nullable();
            $table->unsignedSmallInteger('reps');
            $table->timestamps();

            // A série 2 de um exercício existe uma vez só: salvar de novo atualiza.
            $table->unique(['session_exercise_id', 'set_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_sets');
    }
};
