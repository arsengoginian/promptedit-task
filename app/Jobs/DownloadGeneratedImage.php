<?php

namespace App\Jobs;

use App\Models\Generation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Pixelforge image URLs expire after 24h, so keep our own copy. */
class DownloadGeneratedImage implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 30, 120, 600];

    public function __construct(public readonly int $generationId) {}

    public static function disk(): string
    {
        return (string) config('services.pixelforge.image_disk', 'local');
    }

    public function handle(): void
    {
        $generation = Generation::find($this->generationId);

        if ($generation === null || $generation->image_path !== null || $generation->image_url === null) {
            return;
        }

        if ($generation->image_url_expires_at?->isPast()) {
            return; // too late; the history page shows "image expired"
        }

        // Signed URL: no API key needed (and we must not send it to another host).
        $response = Http::timeout(30)->get($generation->image_url)->throw();

        $path = "generations/{$generation->id}.png";
        Storage::disk(self::disk())->put($path, $response->body());

        $generation->forceFill(['image_path' => $path])->save();
    }
}
