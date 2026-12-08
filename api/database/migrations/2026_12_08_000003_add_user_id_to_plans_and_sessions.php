<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cada plano e cada sessão passam a ter dono.
        // nullable: os dados criados antes do login ainda não têm dono; o comando
        // `php artisan treino:assumir-dados email` passa esses dados para um usuário.
        // Sem dono, ninguém vê (toda consulta filtra pelo usuário logado).
        Schema::table('workout_plans', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
        });

        // A sessão também guarda o dono, e não só via plano: ela sobrevive à
        // exclusão do plano (plan_day_id vira null) e continua sendo de alguém.
        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
        });

        // "Um plano ativo" agora vale POR USUÁRIO: o índice parcial passa a ser em user_id.
        DB::statement('DROP INDEX IF EXISTS workout_plans_one_active');
        DB::statement(
            'CREATE UNIQUE INDEX workout_plans_one_active_per_user ON workout_plans (user_id) WHERE is_active = 1'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS workout_plans_one_active_per_user');
        DB::statement(
            'CREATE UNIQUE INDEX workout_plans_one_active ON workout_plans (is_active) WHERE is_active = 1'
        );

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
        Schema::table('workout_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
