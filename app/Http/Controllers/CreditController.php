<?php

namespace App\Http\Controllers;

use App\Billing\CreditLedger;
use App\Billing\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Fake "Buy credits": no payment, just a ledger entry. 1 credit = 1 USD. */
class CreditController extends Controller
{
    public const PACKAGES_USD = [1, 5, 20];

    public function store(Request $request, CreditLedger $ledger): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', Rule::in(self::PACKAGES_USD)],
        ]);

        $amount = (int) $validated['amount'] * Money::NANOS_PER_USD;
        $ledger->purchase($request->user(), $amount);

        return back()->with('success', 'Added $'.$validated['amount'].' of credits.');
    }
}
