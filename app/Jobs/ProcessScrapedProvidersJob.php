<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Jobs\GenerateProviderEnrichmentJob;
use App\Models\ProviderAuditLog;
use App\Models\ScrapeJob;
use App\Models\ServiceProvider;
use App\Services\ProviderIntelligenceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessScrapedProvidersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    /**
     * @param array<int, array<string, mixed>> $items
     * @param int|null $scrapeJobId
     * @param string $sourceName
     * @param bool $dispatchAiEnrichment
     */
    public function __construct(
        public array $items,
        public ?int $scrapeJobId = null,
        public string $sourceName = 'webhook',
        public bool $dispatchAiEnrichment = true
    ) {}

    /**
     * Execute the batch job.
     */
    public function handle(ProviderIntelligenceService $intelligenceService): void
    {
        $total = count($this->items);
        Log::info("ProcessScrapedProvidersJob started: {$total} items for source '{$this->sourceName}' (ScrapeJob #{$this->scrapeJobId})");

        $scrapeJob = $this->scrapeJobId ? ScrapeJob::find($this->scrapeJobId) : null;
        if ($scrapeJob && $scrapeJob->status === 'queued') {
            $scrapeJob->update(['status' => 'processing']);
        }

        $processedCount = 0;
        $createdCount = 0;
        $mergedCount = 0;
        $errorLog = [];

        foreach ($this->items as $index => $rawItem) {
            if (!is_array($rawItem) || empty($rawItem)) {
                continue;
            }

            try {
                // 1. Clean, normalize and compute identity hash
                $normalized = $intelligenceService->validateAndNormalizePayload($rawItem, $this->sourceName);

                // 2. O(1) Lookup by Identity Hash
                $existing = ServiceProvider::where('identity_hash', $normalized['identity_hash'])->first();

                // Fallback lookup by source compound unique index
                if (!$existing && !empty($normalized['source_name']) && !empty($normalized['source_ref_id'])) {
                    $existing = ServiceProvider::where('source_name', $normalized['source_name'])
                        ->where('source_ref_id', $normalized['source_ref_id'])
                        ->first();
                }

                if ($existing) {
                    // 3. Deduplicate and merge without overwriting claimed profiles
                    $provider = $intelligenceService->deduplicateAndMerge($existing, $normalized);
                    $mergedCount++;
                } else {
                    // 4. Create new provider profile
                    $provider = ServiceProvider::create($normalized);
                    $provider->updateQualityScore(true);

                    // Record creation audit trail
                    ProviderAuditLog::record(
                        $provider->id,
                        'created',
                        null,
                        $provider->toArray(),
                        'webhook'
                    );

                    $createdCount++;
                }

                $processedCount++;

                // 5. Dispatch async AI enrichment job if eligible
                if ($this->dispatchAiEnrichment && empty($provider->ai_profile_summary_ja)) {
                    GenerateProviderEnrichmentJob::dispatch($provider->id);
                }
            } catch (Throwable $e) {
                $errorMsg = "Item #{$index} failed: " . $e->getMessage();
                Log::warning($errorMsg, ['source' => $this->sourceName]);
                $errorLog[] = $errorMsg;
            }
        }

        // 6. Update telemetry job stats
        if ($scrapeJob) {
            $scrapeJob->incrementProcessed($processedCount);
            if (!empty($errorLog)) {
                $existingLog = (string) $scrapeJob->error_log;
                $scrapeJob->update([
                    'error_log' => mb_substr($existingLog . "\n" . implode("\n", $errorLog), 0, 5000)
                ]);
            }
        }

        Log::info("ProcessScrapedProvidersJob finished", [
            'source' => $this->sourceName,
            'total' => $total,
            'processed' => $processedCount,
            'created' => $createdCount,
            'merged' => $mergedCount,
            'errors' => count($errorLog),
        ]);
    }

    /**
     * Handle job failure.
     */
    public function failed(Throwable $exception): void
    {
        Log::error("ProcessScrapedProvidersJob permanently failed: " . $exception->getMessage());
        if ($this->scrapeJobId) {
            $scrapeJob = ScrapeJob::find($this->scrapeJobId);
            $scrapeJob?->markFailed($exception->getMessage());
        }
    }
}
