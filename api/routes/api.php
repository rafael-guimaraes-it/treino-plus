<?php

use App\Http\Controllers\PlanController;
use Illuminate\Support\Facades\Route;

// Gera com a IA (não grava).
Route::post('/plan/generate', [PlanController::class, 'generate']);

// CRUD dos planos salvos: GET /plans, POST /plans, GET /plans/{plan}, DELETE /plans/{plan}
Route::apiResource('plans', PlanController::class)->only(['index', 'store', 'show', 'destroy']);
