<?php

use App\Http\Controllers\ExtractController;
use App\Http\Controllers\ImportUploadController;
use App\Http\Controllers\PolicyDocumentController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\TypeController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/app');
});

Route::group(
    [
        'middleware' => ['web', 'auth'],
    ], function () {

        Route::get('/policy-documents/{document}/pages', [PolicyDocumentController::class, 'getPages'])
            ->name('policy-document.pages');

        Route::get('/policy-documents/{document}/extracts', [PolicyDocumentController::class, 'getExtracts']);

        Route::get('/policy-documents/{document}/recommendations', [PolicyDocumentController::class, 'getRecommendations'])
            ->name('policy-document.recommendations');

        Route::apiResource('extracts', ExtractController::class)->only([
            'store', 'update', 'destroy',
        ]);

        Route::apiResource('recommendations', RecommendationController::class)->only([
            'index', 'show',
        ]);

        Route::prefix('import-uploads')->name('import-uploads.')->group(function () {
            Route::post('/', [ImportUploadController::class, 'begin'])->name('begin');
            Route::put('{upload}/chunks/{index}', [ImportUploadController::class, 'chunk'])->whereNumber('index')->name('chunk');
            Route::post('{upload}/finish', [ImportUploadController::class, 'finish'])->name('finish');
            Route::delete('{upload}', [ImportUploadController::class, 'abort'])->name('abort');
        });

        Route::apiResource('types', TypeController::class)->only([
            'index',
        ]);

    });
