<?php

namespace App\Billing;

use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;

/**
 * The only place that writes credit_transactions.
 *
 * Flow for one generation:
 *   hold        -max estimated charge   (when the user submits)
 *   settlement  +(hold - actual charge) (once, when it succeeds or fails; failed => full refund)
 * Net effect: the user pays exactly the actual charge.
 */
class CreditLedger
{
    public function purchase(User $user, int $amountNanousd): CreditTransaction
    {
        return $user->creditTransactions()->create([
            'type' => CreditTransaction::TYPE_PURCHASE,
            'amount_nanousd' => $amountNanousd,
            'description' => 'Bought $'.Money::toUsd($amountNanousd).' of credits',
        ]);
    }

    /** Call inside the transaction that creates the generation (with the user row locked). */
    public function hold(Generation $generation): CreditTransaction
    {
        return CreditTransaction::create([
            'user_id' => $generation->user_id,
            'generation_id' => $generation->id,
            'type' => CreditTransaction::TYPE_HOLD,
            'amount_nanousd' => -$generation->estimated_cost_nanousd,
            'description' => 'Reserved for generation #'.$generation->id,
        ]);
    }

    /**
     * Call inside the settlement transaction. Releases the unused part of the hold.
     * The unique (generation_id, type) index makes a second settlement impossible.
     */
    public function settle(Generation $generation): void
    {
        $hold = CreditTransaction::query()
            ->where('generation_id', $generation->id)
            ->where('type', CreditTransaction::TYPE_HOLD)
            ->first();

        if ($hold === null) {
            return; // nothing was reserved (e.g. created outside the normal flow)
        }

        CreditTransaction::create([
            'user_id' => $generation->user_id,
            'generation_id' => $generation->id,
            'type' => CreditTransaction::TYPE_SETTLEMENT,
            // Normally >= 0. Only negative if real text tokens exceeded the published +15% band.
            'amount_nanousd' => -$hold->amount_nanousd - $generation->charged_nanousd,
            'description' => $generation->charged_nanousd === 0
                ? 'Refund: generation #'.$generation->id.' was not charged'
                : 'Final cost of generation #'.$generation->id.': $'.Money::toUsd($generation->charged_nanousd),
        ]);
    }
}
