<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('/api/docs', function () {
    abort_if(app()->isProduction(), 404);

    $markdown = file_get_contents(base_path('docs/API.md'));

    abort_if($markdown === false, 404, 'Documentação da API indisponível.');

    return response()->view('api-docs', [
        'documentation' => Str::markdown($markdown, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]),
    ]);
})->name('api.docs');
