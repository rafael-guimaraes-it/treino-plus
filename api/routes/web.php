<?php

use Illuminate\Support\Facades\Route;

// Only the API is served by Laravel; the React app lives in web/.
Route::get('/', fn () => response()->json(['name' => config('app.name'), 'api' => url('/api')]));
