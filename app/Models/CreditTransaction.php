<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditTransaction extends Model
{
    public const TYPE_PURCHASE = 'purchase';

    /** Reserved when a generation is submitted: minus the maximum estimated charge. */
    public const TYPE_HOLD = 'hold';

    /** Written once when the generation finishes: gives back hold - actual charge. */
    public const TYPE_SETTLEMENT = 'settlement';

    protected $fillable = [
        'user_id',
        'generation_id',
        'type',
        'amount_nanousd',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'amount_nanousd' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
