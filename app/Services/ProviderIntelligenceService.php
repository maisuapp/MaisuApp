<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ProviderAuditLog;
use App\Models\ServiceProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class ProviderIntelligenceService
{
    /**
     * Complete static mapping of all 47 Japanese prefectures
     * Supports Kanji with and without suffix (-ken, -to, -fu), Romaji, and numeric codes.
     */
    public const PREFECTURE_MAP = [
        // 01 Hokkaido
        '01' => '01', 'hokkaido' => '01', '北海道' => '01',
        // Tohoku
        '02' => '02', 'aomori' => '02', 'aomori-ken' => '02', '青森県' => '02', '青森' => '02',
        '03' => '03', 'iwate' => '03', 'iwate-ken' => '03', '岩手県' => '03', '岩手' => '03',
        '04' => '04', 'miyagi' => '04', 'miyagi-ken' => '04', '宮城県' => '04', '宮城' => '04',
        '05' => '05', 'akita' => '05', 'akita-ken' => '05', '秋田県' => '05', '秋田' => '05',
        '06' => '06', 'yamagata' => '06', 'yamagata-ken' => '06', '山形県' => '06', '山形' => '06',
        '07' => '07', 'fukushima' => '07', 'fukushima-ken' => '07', '福島県' => '07', '福島' => '07',
        // Kanto
        '08' => '08', 'ibaraki' => '08', 'ibaraki-ken' => '08', '茨城県' => '08', '茨城' => '08',
        '09' => '09', 'tochigi' => '09', 'tochigi-ken' => '09', '栃木県' => '09', '栃木' => '09',
        '10' => '10', 'gunma' => '10', 'gunma-ken' => '10', '群馬県' => '10', '群馬' => '10',
        '11' => '11', 'saitama' => '11', 'saitama-ken' => '11', '埼玉県' => '11', '埼玉' => '11',
        '12' => '12', 'chiba' => '12', 'chiba-ken' => '12', '千葉県' => '12', '千葉' => '12',
        '13' => '13', 'tokyo' => '13', 'tokyo-to' => '13', '東京都' => '13', '東京' => '13',
        '14' => '14', 'kanagawa' => '14', 'kanagawa-ken' => '14', '神奈川県' => '14', '神奈川' => '14',
        // Chubu
        '15' => '15', 'niigata' => '15', 'niigata-ken' => '15', '新潟県' => '15', '新潟' => '15',
        '16' => '16', 'toyama' => '16', 'toyama-ken' => '16', '富山県' => '16', '富山' => '16',
        '17' => '17', 'ishikawa' => '17', 'ishikawa-ken' => '17', '石川県' => '17', '石川' => '17',
        '18' => '18', 'fukui' => '18', 'fukui-ken' => '18', '福井県' => '18', '福井' => '18',
        '19' => '19', 'yamanashi' => '19', 'yamanashi-ken' => '19', '山梨県' => '19', '山梨' => '19',
        '20' => '20', 'nagano' => '20', 'nagano-ken' => '20', '長野県' => '20', '長野' => '20',
        '21' => '21', 'gifu' => '21', 'gifu-ken' => '21', '岐阜県' => '21', '岐阜' => '21',
        '22' => '22', 'shizuoka' => '22', 'shizuoka-ken' => '22', '静岡県' => '22', '静岡' => '22',
        '23' => '23', 'aichi' => '23', 'aichi-ken' => '23', '愛知県' => '23', '愛知' => '23',
        '24' => '24', 'mie' => '24', 'mie-ken' => '24', '三重県' => '24', '三重' => '24',
        // Kansai
        '25' => '25', 'shiga' => '25', 'shiga-ken' => '25', '滋賀県' => '25', '滋賀' => '25',
        '26' => '26', 'kyoto' => '26', 'kyoto-fu' => '26', '京都府' => '26', '京都' => '26',
        '27' => '27', 'osaka' => '27', 'osaka-fu' => '27', '大阪府' => '27', '大阪' => '27',
        '28' => '28', 'hyogo' => '28', 'hyogo-ken' => '28', '兵庫県' => '28', '兵庫' => '28',
        '29' => '29', 'nara' => '29', 'nara-ken' => '29', '奈良県' => '29', '奈良' => '29',
        '30' => '30', 'wakayama' => '30', 'wakayama-ken' => '30', '和歌山県' => '30', '和歌山' => '30',
        // Chugoku
        '31' => '31', 'tottori' => '31', 'tottori-ken' => '31', '鳥取県' => '31', '鳥取' => '31',
        '32' => '32', 'shimane' => '32', 'shimane-ken' => '32', '島根県' => '32', '島根' => '32',
        '33' => '33', 'okayama' => '33', 'okayama-ken' => '33', '岡山県' => '33', '岡山' => '33',
        '34' => '34', 'hiroshima' => '34', 'hiroshima-ken' => '34', '広島県' => '34', '広島' => '34',
        '35' => '35', 'yamaguchi' => '35', 'yamaguchi-ken' => '35', '山口県' => '35', '山口' => '35',
        // Shikoku
        '36' => '36', 'tokushima' => '36', 'tokushima-ken' => '36', '徳島県' => '36', '徳島' => '36',
        '37' => '37', 'kagawa' => '37', 'kagawa-ken' => '37', '香川県' => '37', '香川' => '37',
        '38' => '38', 'ehime' => '38', 'ehime-ken' => '38', '愛媛県' => '38', '愛媛' => '38',
        '39' => '39', 'kochi' => '39', 'kochi-ken' => '39', '高知県' => '39', '高知' => '39',
        // Kyushu & Okinawa
        '40' => '40', 'fukuoka' => '40', 'fukuoka-ken' => '40', '福岡県' => '40', '福岡' => '40',
        '41' => '41', 'saga' => '41', 'saga-ken' => '41', '佐賀県' => '41', '佐賀' => '41',
        '42' => '42', 'nagasaki' => '42', 'nagasaki-ken' => '42', '長崎県' => '42', '長崎' => '42',
        '43' => '43', 'kumamoto' => '43', 'kumamoto-ken' => '43', '熊本県' => '43', '熊本' => '43',
        '44' => '44', 'oita' => '44', 'oita-ken' => '44', '大分県' => '44', '大分' => '44',
        '45' => '45', 'miyazaki' => '45', 'miyazaki-ken' => '45', '宮崎県' => '45', '宮崎' => '45',
        '46' => '46', 'kagoshima' => '46', 'kagoshima-ken' => '46', '鹿児島県' => '46', '鹿児島' => '46',
        '47' => '47', 'okinawa' => '47', 'okinawa-ken' => '47', '沖縄県' => '47', '沖縄' => '47',
    ];

    /**
     * Normalize Japanese phone number to international E.164 (+81...).
     *
     * Rules:
     * - Strips non-digits
     * - If starts with '0', replaces leading zero with '+81'
     * - If starts with '81', prepends '+'
     * - Validates total length (10-11 domestic digits, +81 followed by 9-10 digits)
     *
     * @param string|null $raw
     * @return string|null E.164 string or null if invalid
     */
    public function normalizePhoneNumber(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        // Remove parentheses, hyphens, dots, spaces, full-width numbers
        $clean = mb_convert_kana($raw, 'n', 'UTF-8');
        $digitsOnly = preg_replace('/[^\d]/', '', $clean);

        if (empty($digitsOnly)) {
            return null;
        }

        // Case 1: Domestic format starting with '0' (090..., 080..., 03..., 052...)
        if (str_starts_with($digitsOnly, '0')) {
            $e164 = '+81' . substr($digitsOnly, 1);
        }
        // Case 2: Already has country code 81 without plus (8190...)
        elseif (str_starts_with($digitsOnly, '81')) {
            $e164 = '+' . $digitsOnly;
        }
        // Case 3: Missing country code and leading 0 (e.g. 9012345678)
        elseif (strlen($digitsOnly) === 10 || strlen($digitsOnly) === 9) {
            $e164 = '+81' . $digitsOnly;
        } else {
            return null;
        }

        // Validate length: +81 + (9 to 10 digits) => total string length 12 to 13
        $e164Digits = preg_replace('/[^\d]/', '', $e164);
        if (strlen($e164Digits) < 11 || strlen($e164Digits) > 13) {
            return null;
        }

        return $e164;
    }

    /**
     * Standardize prefecture name to canonical 2-digit ISO code ('01' to '47').
     *
     * @param string|null $raw
     * @return string|null
     */
    public function standardizePrefecture(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $clean = mb_strtolower(trim($raw), 'UTF-8');
        $clean = str_replace([' ', '_'], '-', $clean);

        if (isset(self::PREFECTURE_MAP[$clean])) {
            return self::PREFECTURE_MAP[$clean];
        }

        // Check if code was passed directly like '13' or '7'
        if (is_numeric($clean)) {
            $padded = str_pad((string) ((int) $clean), 2, '0', STR_PAD_LEFT);
            if (isset(self::PREFECTURE_MAP[$padded])) {
                return $padded;
            }
        }

        // Check if raw string contains known kanji substring
        foreach (self::PREFECTURE_MAP as $key => $code) {
            if (is_string($key) && preg_match('/[\x{4e00}-\x{9fa5}]/u', $key) && mb_strpos($clean, $key) !== false) {
                return $code;
            }
        }

        return null;
    }

    /**
     * Generate fast lookup identity hash.
     * sha256( strtolower(trim($name)) . $phone . $prefecture_code )
     *
     * Fallback logic:
     * - If name null, use business_name
     * - If both null, use address
     *
     * @param array<string, mixed> $data
     * @return string
     */
    public function generateIdentityHash(array $data): string
    {
        $name = $data['name'] ?? null;
        $businessName = $data['business_name'] ?? null;
        $address = $data['address'] ?? null;

        $resolvedName = trim((string) $name);
        if ($resolvedName === '') {
            $resolvedName = trim((string) $businessName);
        }
        if ($resolvedName === '') {
            $resolvedName = trim((string) $address);
        }

        $phone = (string) ($data['contact_phone'] ?? $data['phone'] ?? '');
        $prefecture = (string) ($data['prefecture_code'] ?? $data['prefecture'] ?? '');

        return ServiceProvider::calculateIdentityHash($resolvedName, $phone, $prefecture);
    }

    /**
     * Deduplicate and merge incoming data with an existing profile.
     *
     * Golden Rule:
     * If $existing->claim_status === 'claimed', NEVER overwrite user-curated fields
     * (name, business_name, contact_phone, address, website).
     *
     * Updates rating_avg, reviews_count, source_metadata, last_verified_at,
     * recalibrates quality_score and records audit trail.
     *
     * @param ServiceProvider $existing
     * @param array<string, mixed> $incomingData
     * @return ServiceProvider
     */
    public function deduplicateAndMerge(ServiceProvider $existing, array $incomingData): ServiceProvider
    {
        $beforeSnapshot = $existing->toArray();
        $isClaimed = $existing->claim_status === 'claimed';

        if (!$isClaimed) {
            // Update fields only when unclaimed
            if (!empty($incomingData['name']) && empty($existing->name)) {
                $existing->name = $incomingData['name'];
            }
            if (!empty($incomingData['business_name'])) {
                $existing->business_name = $incomingData['business_name'];
            }
            if (!empty($incomingData['contact_phone']) && empty($existing->contact_phone)) {
                $existing->contact_phone = $incomingData['contact_phone'];
            }
            if (!empty($incomingData['contact_email']) && empty($existing->contact_email)) {
                $existing->contact_email = $incomingData['contact_email'];
            }
            if (!empty($incomingData['website']) && empty($existing->website)) {
                $existing->website = $incomingData['website'];
            }
            if (!empty($incomingData['address']) && empty($existing->address)) {
                $existing->address = $incomingData['address'];
            }
            if (!empty($incomingData['city']) && empty($existing->city)) {
                $existing->city = $incomingData['city'];
            }
            if (!empty($incomingData['category_id']) && empty($existing->category_id)) {
                $existing->category_id = (int) $incomingData['category_id'];
            }
        }

        // Reputation metrics are always safely refreshed
        if (isset($incomingData['rating_avg']) && (float) $incomingData['rating_avg'] > 0.0) {
            $existing->rating_avg = (float) $incomingData['rating_avg'];
        }
        if (isset($incomingData['reviews_count']) && (int) $incomingData['reviews_count'] > 0) {
            $existing->reviews_count = (int) $incomingData['reviews_count'];
        }

        // Merge social links
        if (!empty($incomingData['social_links']) && is_array($incomingData['social_links'])) {
            $currentSocial = $existing->social_links ?? [];
            $existing->social_links = array_values(array_unique(array_merge($currentSocial, $incomingData['social_links'])));
        }

        // Merge source metadata
        $currentMeta = $existing->source_metadata ?? [];
        $newMeta = $incomingData['source_metadata'] ?? [];
        $existing->source_metadata = array_merge($currentMeta, $newMeta, [
            'last_merged_at' => Carbon::now()->toIso8601String(),
            'last_source' => $incomingData['source_name'] ?? $existing->source_name,
        ]);

        $existing->last_verified_at = Carbon::now();
        $existing->updateQualityScore(false);
        $existing->save();

        // Record APPI-compliant audit trail
        ProviderAuditLog::record(
            $existing->id,
            $isClaimed ? 'merged_claimed_safe' : 'merged_unclaimed',
            $beforeSnapshot,
            $existing->fresh()->toArray(),
            'scraper'
        );

        return $existing;
    }

    /**
     * Validate and normalize raw provider data before persistence.
     *
     * @param array<string, mixed> $rawData
     * @param string $sourceName
     * @return array<string, mixed>
     */
    public function validateAndNormalizePayload(array $rawData, string $sourceName = 'manual'): array
    {
        $phone = $this->normalizePhoneNumber((string) ($rawData['contact_phone'] ?? $rawData['phone'] ?? ''));
        $prefCode = $this->standardizePrefecture((string) ($rawData['prefecture_code'] ?? $rawData['prefecture'] ?? ''));

        // If prefecture was not provided explicitly, try detecting it from full address
        if ($prefCode === null && !empty($rawData['address'])) {
            $prefCode = $this->detectPrefectureFromAddress((string) $rawData['address']);
        }

        // Fallback prefecture code: '13' (Tokyo) if still undetermined, to guarantee hash validity
        $prefCode = $prefCode ?? '13';

        $businessName = trim((string) ($rawData['business_name'] ?? $rawData['title'] ?? $rawData['company'] ?? ''));
        $name = trim((string) ($rawData['name'] ?? ''));

        if ($businessName === '' && $name !== '') {
            $businessName = $name;
        }

        $payload = [
            'name' => $name !== '' ? $name : null,
            'business_name' => $businessName !== '' ? $businessName : 'Serviço Profissional Japão',
            'category_id' => !empty($rawData['category_id']) ? (int) $rawData['category_id'] : null,
            'prefecture_code' => $prefCode,
            'city' => !empty($rawData['city']) ? trim((string) $rawData['city']) : $this->detectCityFromAddress((string) ($rawData['address'] ?? '')),
            'address' => !empty($rawData['address']) ? trim((string) $rawData['address']) : null,
            'contact_phone' => $phone,
            'contact_email' => !empty($rawData['email']) && filter_var($rawData['email'], FILTER_VALIDATE_EMAIL) ? strtolower(trim((string) $rawData['email'])) : null,
            'website' => !empty($rawData['website']) && filter_var($rawData['website'], FILTER_VALIDATE_URL) ? trim((string) $rawData['website']) : null,
            'social_links' => !empty($rawData['social_links']) && is_array($rawData['social_links']) ? $rawData['social_links'] : [],
            'rating_avg' => isset($rawData['rating_avg']) || isset($rawData['totalScore']) || isset($rawData['rating']) ? (float) ($rawData['rating_avg'] ?? $rawData['totalScore'] ?? $rawData['rating']) : 0.00,
            'reviews_count' => isset($rawData['reviews_count']) || isset($rawData['reviewsCount']) ? (int) ($rawData['reviews_count'] ?? $rawData['reviewsCount']) : 0,
            'source_name' => (string) ($rawData['source_name'] ?? $sourceName),
            'source_ref_id' => !empty($rawData['source_ref_id']) ? (string) $rawData['source_ref_id'] : (!empty($rawData['id']) ? (string) $rawData['id'] : null),
            'source_metadata' => !empty($rawData['source_metadata']) && is_array($rawData['source_metadata']) ? $rawData['source_metadata'] : ['raw' => array_slice($rawData, 0, 8)],
            'claim_status' => 'unclaimed',
            'verification_level' => 'scraped_only',
            'status' => 'active',
            'last_verified_at' => Carbon::now(),
        ];

        // Compute identity hash
        $payload['identity_hash'] = $this->generateIdentityHash($payload);

        return $payload;
    }

    /**
     * Detect prefecture code from a Japanese address string.
     */
    private function detectPrefectureFromAddress(string $address): ?string
    {
        foreach (self::PREFECTURE_MAP as $alias => $code) {
            if (mb_strpos($address, $alias) !== false) {
                return $code;
            }
        }
        return null;
    }

    /**
     * Extract city or ward from Japanese address string.
     */
    private function detectCityFromAddress(string $address): ?string
    {
        if (preg_match('/(...??[都道府県])(.+?[市区町村])/u', $address, $matches)) {
            return trim($matches[2]);
        }
        return null;
    }
}
