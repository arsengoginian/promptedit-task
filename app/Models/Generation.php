<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Generation extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'idempotency_key',
        'pixelforge_id',
        'prompt',
        'size',
        'quality',
        'reference_images',
        'status',
        'error_code',
        'error_message',
        'image_path',
        'image_url',
        'image_url_expires_at',
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
        'rates',
        'estimated_cost_nanousd',
        'provider_cost_nanousd',
        'charged_nanousd',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'size' => ImageSize::class,
            'quality' => ImageQuality::class,
            'reference_images' => 'array',
            'rates' => 'array',
            'image_url_expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'input_text_tokens' => 'integer',
            'input_image_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'estimated_cost_nanousd' => 'integer',
            'provider_cost_nanousd' => 'integer',
            'charged_nanousd' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Generation $generation) {
            $generation->idempotency_key ??= (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    /** Accepted by Pixelforge and not finished yet: these count toward its concurrency limit. */
    public function scopeInFlight(Builder $query): void
    {
        $query->whereNotNull('pixelforge_id')
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing]);
    }

    public function isFinal(): bool
    {
        return $this->status->isFinal();
    }

    /** Settled means the actual cost has been recorded (also true for failed generations, at 0). */
    public function isSettled(): bool
    {
        return $this->charged_nanousd !== null;
    }
}
