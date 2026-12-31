<?php

declare(strict_types=1);

namespace App\Services;

use App\model\ServiceProvider;
use App\model\ServiceCategory;
use Illuminate\Support\Facades\Log;

class ProviderDataNormalizerService
{
    /**
     * Mapeamento exaustivo das 47 províncias do Japão (Kanji, Romaji e variações com sufixos).
     *
     * @var array<string, string>
     */
    protected const PREFECTURE_MAP = [
        // Kanto & Chubu (Centros de maior concentração brasileira e comercial)
        '東京都' => 'Tokyo', '東京' => 'Tokyo', 'tokyo' => 'Tokyo', 'tokyo-to' => 'Tokyo',
        '神奈川県' => 'Kanagawa', '神奈川' => 'Kanagawa', 'kanagawa' => 'Kanagawa', 'kanagawa-ken' => 'Kanagawa',
        '愛知県' => 'Aichi', '愛知' => 'Aichi', 'aichi' => 'Aichi', 'aichi-ken' => 'Aichi',
        '静岡県' => 'Shizuoka', '静岡' => 'Shizuoka', 'shizuoka' => 'Shizuoka', 'shizuoka-ken' => 'Shizuoka',
        '群馬県' => 'Gunma', '群馬' => 'Gunma', 'gunma' => 'Gunma', 'gunma-ken' => 'Gunma',
        '三重県' => 'Mie', '三重' => 'Mie', 'mie' => 'Mie', 'mie-ken' => 'Mie',
        '埼玉県' => 'Saitama', '埼玉' => 'Saitama', 'saitama' => 'Saitama', 'saitama-ken' => 'Saitama',
        '千葉県' => 'Chiba', '千葉' => 'Chiba', 'chiba' => 'Chiba', 'chiba-ken' => 'Chiba',
        '岐阜県' => 'Gifu', '岐阜' => 'Gifu', 'gifu' => 'Gifu', 'gifu-ken' => 'Gifu',
        '茨城県' => 'Ibaraki', '茨城' => 'Ibaraki', 'ibaraki' => 'Ibaraki', 'ibaraki-ken' => 'Ibaraki',
        '栃木県' => 'Tochigi', '栃木' => 'Tochigi', 'tochigi' => 'Tochigi', 'tochigi-ken' => 'Tochigi',
        '滋賀県' => 'Shiga', '滋賀' => 'Shiga', 'shiga' => 'Shiga', 'shiga-ken' => 'Shiga',
        '長野県' => 'Nagano', '長野' => 'Nagano', 'nagano' => 'Nagano', 'nagano-ken' => 'Nagano',
        '山梨県' => 'Yamanashi', '山梨' => 'Yamanashi', 'yamanashi' => 'Yamanashi', 'yamanashi-ken' => 'Yamanashi',

        // Kansai
        '大阪府' => 'Osaka', '大阪' => 'Osaka', 'osaka' => 'Osaka', 'osaka-fu' => 'Osaka',
        '京都府' => 'Kyoto', '京都' => 'Kyoto', 'kyoto' => 'Kyoto', 'kyoto-fu' => 'Kyoto',
        '兵庫県' => 'Hyogo', '兵庫' => 'Hyogo', 'hyogo' => 'Hyogo', 'hyogo-ken' => 'Hyogo',
        '奈良県' => 'Nara', '奈良' => 'Nara', 'nara' => 'Nara', 'nara-ken' => 'Nara',
        '和歌山県' => 'Wakayama', '和歌山' => 'Wakayama', 'wakayama' => 'Wakayama', 'wakayama-ken' => 'Wakayama',

        // Chugoku & Shikoku
        '広島県' => 'Hiroshima', '広島' => 'Hiroshima', 'hiroshima' => 'Hiroshima', 'hiroshima-ken' => 'Hiroshima',
        '岡山県' => 'Okayama', '岡山' => 'Okayama', 'okayama' => 'Okayama', 'okayama-ken' => 'Okayama',
        '山口県' => 'Yamaguchi', '山口' => 'Yamaguchi', 'yamaguchi' => 'Yamaguchi', 'yamaguchi-ken' => 'Yamaguchi',
        '鳥取県' => 'Tottori', '鳥取' => 'Tottori', 'tottori' => 'Tottori', 'tottori-ken' => 'Tottori',
        '島根県' => 'Shimane', '島根' => 'Shimane', 'shimane' => 'Shimane', 'shimane-ken' => 'Shimane',
        '徳島県' => 'Tokushima', '徳島' => 'Tokushima', 'tokushima' => 'Tokushima', 'tokushima-ken' => 'Tokushima',
        '香川県' => 'Kagawa', '香川' => 'Kagawa', 'kagawa' => 'Kagawa', 'kagawa-ken' => 'Kagawa',
        '愛媛県' => 'Ehime', '愛媛' => 'Ehime', 'ehime' => 'Ehime', 'ehime-ken' => 'Ehime',
        '高知県' => 'Kochi', '高知' => 'Kochi', 'kochi' => 'Kochi', 'kochi-ken' => 'Kochi',

        // Kyushu & Okinawa
        '福岡県' => 'Fukuoka', '福岡' => 'Fukuoka', 'fukuoka' => 'Fukuoka', 'fukuoka-ken' => 'Fukuoka',
        '佐賀県' => 'Saga', '佐賀' => 'Saga', 'saga' => 'Saga', 'saga-ken' => 'Saga',
        '長崎県' => 'Nagasaki', '長崎' => 'Nagasaki', 'nagasaki' => 'Nagasaki', 'nagasaki-ken' => 'Nagasaki',
        '熊本県' => 'Kumamoto', '熊本' => 'Kumamoto', 'kumamoto' => 'Kumamoto', 'kumamoto-ken' => 'Kumamoto',
        '大分県' => 'Oita', '大分' => 'Oita', 'oita' => 'Oita', 'oita-ken' => 'Oita',
        '宮崎県' => 'Miyazaki', '宮崎' => 'Miyazaki', 'miyazaki' => 'Miyazaki', 'miyazaki-ken' => 'Miyazaki',
        '鹿児島県' => 'Kagoshima', '鹿児島' => 'Kagoshima', 'kagoshima' => 'Kagoshima', 'kagoshima-ken' => 'Kagoshima',
        '沖縄県' => 'Okinawa', '沖縄' => 'Okinawa', 'okinawa' => 'Okinawa', 'okinawa-ken' => 'Okinawa',

        // Tohoku & Hokkaido
        '北海道' => 'Hokkaido', 'hokkaido' => 'Hokkaido',
        '宮城県' => 'Miyagi', '宮城' => 'Miyagi', 'miyagi' => 'Miyagi', 'miyagi-ken' => 'Miyagi',
        '青森県' => 'Aomori', '青森' => 'Aomori', 'aomori' => 'Aomori', 'aomori-ken' => 'Aomori',
        '岩手県' => 'Iwate', '岩手' => 'Iwate', 'iwate' => 'Iwate', 'iwate-ken' => 'Iwate',
        '秋田県' => 'Akita', '秋田' => 'Akita', 'akita' => 'Akita', 'akita-ken' => 'Akita',
        '山形県' => 'Yamagata', '山形' => 'Yamagata', 'yamagata' => 'Yamagata', 'yamagata-ken' => 'Yamagata',
        '福島県' => 'Fukushima', '福島' => 'Fukushima', 'fukushima' => 'Fukushima', 'fukushima-ken' => 'Fukushima',

        // Hokuriku
        '新潟県' => 'Niigata', '新潟' => 'Niigata', 'niigata' => 'Niigata', 'niigata-ken' => 'Niigata',
        '富山県' => 'Toyama', '富山' => 'Toyama', 'toyama' => 'Toyama', 'toyama-ken' => 'Toyama',
        '石川県' => 'Ishikawa', '石川' => 'Ishikawa', 'ishikawa' => 'Ishikawa', 'ishikawa-ken' => 'Ishikawa',
        '福井県' => 'Fukui', '福井' => 'Fukui', 'fukui' => 'Fukui', 'fukui-ken' => 'Fukui',
    ];

    /**
     * Normaliza e persiste os dados de um prestador com verificação de duplicidade e proteção APPI.
     *
     * @param array<string, mixed> $rawAttributes Dados brutos vindos do webhook, csv ou crawler.
     * @param string $sourceName Nome da fonte (ex: 'apify_gmaps', 'browse_ai', 'custom_crawler', 'manual')
     * @param string|null $sourceRefId ID único na fonte original
     * @return ServiceProvider|null
     */
    public function persist(array $rawAttributes, string $sourceName, ?string $sourceRefId = null): ?ServiceProvider
    {
        $normalized = $this->normalize($rawAttributes, $sourceName, $sourceRefId);

        if (empty($normalized['business_name'])) {
            Log::warning('[ProviderNormalizer] Descartado: business_name ausente.', ['raw' => $rawAttributes]);
            return null;
        }

        $sourceRefId = $normalized['source_ref_id'];

        // 1. Verificar se o registro já existe pela chave composta única (source_name + source_ref_id)
        $existing = ServiceProvider::withTrashed()
            ->where('source_name', $sourceName)
            ->where('source_ref_id', $sourceRefId)
            ->first();

        // 2. Fallback de desduplicação por telefone exato ou (nome comercial + cidade + província)
        if (!$existing && !empty($normalized['phone_e164'])) {
            $existing = ServiceProvider::withTrashed()
                ->where('phone_e164', $normalized['phone_e164'])
                ->first();
        }

        if (!$existing && !empty($normalized['business_name']) && !empty($normalized['city'])) {
            $existing = ServiceProvider::withTrashed()
                ->where('business_name', $normalized['business_name'])
                ->where('prefecture', $normalized['prefecture'])
                ->where('city', $normalized['city'])
                ->first();
        }

        // 3. Regra de Proteção Legal APPI e de Reivindicação:
        if ($existing) {
            // Se o prestador solicitou opt-out formal, respeitar a exclusão
            if ($existing->status === ServiceProvider::STATUS_OPTED_OUT || $existing->trashed()) {
                Log::info("[ProviderNormalizer] Provedor ID {$existing->id} está com opt-out/excluído. Ignorando sobrescrita.");
                return $existing;
            }

            // Se o perfil já foi reivindicado pelo profissional real (is_claimed = true),
            // NUNCA sobrescrever os dados cadastrais manuais (nome, telefone, endereço, etc.)
            if (!$existing->canBeOverwrittenByScraper()) {
                Log::info("[ProviderNormalizer] Provedor ID {$existing->id} foi reivindicado. Atualizando apenas telemetria.");
                $existing->update([
                    'last_scraped_at' => now(),
                    'rating' => $normalized['rating'] > 0 ? $normalized['rating'] : $existing->rating,
                    'reviews_count' => $normalized['reviews_count'] > 0 ? $normalized['reviews_count'] : $existing->reviews_count,
                    'extra_data' => array_merge($existing->extra_data ?? [], $normalized['extra_data'] ?? []),
                ]);
                return $existing;
            }

            // Perfil não-reivindicado: atualizar dados com a versão mais recente coletada
            $existing->fill($normalized);
            $existing->last_scraped_at = now();
            $existing->save();
            return $existing;
        }

        // 4. Inserção de novo registro
        $normalized['last_scraped_at'] = now();
        return ServiceProvider::create($normalized);
    }

    /**
     * Limpa e normaliza os atributos antes de persistir.
     *
     * @param array<string, mixed> $data
     * @param string $sourceName
     * @param string|null $sourceRefId
     * @return array<string, mixed>
     */
    public function normalize(array $data, string $sourceName, ?string $sourceRefId = null): array
    {
        // 1. Nomes
        $businessName = $this->cleanString($data['business_name'] ?? $data['name'] ?? $data['title'] ?? '');
        $contactName = $this->cleanString($data['contact_name'] ?? $data['representative'] ?? $data['name'] ?? null);
        if ($contactName === $businessName) {
            $contactName = null;
        }

        // 2. Telefonia Japonesa
        $rawPhone = (string) ($data['phone'] ?? $data['telephone'] ?? $data['phone_number'] ?? '');
        $phoneNormalized = $this->normalizeJapanesePhone($rawPhone);

        // 3. Província e Cidade
        $rawPrefecture = (string) ($data['prefecture'] ?? $data['state'] ?? $data['province'] ?? '');
        $rawAddress = (string) ($data['address'] ?? $data['formatted_address'] ?? '');
        $prefecture = $this->normalizePrefecture($rawPrefecture, $rawAddress);

        $city = $this->cleanString($data['city'] ?? $this->extractCityFromAddress($rawAddress, $prefecture));
        if (empty($city)) {
            $city = $prefecture; // fallback seguro
        }

        // 4. Identificador de Origem (Idempotência)
        if (empty($sourceRefId)) {
            $sourceRefId = (string) ($data['source_ref_id'] ?? $data['place_id'] ?? $data['id'] ?? '');
            if (empty($sourceRefId)) {
                // Gera hash estável caso o scraper não forneça ID nativo
                $sourceRefId = md5($businessName . '|' . ($phoneNormalized['e164'] ?? '') . '|' . $city);
            }
        }

        // 5. Categoria
        $categoryId = isset($data['category_id']) && is_numeric($data['category_id'])
            ? (int) $data['category_id']
            : $this->resolveCategoryId($data['category'] ?? $data['category_name'] ?? null);

        // 6. Avaliações e Métricas
        $rating = isset($data['rating']) ? (float) $data['rating'] : (float) ($data['total_score'] ?? 0.0);
        $rating = max(0.0, min(5.0, round($rating, 2)));

        $reviewsCount = isset($data['reviews_count'])
            ? (int) $data['reviews_count']
            : (int) ($data['user_ratings_total'] ?? $data['review_count'] ?? 0);

        // 7. Extra Data (preservação de metadados ricos do scraping)
        $extraData = is_array($data['extra_data'] ?? null) ? $data['extra_data'] : [];
        if (!empty($data['opening_hours'])) $extraData['opening_hours'] = $data['opening_hours'];
        if (!empty($data['services'])) $extraData['services'] = $data['services'];
        if (!empty($data['photos'])) $extraData['photos'] = $data['photos'];
        if (!empty($data['tags'])) $extraData['tags'] = $data['tags'];
        if (!empty($data['bio_pt'])) $extraData['bio_pt'] = $data['bio_pt'];
        if (!empty($data['bio_ja'])) $extraData['bio_ja'] = $data['bio_ja'];

        return [
            'name' => $contactName,
            'business_name' => $businessName,
            'category_id' => $categoryId,
            'prefecture' => $prefecture,
            'city' => $city,
            'address' => $this->cleanString($rawAddress),
            'postal_code' => $this->cleanPostalCode($data['postal_code'] ?? $data['zip'] ?? null),
            'latitude' => isset($data['latitude']) ? (float) $data['latitude'] : (isset($data['lat']) ? (float) $data['lat'] : null),
            'longitude' => isset($data['longitude']) ? (float) $data['longitude'] : (isset($data['lng']) ? (float) $data['lng'] : null),
            'phone' => $phoneNormalized['domestic'],
            'phone_e164' => $phoneNormalized['e164'],
            'email' => filter_var($data['email'] ?? null, FILTER_VALIDATE_EMAIL) ? strtolower(trim((string) $data['email'])) : null,
            'website' => filter_var($data['website'] ?? $data['url'] ?? null, FILTER_VALIDATE_URL) ? trim((string) ($data['website'] ?? $data['url'])) : null,
            'rating' => $rating,
            'reviews_count' => max(0, $reviewsCount),
            'source_name' => $sourceName,
            'source_ref_id' => $sourceRefId,
            'is_claimed' => false,
            'status' => ServiceProvider::STATUS_PENDING_VERIFICATION,
            'extra_data' => !empty($extraData) ? $extraData : null,
        ];
    }

    /**
     * Normaliza números de telefone do Japão para formatos doméstico e internacional E.164.
     * Trata celulares (090, 080, 070), fixos (03, 06, 052, 053, 0276, etc.), toll-free e IP (050).
     *
     * @param string $phone
     * @return array{domestic: string|null, e164: string|null}
     */
    public function normalizeJapanesePhone(string $phone): array
    {
        if (empty(trim($phone))) {
            return ['domestic' => null, 'e164' => null];
        }

        // Converter números e símbolos full-width em half-width
        $cleaned = mb_convert_kana($phone, 'n', 'UTF-8');
        // Remover todos os caracteres que não sejam dígitos numéricos ou '+'
        $cleaned = preg_replace('/[^\d+]/', '', $cleaned) ?? '';

        if (empty($cleaned)) {
            return ['domestic' => null, 'e164' => null];
        }

        // Tratar prefixos internacionais do Japão (+81 ou 0081 ou 81)
        if (str_starts_with($cleaned, '+81')) {
            $digits = substr($cleaned, 3);
            $domestic = '0' . ltrim($digits, '0');
            $e164 = '+81' . ltrim($digits, '0');
        } elseif (str_starts_with($cleaned, '0081')) {
            $digits = substr($cleaned, 4);
            $domestic = '0' . ltrim($digits, '0');
            $e164 = '+81' . ltrim($digits, '0');
        } elseif (str_starts_with($cleaned, '81') && strlen($cleaned) >= 11) {
            $digits = substr($cleaned, 2);
            $domestic = '0' . ltrim($digits, '0');
            $e164 = '+81' . ltrim($digits, '0');
        } else {
            // Número com prefixo doméstico normal (ex: 09012345678, 0531234567)
            $digits = ltrim($cleaned, '+');
            if (!str_starts_with($digits, '0') && (strlen($digits) === 9 || strlen($digits) === 10)) {
                $digits = '0' . $digits;
            }
            $domestic = $digits;
            $e164 = '+81' . ltrim($digits, '0');
        }

        // Formatação legível com hífen padrão no Japão
        $formattedDomestic = $this->formatDomesticJapanesePhone($domestic);

        return [
            'domestic' => $formattedDomestic,
            'e164' => (strlen($e164) >= 11) ? $e164 : null,
        ];
    }

    /**
     * Formata número japonês com hífens adequados.
     */
    protected function formatDomesticJapanesePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        // Celulares e IP: 090-XXXX-XXXX, 080-XXXX-XXXX, 070-XXXX-XXXX, 050-XXXX-XXXX (11 dígitos)
        if (strlen($digits) === 11 && preg_match('/^(0[5789]0)(\d{4})(\d{4})$/', $digits, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        // Fixo Tokyo / Osaka (10 dígitos - 2 dígitos DDD: 03-XXXX-XXXX / 06-XXXX-XXXX)
        if (strlen($digits) === 10 && preg_match('/^(0[36])(\d{4})(\d{4})$/', $digits, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        // Fixo 3 dígitos DDD (Nagoya 052, Shizuoka 054, etc: 052-XXX-XXXX)
        if (strlen($digits) === 10 && preg_match('/^(0\d{2})(\d{3})(\d{4})$/', $digits, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        // Fixo 4 dígitos DDD (Hamamatsu 0538, Gunma 0276, etc: 0276-XX-XXXX)
        if (strlen($digits) === 10 && preg_match('/^(0\d{3})(\d{2})(\d{4})$/', $digits, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }

        return $digits;
    }

    /**
     * Padroniza nomes de províncias japonesas para Romaji oficial unificado.
     */
    public function normalizePrefecture(string $prefecture, string $fallbackAddress = ''): string
    {
        $candidate = mb_strtolower(trim($prefecture), 'UTF-8');

        if (!empty($candidate)) {
            foreach (self::PREFECTURE_MAP as $key => $standard) {
                if ($candidate === mb_strtolower($key, 'UTF-8')) {
                    return $standard;
                }
            }
        }

        // Se a província não foi fornecida explicitamente, tenta extrair do endereço completo
        if (!empty($fallbackAddress)) {
            foreach (self::PREFECTURE_MAP as $key => $standard) {
                if (mb_strpos($fallbackAddress, $key) !== false) {
                    return $standard;
                }
            }
        }

        return !empty($prefecture) ? ucfirst(trim($prefecture)) : 'Shizuoka';
    }

    /**
     * Extrai a cidade de uma string de endereço japonês.
     */
    protected function extractCityFromAddress(string $address, string $prefecture): string
    {
        if (empty($address)) {
            return $prefecture;
        }

        // Padrão japonês: ...市, ...区, ...町, ...村 (ex: 静岡県浜松市中区 -> Hamamatsu)
        if (preg_match('/(?:県|府|都|道)?([^\d\s,]+?[市町村区])/', $address, $matches)) {
            return trim($matches[1]);
        }

        // Padrão ocidental/romaji: "Naka-ku, Hamamatsu-shi, Shizuoka"
        $parts = array_map('trim', explode(',', $address));
        if (count($parts) >= 2) {
            return $parts[count($parts) - 2];
        }

        return $prefecture;
    }

    /**
     * Limpa e padroniza strings removendo quebras de linha e caracteres de controle.
     */
    protected function cleanString(?string $str): ?string
    {
        if ($str === null) return null;
        $clean = mb_convert_kana($str, 'KVas', 'UTF-8');
        $clean = preg_replace('/[\r\n\t]+/', ' ', $clean) ?? '';
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
        $clean = trim($clean);
        return $clean !== '' ? $clean : null;
    }

    /**
     * Limpa o código postal japonês (ex: 〒430-0929 -> 430-0929).
     */
    protected function cleanPostalCode(?string $postal): ?string
    {
        if (!$postal) return null;
        $clean = mb_convert_kana($postal, 'n', 'UTF-8');
        $digits = preg_replace('/\D/', '', $clean) ?? '';
        if (strlen($digits) === 7) {
            return substr($digits, 0, 3) . '-' . substr($digits, 3, 4);
        }
        return $clean !== '' ? $clean : null;
    }

    /**
     * Resolve categoria existente ou padrão no banco de dados.
     */
    protected function resolveCategoryId(?string $categoryName): ?int
    {
        if (empty($categoryName)) {
            return null;
        }

        $cat = ServiceCategory::query()
            ->where('name', 'LIKE', '%' . $categoryName . '%')
            ->orWhere('slug', 'LIKE', '%' . strtolower($categoryName) . '%')
            ->first();

        return $cat ? (int) $cat->id : null;
    }
}
