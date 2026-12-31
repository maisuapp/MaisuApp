<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ProviderAuditLog;
use App\Models\ServiceProvider;
use App\Services\ProviderIntelligenceService;
use Generator;
use Illuminate\Console\Command;
use InvalidArgumentException;
use SplFileObject;
use Throwable;

class ImportProfessionalsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:professionals
                            {file_path : Absolute or relative path to CSV or JSON file}
                            {--source=manual : Source platform identifier (e.g. apify, manual, custom_export)}
                            {--category= : Optional default category_id to assign if missing in data}
                            {--chunk=100 : Batch size for memory management}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import service providers from large CSV or JSON files using streaming and normalization';

    /**
     * Execute the console command.
     */
    public function handle(ProviderIntelligenceService $intelligenceService): int
    {
        $filePath = (string) $this->argument('file_path');
        $source = (string) ($this->option('source') ?: 'manual');
        $defaultCategoryId = $this->option('category') ? (int) $this->option('category') : null;

        if (!file_exists($filePath)) {
            $candidatePath = base_path($filePath);
            if (file_exists($candidatePath)) {
                $filePath = $candidatePath;
            } else {
                $this->error("File not found at: {$filePath}");
                return self::FAILURE;
            }
        }

        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $this->info("======================================================");
        $this->info(" MaisuApp - Batch Provider Importer (Memory-Safe)    ");
        $this->info("======================================================");
        $this->line("Target file: <comment>{$filePath}</comment>");
        $this->line("Format:      <comment>{$extension}</comment>");
        $this->line("Source tag:  <comment>{$source}</comment>");

        try {
            $itemsGenerator = match ($extension) {
                'csv', 'txt' => $this->streamCsv($filePath),
                'json' => $this->streamJson($filePath),
                default => throw new InvalidArgumentException("Unsupported file extension '.{$extension}'. Supported: .csv, .json")
            };

            $estimatedTotal = $this->countTotalLinesOrItems($filePath, $extension);
            $bar = $this->output->createProgressBar($estimatedTotal);
            $bar->setFormat(" %current%/%max% [%bar%] %percent:3s%% - Elapsed: %elapsed:6s% - Memory: %memory:6s%");
            $bar->start();

            $createdCount = 0;
            $mergedCount = 0;
            $errorCount = 0;

            foreach ($itemsGenerator as $rawItem) {
                if (!is_array($rawItem) || empty($rawItem)) {
                    $bar->advance();
                    continue;
                }

                if ($defaultCategoryId && empty($rawItem['category_id'])) {
                    $rawItem['category_id'] = $defaultCategoryId;
                }

                try {
                    $normalized = $intelligenceService->validateAndNormalizePayload($rawItem, $source);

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
                            'cli_import'
                        );
                        $createdCount++;
                    }
                } catch (Throwable $e) {
                    $errorCount++;
                    $this->newLine();
                    $this->warn("Skipped record due to error: " . $e->getMessage());
                }

                $bar->advance();
            }

            $bar->finish();
            $this->newLine(2);

            $this->info("Import completed successfully!");
            $this->table(
                ['Metric', 'Count'],
                [
                    ['Total Processed', $createdCount + $mergedCount + $errorCount],
                    ['New Providers Created', $createdCount],
                    ['Existing Updated / Merged', $mergedCount],
                    ['Errors / Skipped', $errorCount],
                ]
            );

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->newLine();
            $this->error("Critical error during file import: " . $e->getMessage());
            return self::FAILURE;
        }
    }

    /**
     * Stream CSV line-by-line via SplFileObject.
     *
     * @return Generator<int, array<string, mixed>>
     */
    private function streamCsv(string $filePath): Generator
    {
        $file = new SplFileObject($filePath, 'r');
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);

        $headers = [];
        $lineIndex = 0;

        while (!$file->eof()) {
            $row = $file->fgetcsv();
            if (empty($row) || (count($row) === 1 && $row[0] === null)) {
                continue;
            }

            if ($lineIndex === 0) {
                $headers = array_map(function ($h) {
                    $clean = preg_replace('/[\x{FEFF}]/u', '', (string) $h);
                    return trim(strtolower($clean));
                }, $row);
                $lineIndex++;
                continue;
            }

            $record = [];
            foreach ($headers as $idx => $key) {
                $record[$key] = $row[$idx] ?? null;
            }

            yield $record;
            $lineIndex++;
        }
    }

    /**
     * Stream JSON array items with tokenized buffer.
     *
     * @return Generator<int, array<string, mixed>>
     */
    private function streamJson(string $filePath): Generator
    {
        $handle = fopen($filePath, 'rb');
        if (!$handle) {
            throw new InvalidArgumentException("Unable to open JSON file: {$filePath}");
        }

        $inArray = false;
        $braceDepth = 0;
        $inString = false;
        $escape = false;
        $currentObject = '';

        while (!feof($handle)) {
            $chunk = fread($handle, 8192);
            $length = strlen($chunk);

            for ($i = 0; $i < $length; $i++) {
                $char = $chunk[$i];

                if (!$inArray) {
                    if ($char === '[') {
                        $inArray = true;
                    }
                    continue;
                }

                if ($inString) {
                    $currentObject .= $char;
                    if ($escape) {
                        $escape = false;
                    } elseif ($char === '\\') {
                        $escape = true;
                    } elseif ($char === '"') {
                        $inString = false;
                    }
                    continue;
                }

                if ($char === '"') {
                    $inString = true;
                    $currentObject .= $char;
                    continue;
                }

                if ($char === '{') {
                    $braceDepth++;
                    $currentObject .= $char;
                    continue;
                }

                if ($char === '}') {
                    $braceDepth--;
                    $currentObject .= $char;

                    if ($braceDepth === 0) {
                        $decoded = json_decode($currentObject, true);
                        if (is_array($decoded)) {
                            yield $decoded;
                        }
                        $currentObject = '';
                    }
                    continue;
                }

                if ($braceDepth > 0) {
                    $currentObject .= $char;
                }
            }
        }

        fclose($handle);
    }

    /**
     * Approximate line/item count for progress bar.
     */
    private function countTotalLinesOrItems(string $filePath, string $extension): int
    {
        $count = 0;
        $handle = fopen($filePath, 'rb');
        if (!$handle) {
            return 100;
        }

        while (!feof($handle)) {
            $chunk = fread($handle, 65536);
            if ($extension === 'json') {
                $count += substr_count($chunk, '{"') + substr_count($chunk, '{ "');
            } else {
                $count += substr_count($chunk, "\n");
            }
        }
        fclose($handle);

        return max(1, $count);
    }
}
