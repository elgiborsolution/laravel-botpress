<?php

use ElgiborSolution\Support\Http\PackageRoutes;
use ESolution\Botpress\Http\Controllers\BotpressBridgeController;
use Illuminate\Support\Facades\Route;

// config('botpress.routes'): enabled, prefix, middleware (laravel-support PackageRoutes::api()).
PackageRoutes::api('botpress', function () {
    Route::any('{any}', [BotpressBridgeController::class, 'handle'])
        ->where('any', '.*');
});
