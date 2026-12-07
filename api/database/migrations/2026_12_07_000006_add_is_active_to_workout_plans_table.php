<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workout_plans', function (Blueprint $table) {
            $table->boolean('is_active')->default(false);
        });

        // "Só um plano ativo" garantido PELO BANCO, não só pelo código:
        // índice único parcial — vale apenas para as linhas com is_active = 1.
        // Assim podem existir vários inativos, mas nunca dois ativos, nem se
        // um bug ou um acesso direto ao banco tentar.
        // (O schema builder do Laravel não tem índice parcial, por isso o SQL puro.
        //  SQLite e PostgreSQL aceitam essa sintaxe; MySQL não tem índice parcial.)
        DB::statement(
            'CREATE UNIQUE INDEX workout_plans_one_active ON workout_plans (is_active) WHERE is_active = 1'
        );

        // Quem já tem planos salvos não fica sem plano ativo depois da migration:
        // o mais recente vira o ativo (o mesmo comportamento que a tela Hoje tinha).
        $maisRecente = DB::table('workout_plans')->max('id');
        if ($maisRecente) {
            DB::table('workout_plans')->where('id', $maisRecente)->update(['is_active' => true]);
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS workout_plans_one_active');

        Schema::table('workout_plans', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
