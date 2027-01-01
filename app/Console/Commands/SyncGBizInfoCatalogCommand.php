<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ProviderAuditLog;
use App\Models\ServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fetches one gBizINFO v2 search page per invocation.
 * Records are always unpublished candidates; no contact or representative data is imported.
 */
class SyncGBizInfoCatalogCommand extends Command
{
    protected $signature = 'maisu:sync-gbizinfo
        {prefecture : Chugoku prefecture code: 31, 32, 33, 34 or 35}
        {--page=1 : API page (1-10)}
        {--limit=1000 : Rows per page (1-5000)}
        {--dry-run : Validate and count without writing records}';

    protected $description = 'Fetch one page of gBizINFO v2 corporate records as unpublished MaisuApp candidates';

    private const PREFECTURES = [
        '31' => '鳥取県', '32' => '島根県', '33' => '岡山県',
        '34' => '広島県', '35' => '山口県',
    ];

    public function handle(): int
    {
        $prefectureCode = (string) $this->argument('prefecture');
        $page = (int) $this->option('page');
        $limit = (int) $this->option('limit');
        $token = (string) config('services.gbizinfo.api_token');

        if (!isset(self::PREFECTURES[$prefectureCode])) {
            $this->error('Prefecture must be one of: 31, 32, 33, 34, 35.');
            return self::FAILURE;
        }
        if ($page < 1 || $page > 10 || $limit < 1 || $limit > 5000) {
            $this->error('API page must be 1-10 and limit must be 1-5000.');
            return self::FAILURE;
        }
        if ($token === '') {
            $this->error('GBIZINFO_API_TOKEN is not configured in the process environment.');
            return self::FAILURE;
        }

        try {
            $response = Http::withHeaders([
                'X-hojinInfo-api-token' => $token,
                'Accept' => 'application/json',
            ])->timeout(45)->get('https://api.info.gbiz.go.jp/hojin/v2/hojin', [
                'prefecture' => $prefectureCode,
                'page' => $page,
                'limit' => $limit,
            ]);
        } catch (Throwable $exception) {
            $this->error('gBizINFO request failed: ' . get_class($exception) . ' — ' . $exception->getMessage());
            return self::FAILURE;
        }

        if (!$response->successful()) {
            $this->error('gBizINFO returned HTTP ' . $response->status() . '. No records were written.');
            return self::FAILURE;
        }

        $body = $response->json();
        $records = is_array($body) ? ($body['hojin-infos'] ?? []) : [];
        if (!is_array($records)) {
            $this->error('Unexpected gBizINFO response shape. No records were written.');
            return self::FAILURE;
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = 0;
        $dryRun = (bool) $this->option('dry-run');

        foreach ($records as $record) {
            if (!is_array($record)) {
                $skipped++;
                continue;
            }

            $corporateNumber = preg_replace('/\D+/', '', (string) ($record['corporate_number'] ?? ''));
            $businessName = trim((string) ($record['name'] ?? ''));
            $address = trim((string) ($record['location'] ?? ''));

            if (strlen($corporateNumber) !== 13 || $businessName === '' || $address === '') {
                $skipped++;
                continue;
            }

            $city = null;
            $prefectureName = self::PREFECTURES[$prefectureCode];
            if (mb_strpos($address, $prefectureName) !== false
                && preg_match('/' . preg_quote($prefectureName, '/') . '(.+?[市区町村])/u', $address, $matches)) {
                $city = trim($matches[1]);
            }

            if ($dryRun) {
                $created++;
                continue;
            }

            try {
                $identityHash = ServiceProvider::calculateIdentityHash(null, null, $prefectureCode, $businessName, $address);
                $existing = ServiceProvider::query()
                    ->where('source_name', 'gbizinfo')
                    ->where('source_ref_id', $corporateNumber)
                    ->first();

                if (!$existing) {
                    $existing = ServiceProvider::query()->where('identity_hash', $identityHash)->first();
                }

                $payload = [
                    'identity_hash' => $identityHash,
                    'business_name' => $businessName,
                    'corporate_number' => $corporateNumber,
                    'prefecture_code' => $prefectureCode,
                    'city' => $city,
                    'source_name' => 'gbizinfo',
                    'source_ref_id' => $corporateNumber,
                    'source_license_code' => 'gbizinfo_api_v2',
                    'source_terms_url' => 'https://help.info.gbiz.go.jp/hc/ja/articles/4999421139102-API-データダウンロード利用規約',
                    'source_record_url' => 'https://content.info.gbiz.go.jp/api/index.html',
                    'source_collected_at' => now(),
                    'source_metadata' => [
                        'source' => 'gBizINFO / METI',
                        'api_version' => 'v2',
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
                    if ($existing->claim_status === 'claimed' || $existing->status === 'opted_out') {
                        $skipped++;
                        continue;
                    }
                    $before = $existing->toArray();
                    $existing->fill(array_merge($payload, ['identity_hash' => $existing->identity_hash]));
                    $existing->save();
                    ProviderAuditLog::record($existing->id, 'gbizinfo_candidate_refreshed', $before, $existing->fresh()->toArray(), 'gbizinfo_api_v2');
                    $updated++;
                } else {
                    $provider = ServiceProvider::create($payload);
                    ProviderAuditLog::record($provider->id, 'gbizinfo_candidate_created', null, $provider->toArray(), 'gbizinfo_api_v2');
                    $created++;
                }
            } catch (Throwable $exception) {
                $errors++;
                $this->warn('A record could not be imported (' . get_class($exception) . ').');
            }
        }

        $this->table(['Metric', 'Count'], [
            ['Prefecture', self::PREFECTURES[$prefectureCode] . ' (' . $prefectureCode . ')'],
            ['Page', $page],
            ['Rows returned', count($records)],
            ['Valid candidates', $dryRun ? $created : ($created + $updated)],
            ['Created', $dryRun ? 'not written' : $created],
            ['Updated', $dryRun ? 'not written' : $updated],
            ['Skipped', $skipped],
            ['Errors', $errors],
            ['Mode', $dryRun ? 'DRY RUN — no database writes' : 'IMPORT — candidates remain unpublished'],
        ]);

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
