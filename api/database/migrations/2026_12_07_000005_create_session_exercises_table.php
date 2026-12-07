<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_session_id')->constrained()->cascadeOnDelete();
            // Liga ao exercício do plano, mas sobrevive se ele for apagado.
            $table->foreignId('plan_exercise_id')->nullable()->constrained()->nullOnDelete();

            // "Foto" do exercício no dia do treino (snapshot). Se o plano mudar
            // ou for excluído depois, o histórico continua dizendo o que foi feito.
            $table->unsignedTinyInteger('position');
            $table->string('name');
            $table->unsignedTinyInteger('sets');
            $table->string('reps');

            $table->boolean('done')->default(false);
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_exercises');
    }
};
