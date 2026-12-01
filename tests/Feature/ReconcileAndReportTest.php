<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PixelforgeFixtures;
use Tests\TestCase;

class ReconcileAndReportTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    public function test_stuck_generations_are_polled_and_settled(): void
    {
        Storage::fake('local');
        $generation = $this->submittedGeneration();
        Generation::whereKey($generation->id)->update(['updated_at' => now()->subMinutes(5)]);

        Http::fake([
            'pixelforge.test/v1/generations/gen_01TEST' => Http::response($this->succeededRemote($generation)),
            'img.pixelforge.test/*' => Http::response('PNG'),
        ]);

        $this->artisan('generations:reconcile')->assertSuccessful();

        $this->assertSame(GenerationStatus::Succeeded, $generation->fresh()->status);
        $this->assertSame(381_887_500, $generation->fresh()->charged_nanousd);
    }

    public function test_recently_updated_generations_are_left_to_webhooks(): void
    {
        $this->submittedGeneration();
        Http::fake();

        $this->artisan('generations:reconcile')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_admin_report_totals_and_compares_with_pixelforge_usage(): void
    {
        $this->travelTo('2026-11-30 12:00:00');
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        Generation::factory()->succeeded()->create([
            'completed_at' => '2026-11-30 10:00:20',
            'provider_cost_nanousd' => 305_510_000,
            'charged_nanousd' => 381_887_500,
        ]);
        Generation::factory()->failed()->create(['completed_at' => '2026-11-30 11:00:00']);

        Http::fake(['pixelforge.test/v1/usage*' => Http::response([
            'object' => 'usage',
            'data' => [['date' => '2026-11-30', 'generations' => 1, 'cost_usd' => '0.305510000']],
            'total' => ['generations' => 1, 'cost_usd' => '0.305510000'],
        ])]);

        $this->actingAs($admin)->get(route('admin.report'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Report')
                ->where('days.0.date', '2026-11-30')
                ->where('days.0.succeeded', 1)
                ->where('days.0.failed', 1)
                ->where('days.0.charged_usd', '0.381887500')
                ->where('days.0.provider_usd', '0.305510000')
                ->where('days.0.profit_usd', '0.076377500')
                ->where('days.0.matches_pixelforge', true)
                ->where('total.matches_pixelforge', true)
                ->has('users', 2));
    }

    public function test_report_is_admin_only(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.report'))->assertForbidden();
    }
}
