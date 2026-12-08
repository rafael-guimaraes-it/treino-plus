<?php

use App\Http\Controllers\PlanController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

// Gera com a IA (não grava).
Route::post('/plan/generate', [PlanController::class, 'generate']);

// CRUD dos planos salvos: GET /plans, POST /plans, GET /plans/{plan}, DELETE /plans/{plan}
Route::apiResource('plans', PlanController::class)->only(['index', 'store', 'show', 'destroy']);
Route::post('/plans/{plan}/activate', [PlanController::class, 'activate']);

// Sessões de treino (o treino de um dia do plano, numa data).
Route::post('/plan-days/{day}/sessions', [SessionController::class, 'start']);
Route::get('/sessions/{session}', [SessionController::class, 'show']);
Route::patch('/sessions/{session}/exercises/{exercise}', [SessionController::class, 'updateExercise'])
    ->scopeBindings();

// Sugestão de carga para os exercícios da sessão (regra + IA, uma vez por sessão).
Route::post('/sessions/{session}/suggestions', [SessionController::class, 'suggest']);

// Séries de um exercício da sessão. {number} = número da série (1, 2, 3...).
Route::put('/sessions/{session}/exercises/{exercise}/sets/{number}', [SessionController::class, 'saveSet'])
    ->scopeBindings()->whereNumber('number');
Route::delete('/sessions/{session}/exercises/{exercise}/sets/{number}', [SessionController::class, 'deleteSet'])
    ->scopeBindings()->whereNumber('number');

// Evolução dos exercícios do plano em uso.
Route::get('/progress', [ProgressController::class, 'index']);
