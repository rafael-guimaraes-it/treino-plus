<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\SessionController;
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

    // Gera com a IA (não grava). Limitado por usuário: a cota do Gemini é uma só.
    Route::post('/plan/generate', [PlanController::class, 'generate'])->middleware('throttle:ia');

    // Planos: a listagem e o cadastro já são do usuário logado (escopo no controller).
    Route::get('/plans', [PlanController::class, 'index']);
    Route::post('/plans', [PlanController::class, 'store']);
    Route::get('/plans/{plan}', [PlanController::class, 'show'])->can('view', 'plan');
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
    Route::put('/sessions/{session}/exercises/{exercise}/sets/{number}', [SessionController::class, 'saveSet'])
        ->scopeBindings()->whereNumber('number')->can('update', 'session');
    Route::delete('/sessions/{session}/exercises/{exercise}/sets/{number}', [SessionController::class, 'deleteSet'])
        ->scopeBindings()->whereNumber('number')->can('update', 'session');

    // Evolução dos exercícios do plano em uso.
    Route::get('/progress', [ProgressController::class, 'index']);
});
