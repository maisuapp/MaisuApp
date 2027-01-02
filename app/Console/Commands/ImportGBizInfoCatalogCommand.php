<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ProviderAuditLog;
use App\Models\ServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use SplFileObject;
use Throwable;

/**
 * Imports only business-level corporate records from a gBizINFO export.
 * No personal contacts, reviews, ratings, photos or third-party descriptions are imported.
 * All rows remain unpublished candidates until a human confirms service relevance and publication rights.
 */
class ImportGBizInfoCatalogCommand extends Command
{
    protected $signature = 'maisu:import-gbizinfo
        {file_path : Path to a gBizINFO CSV export}
        {--dry-run : Validate and count without writing records}
        {--limit=0 : Optional maximum rows to process}';

    protected $description = 'Import permitted gBizINFO corporate records in Chugoku as unpublished MaisuApp catalog candidates';

    private const TERMS_URL = 'https://help.info.gbiz.go.jp/hc/ja/articles/4999421139102-API-%E3%83%87%E3%83%BC%E3%82%BF%E3%83%80%E3%82%A6%E3%83%B3%E3%83%AD%E3%83%BC%E3%83%89%E5%88%A9%E7%94%A8%E8%A6%8F%E7%B4%84';
    private const SOURCE_URL = 'https://content.info.gbiz.go.jp/api/index.html';
    private const PREFECTURES = [
        '鳥取県' => '31', '島根県' => '32', '岡山県' => '33',
        '広島県' => '34', '山口県' => '35',
    ];

    public function handle(): int
    {
        $path = (string) $this->argument('file_path');
        if (!is_file($path) || !is_readable($path)) {
            $this->error('CSV file does not exist or is not readable.');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $limit = max(0, (int) $this->option('limit'));
        $file = new SplFileObject($path, 'r');
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);

        $headers = [];
        $line = 0;
        $accepted = 0;
        $skipped = 0;
        $created = 0;
        $updated = 0;
        $errors = 0;

        foreach ($file as $row) {
            if (!is_array($row) || $row === [null] || $row === false) {
                continue;
            }

            if ($headers === []) {
                $headers = array_map(static function ($header): string {
                    $header = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header);
                    return Str::lower(trim($header));
                }, $row);
                continue;
            }

            $line++;
            if ($limit > 0 && $line > $limit) {
                break;
            }

            $record = [];
            foreach ($headers as $index => $header) {
                $record[$header] = isset($row[$index]) ? trim((string) $row[$index]) : '';
            }

            $corporateNumber = preg_replace('/\D+/', '', $this->value($record, [
                'corporate_number', 'corporatenumber', '法人番号', '法人番号（１３桁）', '法人番号(13桁)',
            ]));
            $businessName = $this->value($record, [
                'name', 'corporate_name', 'corporatename', '法人名', '商号又は名称',
            ]);
            $address = $this->value($record, [
                'location', 'address', '所在地', '本店又は主たる事務所の所在地',
            ]);

            if (strlen($corporateNumber) !== 13 || $businessName === '' || $address === '') {
                $skipped++;
                continue;
            }

            $prefectureCode = null;
            $prefectureName = null;
            foreach (self::PREFECTURES as $prefecture => $code) {
                if (mb_strpos($address, $prefecture) !== false) {
                    $prefectureCode = $code;
                    $prefectureName = $prefecture;
                    break;
                }
            }

            if ($prefectureCode === null) {
                $skipped++;
                continue;
            }

            $city = null;
            if (preg_match('/' . preg_quote($prefectureName, '/') . '(.+?[市区町村])/u', $address, $matches)) {
                $city = trim($matches[1]);
            }

            $accepted++;
            if ($dryRun) {
                continue;
            }

            try {
                $identityHash = ServiceProvider::calculateIdentityHash(
                    null,
                    null,
                    $prefectureCode,
                    $businessName,
                    $address
                );

                $existing = ServiceProvider::query()
                    ->where('source_name', 'gbizinfo')
                    ->where('source_ref_id', $corporateNumber)
                    ->first();

                if (!$existing) {
                    $existing = ServiceProvider::query()
                        ->where('identity_hash', $identityHash)
                        ->first();
                }

                $payload = [
                    'identity_hash' => $identityHash,
                    'business_name' => $businessName,
                    'corporate_number' => $corporateNumber,
                    'prefecture_code' => $prefectureCode,
                    'city' => $city,
                    'source_name' => 'gbizinfo',
                    'source_ref_id' => $corporateNumber,
                    'source_license_code' => 'gbizinfo_api_or_download_terms',
                    'source_terms_url' => self::TERMS_URL,
                    'source_record_url' => self::SOURCE_URL,
                    'source_collected_at' => now(),
                    'source_metadata' => [
                        'source' => 'gBizINFO / METI',
                        'scope' => 'corporate_basic_data_only',
                        'region' => 'Chugoku',
                        'prefecture' => $prefectureName,
                        'imported_at' => now()->toIso8601String(),
                        'publication' => 'candidate_only_pending_manual_review',
                    ],
                    'claim_status' => 'unclaimed',
                    'verification_level' => 'scraped_only',
                    'catalog_status' => 'candidate',
                    'status' => 'pending_verification',
                ];

                if ($existing) {
                    // Do not overwrite any owner-curated profile or a previously opted-out record.
                    if ($existing->claim_status === 'claimed' || $existing->status === 'opted_out') {
                        $skipped++;
                        continue;
                    }
                    $before = $existing->toArray();
                    $existing->fill(array_merge($payload, [
                        'identity_hash' => $existing->identity_hash,
                    ]));
                    $existing->save();
                    ProviderAuditLog::record($existing->id, 'gbizinfo_candidate_refreshed', $before, $existing->fresh()->toArray(), 'gbizinfo_import');
                    $updated++;
                } else {
                    $provider = ServiceProvider::create($payload);
                    ProviderAuditLog::record($provider->id, 'gbizinfo_candidate_created', null, $provider->toArray(), 'gbizinfo_import');
                    $created++;
                }
            } catch (Throwable $exception) {
                $errors++;
                $this->warn('Skipped row ' . $line . ' after an import error: ' . $exception->getMessage());
            }
        }

        $this->table(['Metric', 'Count'], [
            ['Rows scanned', $line],
            ['Valid Chugoku corporate records', $accepted],
            ['Created candidates', $created],
            ['Refreshed candidates', $updated],
            ['Skipped', $skipped],
            ['Errors', $errors],
            ['Mode', $dryRun ? 'DRY RUN — no writes' : 'IMPORT — unpublished candidates only'],
        ]);

        if ($dryRun) {
            $this->comment('Dry run complete. No records were written.');
        } else {
            $this->comment('Import complete. Records remain unpublished; manual relevance and publication review is required.');
        }

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function value(array $record, array $keys): string
    {
        foreach ($keys as $key) {
            if (!empty($record[Str::lower($key)])) {
                return trim((string) $record[Str::lower($key)]);
            }
        }

        return '';
    }
}
