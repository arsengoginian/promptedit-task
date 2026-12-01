<?php

use App\Http\Controllers\Webhooks\PixelforgeWebhookController;
use Illuminate\Support\Facades\Route;

// Loaded without the `web` group (see bootstrap/app.php): no session, cookies or CSRF.
// Authenticity comes from the HMAC signature checked in the controller.
Route::post('webhooks/pixelforge', PixelforgeWebhookController::class)
    ->middleware('throttle:300,1')
    ->name('webhooks.pixelforge');
