<?php

use Illuminate\Support\Facades\Route;

// Every non-API route serves the SPA shell; Vue Router handles routing.
// /docs/api is the OpenAPI viewer (Scramble, local environment only).
Route::view('/{any?}', 'app')
    ->where('any', '^(?!api|sanctum|up|docs/api).*$')
    ->name('spa');
