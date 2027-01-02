<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\RunMarketGapAnalysisJob;
use App\Services\MarketGapAnalyzer;
use App\Services\ProviderIntelligenceService;
use Illuminate\Console\Command;

class GenerateMarketGapInsightsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'insights:generate
                            {--category=1 : Service Category ID}
                            {--prefecture=13 : Prefecture code or name (e.g. 13, tokyo, aichi)}
                            {--async : Dispatch analysis to Redis queue}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run MaisuApp Gap-Analyzer to generate market gap insights and skill recommendations';

    /**
     * Execute the console command.
     */
    public function handle(
        MarketGapAnalyzer $analyzer,
        ProviderIntelligenceService $intelligenceService
    ): int {
        $categoryId = (int) $this->option('category');
        $rawPref = (string) $this->option('prefecture');
        $isAsync = (bool) $this->option('async');

        $prefectureCode = $intelligenceService->standardizePrefecture($rawPref) ?? '13';

        $this->info("======================================================");
        $this->info(" MaisuApp - Market Gap-Analyzer Intelligence Pipeline ");
        $this->info("======================================================");
        $this->line("Category ID:     <comment>{$categoryId}</comment>");
        $this->line("Prefecture Code: <comment>{$prefectureCode}</comment>");
        $this->line("Execution Mode:  <comment>" . ($isAsync ? 'ASYNC (Queue)' : 'SYNCHRONOUS') . "</comment>");

        if ($isAsync) {
            RunMarketGapAnalysisJob::dispatch($categoryId, $prefectureCode);
            $this->info("Market Gap Analysis dispatched to queue worker successfully.");
            return self::SUCCESS;
        }

        $this->comment("Synthesizing market intelligence via LLM...");
        $insight = $analyzer->generateInsightsForCategory($categoryId, $prefectureCode);

        $this->info("Analysis Completed!");
        $this->table(
            ['Metric', 'Value'],
            [
                ['Category ID', $insight->category_id],
                ['Prefecture', $insight->prefecture_code],
                ['Demand Trend', strtoupper($insight->demand_trend)],
                ['Skill Gaps', implode(', ', (array) $insight->skill_gap)],
            ]
        );

        $this->newLine();
        $this->line("<info>Recommendation (EN):</info> " . $insight->recommendation_text_en);
        $this->line("<info>Recommendation (JA):</info> " . $insight->recommendation_text_ja);

        return self::SUCCESS;
    }
}
