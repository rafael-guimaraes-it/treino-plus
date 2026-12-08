<?php

use App\Http\Controllers\AlunoController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContaController;
use App\Http\Controllers\OptionsController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\PresenceController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\SetController;
use Illuminate\Support\Facades\Route;

/*
| Autorização: cada rota que recebe um id diz QUEM pode usá-la (->can(...)),
| conferido pelas policies em app/Policies. Este arquivo é o mapa completo de
| "quem pode o quê" da API. Sem permissão, a resposta é 404 (não revela se o id existe).
*/

// ---------- públicas ----------
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

// ---------- exigem login ----------
Route::middleware('auth')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Vínculo com o personal (o aluno digita o código; pode sair quando quiser).
    Route::post('/me/trainer/preview', [ContaController::class, 'conferirPersonal'])->middleware('throttle:login');
    Route::post('/me/trainer', [ContaController::class, 'vincularPersonal'])->middleware('throttle:login');
    Route::delete('/me/trainer', [ContaController::class, 'desvincularPersonal']);
    Route::post('/me/invite-code', [ContaController::class, 'novoCodigo']);

    // Telas do personal: só alunos que entraram com o código dele (UserPolicy::manage).
    Route::get('/students', [AlunoController::class, 'index']);
    Route::get('/students/{aluno}', [AlunoController::class, 'show'])->can('manage', 'aluno');
    Route::post('/students/{aluno}/plans', [AlunoController::class, 'storePlan'])->can('manage', 'aluno');
    Route::get('/students/{aluno}/progress', [AlunoController::class, 'progress'])->can('manage', 'aluno');

    // Gera com a IA (não grava). Limitado por usuário: a cota do Gemini é uma só.
    Route::get('/options', [OptionsController::class, 'index']);

    Route::post('/plan/generate', [PlanController::class, 'generate'])->middleware('throttle:ia');

    // Planos: a listagem e o cadastro já são do usuário logado (escopo no controller).
    Route::get('/plans', [PlanController::class, 'index']);
    Route::post('/plans', [PlanController::class, 'store']);
    Route::get('/plans/{plan}', [PlanController::class, 'show'])->can('view', 'plan');
    Route::put('/plans/{plan}', [PlanController::class, 'update'])->can('update', 'plan');
    Route::post('/plans/{plan}/review', [PlanController::class, 'review'])
        ->can('update', 'plan')->middleware('throttle:ia');

    // "Fulano está editando agora": o editor avisa que está aberto e sai ao fechar.
    Route::post('/plans/{plan}/editing', [PresenceController::class, 'heartbeat'])->can('update', 'plan');
    Route::delete('/plans/{plan}/editing', [PresenceController::class, 'leave'])->can('update', 'plan');
    Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->can('delete', 'plan');
    Route::post('/plans/{plan}/activate', [PlanController::class, 'activate'])->can('update', 'plan');

    // Sessões de treino (o treino de um dia do plano, numa data).
    Route::post('/plan-days/{day}/sessions', [SessionController::class, 'start'])->can('view', 'day');
    Route::get('/sessions/{session}', [SessionController::class, 'show'])->can('view', 'session');
    Route::patch('/sessions/{session}/exercises/{exercise}', [SessionController::class, 'updateExercise'])
        ->scopeBindings()->can('update', 'session');

    // Sugestão de carga (regra + IA, uma vez por sessão).
    Route::post('/sessions/{session}/suggestions', [SessionController::class, 'suggest'])
        ->can('update', 'session')->middleware('throttle:ia');

    // Séries de um exercício da sessão. {number} = número da série (1, 2, 3...).
    // scopeBindings: o exercício precisa ser DESTA sessão; can: a sessão precisa ser SUA.
    Route::put('/sessions/{session}/exercises/{exercise}/sets/{number}', [SetController::class, 'update'])
        ->scopeBindings()->whereNumber('number')->can('update', 'session');
    Route::delete('/sessions/{session}/exercises/{exercise}/sets/{number}', [SetController::class, 'destroy'])
        ->scopeBindings()->whereNumber('number')->can('update', 'session');

    // Evolução dos exercícios do plano em uso.
    Route::get('/progress', [ProgressController::class, 'index']);
});
