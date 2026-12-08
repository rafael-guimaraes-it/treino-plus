<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 10)->default('aluno'); // 'aluno' ou 'personal'
            // Código que o personal passa para os alunos. Único: identifica o personal.
            $table->string('invite_code', 12)->nullable()->unique();
            // O personal do aluno. nullOnDelete: se o personal apagar a conta, o aluno fica sem personal.
            $table->foreignId('personal_id')->nullable()->constrained('users')->nullOnDelete();
        });

        // Autoria: quem montou e quem editou por último ("montado pelo personal Carlos · editado por você").
        Schema::table('workout_plans', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        });

        // ATENÇÃO (SQLite): adicionar uma chave estrangeira faz o Laravel RECRIAR a tabela
        // (o SQLite não tem "ALTER TABLE ... ADD FOREIGN KEY"). Nessa cópia, o índice parcial
        // "um plano ativo por usuário" volta SEM o "WHERE is_active = 1" — e vira "um plano
        // por usuário". Por isso ele é recriado aqui, do jeito certo. (Pego pelos testes.)
        DB::statement('DROP INDEX IF EXISTS workout_plans_one_active_per_user');
        DB::statement(
            'CREATE UNIQUE INDEX workout_plans_one_active_per_user ON workout_plans (user_id) WHERE is_active = 1'
        );

        // Presença: quem está com o editor deste plano aberto AGORA.
        // Não é trava: cada linha vale até "until"; o editor renova a cada ~20 s.
        // Se a pessoa fecha a aba, a linha expira sozinha em 1 minuto.
        Schema::create('plan_presences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('until');
            $table->unique(['workout_plan_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_presences');

        Schema::table('workout_plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('updated_by');
        });
        DB::statement('DROP INDEX IF EXISTS workout_plans_one_active_per_user'); // mesma razão do up()
        DB::statement(
            'CREATE UNIQUE INDEX workout_plans_one_active_per_user ON workout_plans (user_id) WHERE is_active = 1'
        );

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('personal_id');
            $table->dropUnique(['invite_code']);
            $table->dropColumn(['role', 'invite_code']);
        });
    }
};
