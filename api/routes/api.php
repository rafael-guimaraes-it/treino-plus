<?php

use App\Http\Controllers\PlanController;
use Illuminate\Support\Facades\Route;

Route::post('/plan/generate', [PlanController::class, 'generate']);
