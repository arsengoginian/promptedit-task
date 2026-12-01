<?php

namespace App\Http\Controllers;

use App\Billing\CostCalculator;
use App\Billing\CreditLedger;
use App\Billing\Money;
use App\Billing\PricingRepository;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Http\Requests\StoreGenerationRequest;
use App\Http\Resources\GenerationResource;
use App\Jobs\DownloadGeneratedImage;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\PixelforgeException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class GenerationController extends Controller
{
    public function __construct(
        private readonly PricingRepository $pricing,
        private readonly CostCalculator $calculator,
    ) {}

    /** The "Generate" page. */
    public function create(): Response
    {
        return Inertia::render('Generations/Create', [
            'sizes' => array_column(ImageSize::cases(), 'value'),
            'qualities' => array_column(ImageQuality::cases(), 'value'),
            'limits' => [
                'prompt' => StoreGenerationRequest::MAX_PROMPT_CHARACTERS,
                'reference_images' => StoreGenerationRequest::MAX_REFERENCE_IMAGES,
            ],
            'markupPercent' => CostCalculator::MARKUP_BASIS_POINTS / 100,
        ]);
    }

    /** Live estimate shown while the user types. The server recomputes it again on submit. */
    public function estimate(StoreGenerationRequest $request): JsonResponse
    {
        try {
            $estimate = $this->calculator->estimate(
                $this->pricing->current(),
                $request->validated('prompt'),
                $request->size(),
                $request->quality(),
                count($request->validated('reference_images') ?? []),
            );
        } catch (PixelforgeException) {
            return response()->json(['message' => 'Pricing is temporarily unavailable.'], 503);
        }

        $balance = $request->user()->balanceNanousd();

        return response()->json([
            ...$estimate->toArray(),
            'balance_usd' => Money::toUsd($balance),
            'can_afford' => $balance >= $estimate->chargeMaxNanousd,
        ]);
    }

    public function store(StoreGenerationRequest $request, CreditLedger $ledger): RedirectResponse
    {
        try {
            $estimate = $this->calculator->estimate(
                $this->pricing->current(),
                $request->validated('prompt'),
                $request->size(),
                $request->quality(),
                count($request->validated('reference_images') ?? []),
            );
        } catch (PixelforgeException) {
            return back()->with('error', 'Pricing is temporarily unavailable, so we could not price this image. Please try again shortly.');
        }

        // Reserve the MAXIMUM possible charge. Lock the user row so two quick submits
        // can't both spend the same balance.
        $generation = DB::transaction(function () use ($request, $estimate, $ledger) {
            $user = User::query()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();

            if ($user->balanceNanousd() < $estimate->chargeMaxNanousd) {
                throw ValidationException::withMessages([
                    'credits' => 'Not enough credits: this image can cost up to $'.Money::toUsd($estimate->chargeMaxNanousd)
                        .' and your balance is $'.Money::toUsd($user->balanceNanousd()).'.',
                ]);
            }

            $generation = $user->generations()->create([
                'prompt' => $request->validated('prompt'),
                'size' => $request->size(),
                'quality' => $request->quality(),
                'reference_images' => $request->validated('reference_images') ?? [],
                'status' => GenerationStatus::Queued,
                'estimated_cost_nanousd' => $estimate->chargeMaxNanousd,
            ]);

            $ledger->hold($generation);

            return $generation;
        });

        SubmitGeneration::dispatch($generation->id);

        return redirect()->route('generations.index')
            ->with('success', 'Generation #'.$generation->id.' is queued. You will only be charged its actual cost.');
    }

    /** History, newest first. The page polls this while anything is still running. */
    public function index(Request $request): Response
    {
        $generations = $request->user()->generations()->latest('id')->paginate(12);

        return Inertia::render('Generations/Index', [
            'generations' => GenerationResource::collection($generations),
        ]);
    }

    /** Serves our stored copy; falls back to Pixelforge's signed URL until it is downloaded. */
    public function image(Request $request, Generation $generation): HttpResponse
    {
        Gate::allowIf(fn (User $user) => $user->id === $generation->user_id || $user->is_admin);

        $disk = Storage::disk(DownloadGeneratedImage::disk());

        if ($generation->image_path !== null && $disk->exists($generation->image_path)) {
            return $disk->response($generation->image_path, "generation-{$generation->id}.png", [
                'Cache-Control' => 'private, max-age=86400',
            ]);
        }

        abort_if($generation->image_url === null || $generation->image_url_expires_at?->isPast(), 404);

        return redirect()->away($generation->image_url);
    }
}
