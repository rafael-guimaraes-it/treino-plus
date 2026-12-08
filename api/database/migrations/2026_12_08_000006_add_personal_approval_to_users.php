<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ser personal não é mais autodeclarado: a conta nasce "pendente" e só passa a
        // valer depois que alguém responsável aprova (hoje pelo terminal; depois, pela tela de admin).
        Schema::table('users', function (Blueprint $table) {
            $table->string('personal_status', 10)->nullable();       // pendente | aprovado | recusado (só para personal)
            $table->timestamp('personal_reviewed_at')->nullable();
        });

        // Personais criados antes desta regra também passam pela aprovação,
        // e o código de convite deles deixa de valer até lá.
        DB::table('users')->where('role', 'personal')->update(['personal_status' => 'pendente', 'invite_code' => null]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['personal_status', 'personal_reviewed_at']);
        });
    }
};
