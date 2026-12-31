<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ProviderAuditLog;
use App\Models\ScrapeJob;
use App\Models\ServiceProvider;
use App\Services\LLMEnrichmentService;
use App\Services\NativeProviderScraper;
use App\Services\ProviderIntelligenceService;
use Illuminate\Console\Command;
use Throwable;

class ScrapeProvidersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scrape:providers
                            {url : Web page or directory URL in Japan to crawl}
                            {--category= : Service category slug or ID (e.g. plumbing, cleaning, reform)}
                            {--max-pages=5 : Maximum pagination depth}
                            {--source=native_crawler : Unique source identifier tag}
                            {--llm=true : Use LLM (OpenAI/Gemini) to extract and translate structured fields}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Scrape Japanese service providers using Guzzle + DomCrawler with rate limiting and optional LLM structuring';

    /**
     * Execute the console command.
     */
    public function handle(
        NativeProviderScraper $scraper,
        ProviderIntelligenceService $intelligenceService,
        LLMEnrichmentService $llmService
    ): int {
        $targetUrl = (string) $this->argument('url');
        $category = (string) $this->option('category');
        $maxPages = max(1, (int) $this->option('max-pages'));
        $sourceName = (string) ($this->option('source') ?: 'native_crawler');
        $useLlm = filter_var($this->option('llm'), FILTER_VALIDATE_BOOLEAN);

        $this->info("======================================================");
        $this->info(" MaisuApp - Native Japan Directory Scraper Pipeline   ");
        $this->info("======================================================");
        $this->line("Target URL:   <comment>{$targetUrl}</comment>");
        $this->line("Category:     <comment>" . ($category ?: 'Unspecified') . "</comment>");
        $this->line("Max Pages:    <comment>{$maxPages}</comment>");
        $this->line("LLM Mode:     <comment>" . ($useLlm ? 'ENABLED (OpenAI/Gemini)' : 'DISABLED') . "</comment>");

        $scrapeJob = ScrapeJob::create([
            'source_name' => $sourceName,
            'status' => 'processing',
            'total_items' => 0,
            'processed_items' => 0,
        ]);

        try {
            $this->comment("Fetching directory cards with retry and rate limiting...");
            $rawItems = $scraper->scrapeDirectory($targetUrl, $category, $maxPages);
            $totalFound = count($rawItems);

            $this->info("Extracted {$totalFound} raw provider card(s).");
            $scrapeJob->update(['total_items' => $totalFound]);

            if ($totalFound === 0) {
                $this->warn("No items found. Check CSS selectors or page layout.");
                $scrapeJob->update(['status' => 'success']);
                return self::SUCCESS;
            }

            $bar = $this->output->createProgressBar($totalFound);
            $bar->start();

            $savedCount = 0;
            $mergedCount = 0;
            $errorCount = 0;

            foreach ($rawItems as $itemBlock) {
                try {
                    $parsedData = $itemBlock;

                    // If LLM enabled, refine structured data from raw HTML/text
                    if ($useLlm && !empty($itemBlock['raw_html'])) {
                        $llmExtracted = $llmService->extractStructuredData($itemBlock['raw_html'], $category);
                        $parsedData = array_merge($itemBlock, array_filter($llmExtracted));
                    }

                    // Normalize payload and calculate identity hash
                    $normalized = $intelligenceService->validateAndNormalizePayload($parsedData, $sourceName);

                    // O(1) Lookup by Identity Hash
                    $existing = ServiceProvider::where('identity_hash', $normalized['identity_hash'])->first();

                    if (!$existing && !empty($normalized['source_name']) && !empty($normalized['source_ref_id'])) {
                        $existing = ServiceProvider::where('source_name', $normalized['source_name'])
                            ->where('source_ref_id', $normalized['source_ref_id'])
                            ->first();
                    }

                    if ($existing) {
                        $intelligenceService->deduplicateAndMerge($existing, $normalized);
                        $mergedCount++;
                    } else {
                        $provider = ServiceProvider::create($normalized);
                        $provider->updateQualityScore(true);

                        ProviderAuditLog::record(
                            $provider->id,
                            'created',
                            null,
                            $provider->toArray(),
                            'native_scraper'
                        );
                        $savedCount++;
                    }

                    $scrapeJob->incrementProcessed(1);
                } catch (Throwable $e) {
                    $errorCount++;
                    $this->newLine();
                    $this->warn("Failed processing item: " . $e->getMessage());
                }

                $bar->advance();
            }

            $bar->finish();
            $this->newLine(2);

            $scrapeJob->update(['status' => 'success']);

            $this->info("Scraping pipeline completed successfully!");
            $this->table(
                ['Metric', 'Count'],
                [
                    ['Total Scraped', $totalFound],
                    ['New Providers Created', $savedCount],
                    ['Existing Updated / Merged', $mergedCount],
                    ['Errors', $errorCount],
                ]
            );

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error("Critical scraper error: " . $e->getMessage());
            $scrapeJob->markFailed($e->getMessage());
            return self::FAILURE;
        }
    }
}
