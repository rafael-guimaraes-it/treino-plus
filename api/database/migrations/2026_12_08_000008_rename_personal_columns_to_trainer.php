<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * As colunas do personal passam a usar o mesmo nome da API e dos enums ("trainer").
 * Só renomeia: os dados e a chave estrangeira continuam os mesmos.
 * Feito antes do deploy: com o banco de produção cheio, renomear coluna já pede mais cuidado.
 */
return new class extends Migration
{
    private const NOMES = [
        'personal_id' => 'trainer_id',
        'personal_status' => 'trainer_status',
        'personal_reviewed_at' => 'trainer_reviewed_at',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (self::NOMES as $antigo => $novo) {
                $table->renameColumn($antigo, $novo);
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (self::NOMES as $antigo => $novo) {
                $table->renameColumn($novo, $antigo);
            }
        });
    }
};
