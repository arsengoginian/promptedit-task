<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Fallback for webhooks that never arrive. Needs the scheduler running
// (`php artisan schedule:work` locally, the scheduler toggle on Laravel Cloud).
Schedule::command('generations:reconcile')->everyMinute()->withoutOverlapping();

Artisan::command('app:make-admin {email}', function (string $email) {
    $user = User::where('email', $email)->firstOrFail();
    $user->forceFill(['is_admin' => true])->save();
    $this->info("{$user->email} is now an admin.");
})->purpose('Give a user access to the admin report');
