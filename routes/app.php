<?php

use App\Support\AppVersion;
use App\Support\PostmanCollection;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/stempeln');

Route::get('/stempeln', fn () => response()->view('stempeln', ['version' => AppVersion::current()])->withHeaders([
    'Cache-Control' => 'no-cache',   // darf auf dem Gerät liegen, wird online immer geprüft
]))->name('stamping');

Route::get('/openapi/time-v1.json', fn () => response()->file(base_path('openapi/time-v1.json'), ['Content-Type' => 'application/json']))->name('openapi');

Route::get('/api/postman.json', fn () => response()->json(PostmanCollection::build(), 200, ['Content-Disposition' => 'attachment; filename="eduksx-time.postman_collection.json"'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->name('postman');
