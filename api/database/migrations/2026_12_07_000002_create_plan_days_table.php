<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_days', function (Blueprint $table) {
            $table->id();
            // cascadeOnDelete: apagar o plano apaga os dias junto.
            $table->foreignId('workout_plan_id')->constrained()->cascadeOnDelete();
            // Dia da semana no padrão ISO-8601: 1 = segunda ... 7 = domingo.
            $table->unsignedTinyInteger('weekday');
            $table->unsignedTinyInteger('position'); // ordem: Dia A, B, C...
            $table->string('name');
            $table->string('focus');
            $table->timestamps();

            // O mesmo plano não pode ter dois treinos na mesma segunda.
            $table->unique(['workout_plan_id', 'weekday']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_days');
    }
};
