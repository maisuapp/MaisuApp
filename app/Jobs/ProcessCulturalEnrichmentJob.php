<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ServiceProvider;
use App\Services\CulturalIntelligenceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessCulturalEnrichmentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 60;

    public function __construct(public int $providerId) {}

    /**
     * Execute the cultural intelligence extraction and embedding job.
     */
    public function handle(CulturalIntelligenceService $culturalService): void
    {
        $provider = ServiceProvider::find($this->providerId);
        if (!$provider) {
            return;
        }

        try {
            $description = (string) ($provider->ai_profile_summary_ja
                ?? $provider->ai_profile_summary_en
                ?? $provider->business_name);

            // 1. Extract Cultural Fit Tags
            $tags = $culturalService->extractCulturalTags($description);
            $provider->cultural_tags = $tags;

            // 2. Generate Cultural Dense Embedding Vector
            $embeddings = $culturalService->generateCulturalEmbeddings($provider->toArray());
            if (!empty($embeddings)) {
                $provider->cultural_embedding = $embeddings;
            }

            $provider->saveQuietly();

            Log::info("Cultural enrichment successfully applied to Provider #{$provider->id}", [
                'tags' => $tags,
                'embedding_dim' => count($embeddings),
            ]);
        } catch (Throwable $e) {
            Log::warning("ProcessCulturalEnrichmentJob failed for provider #{$this->providerId}: " . $e->getMessage());
        }
    }
}
