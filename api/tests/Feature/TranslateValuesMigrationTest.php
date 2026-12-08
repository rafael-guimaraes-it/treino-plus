<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * DatabaseMigrations, e não RefreshDatabase: a migration muda o default de uma coluna, o que no
 * SQLite recria a tabela users. Dentro da transação do RefreshDatabase o SQLite não deixa desligar
 * as chaves estrangeiras, e recriar users apagaria os planos em cascata, coisa que não acontece
 * num "php artisan migrate" de verdade.
 */
class TranslateValuesMigrationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_migration_traduz_os_valores_ja_gravados_e_o_down_desfaz(): void
    {
        $arquivo = '2026_12_08_000007_translate_stored_values_to_english.php';
        $migration = require database_path("migrations/{$arquivo}");

        // Volta o banco para logo depois desta migration: as que vieram depois
        // (ex.: a que renomeou personal_status) não existiam quando ela rodou.
        $depois = collect(glob(database_path('migrations/*.php')))->filter(fn ($f) => basename($f) > $arquivo)->count();
        $this->artisan('migrate:rollback', ['--step' => $depois]);

        // Dados como estavam antes desta migration.
        $aluno = User::factory()->create();
        $personal = User::factory()->create();
        DB::table('users')->where('id', $aluno->id)->update(['role' => 'aluno']);
        DB::table('users')->where('id', $personal->id)->update(['role' => 'personal', 'personal_status' => 'pendente']);
        $planoId = DB::table('workout_plans')->insertGetId([
            'user_id' => $aluno->id, 'title' => 'Antigo', 'goal' => 'emagrecimento', 'level' => 'avancado',
            'equipment' => 'casa_sem_equipamento', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertSame('student', DB::table('users')->where('id', $aluno->id)->value('role'));
        $this->assertSame('trainer', DB::table('users')->where('id', $personal->id)->value('role'));
        $this->assertSame('pending', DB::table('users')->where('id', $personal->id)->value('personal_status'));
        $plano = DB::table('workout_plans')->find($planoId);
        $this->assertSame(['fat_loss', 'advanced', 'bodyweight'], [$plano->goal, $plano->level, $plano->equipment]);

        $migration->down();

        $this->assertSame('personal', DB::table('users')->where('id', $personal->id)->value('role'));
        $this->assertSame('emagrecimento', DB::table('workout_plans')->where('id', $planoId)->value('goal'));
    }
}
