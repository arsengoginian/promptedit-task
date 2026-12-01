<?php

namespace App\Http\Middleware;

use App\Billing\Money;
use App\Http\Controllers\CreditController;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user()?->only(['id', 'name', 'email', 'email_verified_at', 'is_admin']),
            ],
            // Lazy: only computed when a page actually renders it.
            'credits' => fn () => $request->user() ? [
                'balance_usd' => Money::toUsd($request->user()->balanceNanousd()),
                'packages_usd' => CreditController::PACKAGES_USD,
            ] : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
