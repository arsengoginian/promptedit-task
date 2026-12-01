<?php

namespace Tests\Feature;

use App\Billing\CreditLedger;
use App\Jobs\SubmitGeneration;
use App\Models\CreditTransaction;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PixelforgeFixtures;
use Tests\TestCase;

class GenerationFlowTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['pixelforge.test/v1/pricing' => Http::response($this->pricingPayload())]);
    }

    private function userWithCredits(int $usd = 5): User
    {
        $user = User::factory()->create();
        app(CreditLedger::class)->purchase($user, $usd * 1_000_000_000);

        return $user;
    }

    private function docsExample(): array
    {
        return [
            'prompt' => str_repeat('a', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png', ''],
        ];
    }

    public function test_estimate_returns_the_price_range_with_markup(): void
    {
        $this->actingAs($this->userWithCredits())
            ->postJson(route('generations.estimate'), $this->docsExample())
            ->assertOk()
            ->assertJsonPath('charge_max_usd', '0.467343750') // 0.373875000 * 1.25
            ->assertJsonPath('charge_min_usd', '0.357781250') // 0.286225000 * 1.25
            ->assertJsonPath('can_afford', true);
    }

    public function test_submitting_reserves_the_maximum_and_queues_the_job(): void
    {
        Queue::fake();
        $user = $this->userWithCredits();

        $this->actingAs($user)->post(route('generations.store'), $this->docsExample())
            ->assertRedirect(route('generations.index'));

        $generation = Generation::sole();
        $this->assertSame(467_343_750, $generation->estimated_cost_nanousd);
        $this->assertSame(['https://example.com/a.png', 'https://example.com/b.png'], $generation->reference_images);
        $this->assertSame(-467_343_750, CreditTransaction::where('type', 'hold')->sole()->amount_nanousd);
        Queue::assertPushed(SubmitGeneration::class, fn ($job) => $job->generationId === $generation->id);
    }

    public function test_submitting_without_enough_credits_is_blocked(): void
    {
        Queue::fake();
        $user = User::factory()->create(); // $0

        $this->actingAs($user)->post(route('generations.store'), $this->docsExample())
            ->assertSessionHasErrors('credits');

        $this->assertSame(0, Generation::count());
        Queue::assertNothingPushed();
    }

    public function test_validation_mirrors_pixelforge_limits(): void
    {
        $this->actingAs($this->userWithCredits())
            ->post(route('generations.store'), [
                'prompt' => str_repeat('a', 4001),
                'size' => '512x512',
                'quality' => 'ultra',
                'reference_images' => ['ftp://x', 'https://a', 'https://b', 'https://c', 'https://d'],
            ])
            ->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_images']);
    }

    public function test_buying_credits_adds_to_the_balance(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('credits.store'), ['amount' => 5])->assertRedirect();
        $this->actingAs($user)->post(route('credits.store'), ['amount' => 1000])->assertSessionHasErrors('amount');

        $this->assertSame(5_000_000_000, $user->balanceNanousd());
    }

    public function test_history_shows_status_and_costs(): void
    {
        $generation = $this->submittedGeneration();
        $generation->update(['charged_nanousd' => 381_887_500, 'provider_cost_nanousd' => 305_510_000, 'status' => 'succeeded']);

        $this->actingAs($generation->user)->get(route('generations.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Generations/Index')
                ->where('generations.data.0.status', 'succeeded')
                ->where('generations.data.0.estimated_max_usd', '0.467343750')
                ->where('generations.data.0.charged_usd', '0.381887500')
                ->missing('generations.data.0.provider_cost_nanousd'));
    }

    public function test_users_cannot_see_other_users_images(): void
    {
        Storage::fake('local');
        $generation = $this->submittedGeneration();
        $generation->update(['image_path' => 'generations/1.png']);
        Storage::disk('local')->put('generations/1.png', 'PNG');

        $this->actingAs(User::factory()->create())->get(route('generations.image', $generation))->assertForbidden();
        $this->actingAs($generation->user)->get(route('generations.image', $generation))->assertOk();
    }

    public function test_dashboard_redirects_to_the_generate_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')->assertRedirect('/generate');
        $this->actingAs(User::factory()->create())->get('/generate')->assertOk();
    }
}
