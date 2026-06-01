<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ConversionController;

/*
|--------------------------------------------------------------------------
| Authenticated User
|--------------------------------------------------------------------------
*/

Route::middleware('auth:api')->get('/user', function (Request $request) {
    return $request->user();
});

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/

Route::prefix('auth')->group(function () {

    Route::post('/register', [AuthController::class, 'register']);

    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:api')->group(function () {

        Route::post('/logout', [AuthController::class, 'logout']);

        Route::post('/refresh', [AuthController::class, 'refresh']);

        Route::get('/me', [AuthController::class, 'me']);
    });
});

/*
|--------------------------------------------------------------------------
| Conversion Routes
|--------------------------------------------------------------------------
*/

Route::prefix('conversions')
    ->middleware('auth:api')
    ->name('conversions.')
    ->group(function () {

        Route::get('/', [ConversionController::class, 'index'])
            ->name('index');
        Route::post('/', [ConversionController::class, 'store'])
            ->name('store');
        Route::get('/download-zip', [ConversionController::class, 'downloadZip'])
            ->name('download-zip');
        Route::get('/{conversion}', [ConversionController::class, 'show'])
            ->name('show');
        Route::get('/{conversion}/download', [ConversionController::class, 'download'])
            ->name('download');
        Route::delete('/{conversion}', [ConversionController::class, 'destroy'])
            ->name('destroy');
});  

Route::get('/db-check', function () {
    $databases = array_map(function ($db) {
        return reset($db);
    }, \Illuminate\Support\Facades\DB::select('SHOW DATABASES'));

    return [
        'driver' => \Illuminate\Support\Facades\DB::connection()->getConfig('driver'),
        'database' => \Illuminate\Support\Facades\DB::connection()->getDatabaseName(),
        'databases' => $databases,
        'count' => \App\Models\Conversion::count(),
        'latest_ids' => \App\Models\Conversion::pluck('id')->toArray(),
    ];
});