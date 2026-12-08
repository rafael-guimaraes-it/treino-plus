<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Os valores guardados passam a ser os dos enums do PHP (app/Enums), em inglês.
 * As colunas são as mesmas: só o conteúdo é traduzido. O down() desfaz a tradução.
 */
return new class extends Migration
{
    /** tabela => coluna => [valor antigo => valor novo] */
    private const MAPA = [
        'workout_plans' => [
            'goal' => ['hipertrofia' => 'hypertrophy', 'forca' => 'strength', 'emagrecimento' => 'fat_loss', 'condicionamento' => 'conditioning'],
            'level' => ['iniciante' => 'beginner', 'intermediario' => 'intermediate', 'avancado' => 'advanced'],
            'equipment' => ['academia_completa' => 'full_gym', 'halteres' => 'dumbbells', 'casa_sem_equipamento' => 'bodyweight'],
        ],
        'users' => [
            'role' => ['aluno' => 'student', 'personal' => 'trainer'],
            'personal_status' => ['pendente' => 'pending', 'aprovado' => 'approved', 'recusado' => 'rejected'],
        ],
        'session_exercises' => [
            'suggestion_source' => ['ia' => 'ai', 'regra' => 'rule'],
        ],
    ];

    public function up(): void
    {
        $this->translate(fn (array $par) => $par);

        $this->setRoleDefault('student');
    }

    public function down(): void
    {
        $this->translate(fn (array $par) => array_flip($par));

        $this->setRoleDefault('aluno');
    }

    /** Novo usuário sem papel informado nasce aluno: o default da coluna acompanha o novo valor. */
    private function setRoleDefault(string $padrao): void
    {
        Schema::table('users', function (Blueprint $table) use ($padrao) {
            $table->string('role', 10)->default($padrao)->change();
        });
    }

    private function translate(callable $direcao): void
    {
        DB::transaction(function () use ($direcao) {
            foreach (self::MAPA as $tabela => $colunas) {
                foreach ($colunas as $coluna => $valores) {
                    foreach ($direcao($valores) as $de => $para) {
                        DB::table($tabela)->where($coluna, $de)->update([$coluna => $para]);
                    }
                }
            }
        });
    }
};
