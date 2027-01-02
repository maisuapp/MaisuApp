<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ServiceProvider;
use App\Services\LLMEnrichmentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateProviderEnrichmentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 60;

    public function __construct(public int $providerId) {}

    /**
     * Execute the enrichment job.
     */
    public function handle(LLMEnrichmentService $llmService): void
    {
        $provider = ServiceProvider::find($this->providerId);
        if (!$provider) {
            return;
        }

        try {
            // 1. Generate SEO / UI bilingual summaries
            $summaries = $llmService->generateProfileSummary($provider->toArray());
            $provider->ai_profile_summary_en = $summaries['en'] ?? null;
            $provider->ai_profile_summary_ja = $summaries['ja'] ?? null;

            // 2. Generate vector embeddings for semantic search
            $embeddingText = implode(' | ', array_filter([
                $provider->business_name,
                $provider->name,
                $provider->city,
                $provider->ai_profile_summary_ja,
                $provider->ai_profile_summary_en,
            ]));

            if (!empty($embeddingText)) {
                $vector = $llmService->generateEmbeddings($embeddingText);
                if (!empty($vector)) {
                    $provider->skills_vector = $vector;
                }
            }

            // 3. Recalculate quality score
            $provider->updateQualityScore(true);

            Log::info("Provider #{$provider->id} enriched with AI summaries and vector embeddings.");
        } catch (Throwable $e) {
            Log::warning("Failed AI enrichment for provider #{$this->providerId}: " . $e->getMessage());
        }
    }
}
