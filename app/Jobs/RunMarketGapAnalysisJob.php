<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ServiceProvider;
use App\Services\MarketGapAnalyzer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RunMarketGapAnalysisJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 120;

    public function __construct(
        public int $categoryId,
        public string $prefectureCode
    ) {}

    /**
     * Execute market gap analysis and update matching providers with fresh market insights.
     */
    public function handle(MarketGapAnalyzer $analyzer): void
    {
        Log::info("RunMarketGapAnalysisJob: analyzing category #{$this->categoryId} in prefecture {$this->prefectureCode}");

        $insight = $analyzer->generateInsightsForCategory($this->categoryId, $this->prefectureCode);

        // Update local providers with cached insight recommendations
        ServiceProvider::where('category_id', $this->categoryId)
            ->where('prefecture_code', $this->prefectureCode)
            ->update([
                'market_insights' => [
                    'demand_trend' => $insight->demand_trend,
                    'skill_gap' => $insight->skill_gap,
                    'recommendation_en' => $insight->recommendation_text_en,
                    'recommendation_ja' => $insight->recommendation_text_ja,
                    'generated_at' => $insight->generated_at->toIso8601String(),
                ],
            ]);

        Log::info("RunMarketGapAnalysisJob completed for Category #{$this->categoryId} / Pref {$this->prefectureCode}");
    }
}
