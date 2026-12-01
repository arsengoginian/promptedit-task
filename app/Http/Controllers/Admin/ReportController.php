<?php

namespace App\Http\Controllers\Admin;

use App\Billing\Money;
use App\Enums\GenerationStatus;
use App\Http\Controllers\Controller;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Credit spend (what users paid), provider cost (what Pixelforge billed), profit,
 * per UTC day and per user. Days are by completion time, which is how Pixelforge bills,
 * so our provider cost per day should equal GET /v1/usage for this environment's key.
 */
class ReportController extends Controller
{
    private const MAX_DAYS = 92; // Pixelforge's /usage limit

    public function __invoke(Request $request, PixelforgeClient $client): Response
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $end = CarbonImmutable::parse($validated['end_date'] ?? now('UTC')->toDateString(), 'UTC');
        $start = CarbonImmutable::parse($validated['start_date'] ?? $end->subDays(6)->toDateString(), 'UTC');

        if ($start->diffInDays($end) >= self::MAX_DAYS) {
            $start = $end->subDays(self::MAX_DAYS - 1);
        }

        // Settled generations completed in the range. Grouped in PHP to stay database-agnostic.
        $settled = Generation::query()
            ->whereNotNull('charged_nanousd')
            ->whereBetween('completed_at', [$start->startOfDay(), $end->endOfDay()])
            ->get(['id', 'user_id', 'status', 'completed_at', 'provider_cost_nanousd', 'charged_nanousd']);

        [$pixelforgeDays, $pixelforgeTotal, $pixelforgeError] = $this->pixelforgeUsage($client, $start, $end);

        $days = collect(CarbonPeriod::create($start, $end))->map(function ($day) use ($settled, $pixelforgeDays) {
            $date = $day->toDateString();
            $rows = $settled->filter(fn (Generation $g) => $g->completed_at->copy()->utc()->toDateString() === $date);
            $totals = $this->totals($rows);
            $pixelforge = $pixelforgeDays[$date] ?? null;

            return [
                'date' => $date,
                ...$totals,
                'pixelforge_cost_usd' => $pixelforge === null ? null : Money::toUsd($pixelforge),
                'matches_pixelforge' => $pixelforge === null ? null : $pixelforge === $totals['provider_nanousd'],
            ];
        })->reverse()->values();

        $users = User::query()->whereIn('id', $settled->pluck('user_id')->unique())->get(['id', 'name', 'email'])->keyBy('id');

        $perUser = $settled->groupBy('user_id')->map(fn (Collection $rows, $userId) => [
            'user' => ['id' => $userId, 'name' => $users->get($userId)?->name, 'email' => $users->get($userId)?->email],
            ...$this->totals($rows),
        ])->sortByDesc('charged_nanousd')->values();

        $total = $this->totals($settled);

        return Inertia::render('Admin/Report', [
            'filters' => ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString()],
            'days' => $days->map(fn ($d) => $this->present($d)),
            'users' => $perUser->map(fn ($u) => $this->present($u)),
            'total' => $this->present([
                ...$total,
                'pixelforge_cost_usd' => $pixelforgeTotal === null ? null : Money::toUsd($pixelforgeTotal),
                'matches_pixelforge' => $pixelforgeTotal === null ? null : $pixelforgeTotal === $total['provider_nanousd'],
            ]),
            'pixelforgeError' => $pixelforgeError,
        ]);
    }

    /** @return array{succeeded: int, failed: int, charged_nanousd: int, provider_nanousd: int} */
    private function totals(Collection $rows): array
    {
        return [
            'succeeded' => $rows->where('status', GenerationStatus::Succeeded)->count(),
            'failed' => $rows->where('status', GenerationStatus::Failed)->count(),
            'charged_nanousd' => (int) $rows->sum('charged_nanousd'),
            'provider_nanousd' => (int) $rows->sum('provider_cost_nanousd'),
        ];
    }

    /** Integers -> exact USD strings for the browser. */
    private function present(array $row): array
    {
        $charged = $row['charged_nanousd'];
        $provider = $row['provider_nanousd'];
        unset($row['charged_nanousd'], $row['provider_nanousd']);

        return [
            ...$row,
            'charged_usd' => Money::toUsd($charged),
            'provider_usd' => Money::toUsd($provider),
            'profit_usd' => Money::toUsd($charged - $provider),
        ];
    }

    /** @return array{0: array<string, int>, 1: ?int, 2: ?string} [cost per date, total, error] */
    private function pixelforgeUsage(PixelforgeClient $client, CarbonImmutable $start, CarbonImmutable $end): array
    {
        try {
            $usage = Cache::remember(
                "pixelforge.usage.{$start->toDateString()}.{$end->toDateString()}",
                60,
                fn () => $client->usage($start->toDateString(), $end->toDateString()),
            );
        } catch (PixelforgeException $e) {
            return [[], null, 'Could not load Pixelforge usage: '.$e->getMessage()];
        }

        $days = collect($usage['data'] ?? [])
            ->mapWithKeys(fn (array $day) => [$day['date'] => Money::fromUsd((string) $day['cost_usd'])])
            ->all();

        $total = isset($usage['total']['cost_usd']) ? Money::fromUsd((string) $usage['total']['cost_usd']) : array_sum($days);

        return [$days, $total, null];
    }
}
