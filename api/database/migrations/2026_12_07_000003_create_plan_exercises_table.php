<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_day_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('name');
            $table->unsignedTinyInteger('sets');
            // reps e descanso são texto: a IA devolve faixas ("8-12") e unidades ("60s").
            $table->string('reps');
            $table->string('rest');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_exercises');
    }
};
