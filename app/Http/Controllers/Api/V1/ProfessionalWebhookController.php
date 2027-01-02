<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Webhook\ProfessionalWebhookRequest;
use App\Jobs\ProcessScrapedProvidersJob;
use App\Models\ScrapeJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ProfessionalWebhookController extends Controller
{
    /**
     * Chunk size for Redis queue dispatching to prevent worker memory bloat.
     */
    private const CHUNK_SIZE = 50;

    /**
     * Store incoming provider items from external scrapers.
     *
     * @param ProfessionalWebhookRequest $request
     * @return JsonResponse
     */
    public function store(ProfessionalWebhookRequest $request): JsonResponse
    {
        $sourceName = $request->getSourceName();
        $items = $request->getItems();
        $totalItems = count($items);

        if ($totalItems === 0) {
            return response()->json([
                'success' => false,
                'message' => 'No provider items found in payload.',
            ], Response::HTTP_BAD_REQUEST);
        }

        // 1. Create telemetry tracking ScrapeJob
        $scrapeJob = ScrapeJob::create([
            'source_name' => $sourceName,
            'status' => 'queued',
            'total_items' => $totalItems,
            'processed_items' => 0,
        ]);

        Log::info("Webhook accepted: {$totalItems} items from {$sourceName}. ScrapeJob ID: {$scrapeJob->id}");

        // 2. Dispatch chunks of 50 to Redis queue
        $chunks = array_chunk($items, self::CHUNK_SIZE);
        foreach ($chunks as $chunk) {
            ProcessScrapedProvidersJob::dispatch($chunk, $scrapeJob->id, $sourceName);
        }

        return response()->json([
            'success' => true,
            'message' => 'Webhook received and queued for asynchronous ingestion.',
            'job_id' => $scrapeJob->id,
            'meta' => [
                'source' => $sourceName,
                'total_items' => $totalItems,
                'chunk_size' => self::CHUNK_SIZE,
                'total_batches' => count($chunks),
            ],
        ], Response::HTTP_ACCEPTED);
    }

    /**
     * Support invokable route mapping.
     */
    public function __invoke(ProfessionalWebhookRequest $request): JsonResponse
    {
        return $this->store($request);
    }
}
