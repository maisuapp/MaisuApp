<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Webhook Signature & Security
    |--------------------------------------------------------------------------
    | HMAC SHA-256 secret used to verify incoming payloads from scraping SaaS
    | (Apify, Browse AI, Firecrawl).
    */
    'webhook_secret' => env('SCRAPING_WEBHOOK_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | LLM Configuration (OpenAI / Gemini)
    |--------------------------------------------------------------------------
    */
    'llm' => [
        'driver' => env('LLM_DRIVER', 'openai'), // 'openai' or 'gemini'
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
            'embedding_model' => env('OPENAI_EMBEDDING_MODEL', 'text-embedding-3-small'),
            'temperature' => 0.1,
            'timeout' => 30,
        ],
        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Native Scraper Settings
    |--------------------------------------------------------------------------
    */
    'scraper' => [
        'default_delay_seconds' => 1.5,
        'timeout' => 10,
        'retry_attempts' => 3,
        'user_agents' => [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:127.0) Gecko/20100101 Firefox/127.0',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
            'Mozilla/5.0 (Linux; Android 14; Pixel 8 Pro) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.6478.122 Mobile Safari/537.36',
            'Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Edge/125.0.2535.92',
            'Mozilla/5.0 (Windows NT 10.0; WOW64; Trident/7.0; rv:11.0) like Gecko',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Canonical Japanese Prefectures (01 to 47)
    |--------------------------------------------------------------------------
    | Mapping code => [Kanji, Romaji, English]
    */
    'prefectures' => [
        '01' => ['kanji' => '北海道', 'romaji' => 'Hokkaido', 'name' => 'Hokkaido'],
        '02' => ['kanji' => '青森県', 'romaji' => 'Aomori', 'name' => 'Aomori'],
        '03' => ['kanji' => '岩手県', 'romaji' => 'Iwate', 'name' => 'Iwate'],
        '04' => ['kanji' => '宮城県', 'romaji' => 'Miyagi', 'name' => 'Miyagi'],
        '05' => ['kanji' => '秋田県', 'romaji' => 'Akita', 'name' => 'Akita'],
        '06' => ['kanji' => '山形県', 'romaji' => 'Yamagata', 'name' => 'Yamagata'],
        '07' => ['kanji' => '福島県', 'romaji' => 'Fukushima', 'name' => 'Fukushima'],
        '08' => ['kanji' => '茨城県', 'romaji' => 'Ibaraki', 'name' => 'Ibaraki'],
        '09' => ['kanji' => '栃木県', 'romaji' => 'Tochigi', 'name' => 'Tochigi'],
        '10' => ['kanji' => '群馬県', 'romaji' => 'Gunma', 'name' => 'Gunma'],
        '11' => ['kanji' => '埼玉県', 'romaji' => 'Saitama', 'name' => 'Saitama'],
        '12' => ['kanji' => '千葉県', 'romaji' => 'Chiba', 'name' => 'Chiba'],
        '13' => ['kanji' => '東京都', 'romaji' => 'Tokyo', 'name' => 'Tokyo'],
        '14' => ['kanji' => '神奈川県', 'romaji' => 'Kanagawa', 'name' => 'Kanagawa'],
        '15' => ['kanji' => '新潟県', 'romaji' => 'Niigata', 'name' => 'Niigata'],
        '16' => ['kanji' => '富山県', 'romaji' => 'Toyama', 'name' => 'Toyama'],
        '17' => ['kanji' => '石川県', 'romaji' => 'Ishikawa', 'name' => 'Ishikawa'],
        '18' => ['kanji' => '福井県', 'romaji' => 'Fukui', 'name' => 'Fukui'],
        '19' => ['kanji' => '山梨県', 'romaji' => 'Yamanashi', 'name' => 'Yamanashi'],
        '20' => ['kanji' => '長野県', 'romaji' => 'Nagano', 'name' => 'Nagano'],
        '21' => ['kanji' => '岐阜県', 'romaji' => 'Gifu', 'name' => 'Gifu'],
        '22' => ['kanji' => '静岡県', 'romaji' => 'Shizuoka', 'name' => 'Shizuoka'],
        '23' => ['kanji' => '愛知県', 'romaji' => 'Aichi', 'name' => 'Aichi'],
        '24' => ['kanji' => '三重県', 'romaji' => 'Mie', 'name' => 'Mie'],
        '25' => ['kanji' => '滋賀県', 'romaji' => 'Shiga', 'name' => 'Shiga'],
        '26' => ['kanji' => '京都府', 'romaji' => 'Kyoto', 'name' => 'Kyoto'],
        '27' => ['kanji' => '大阪府', 'romaji' => 'Osaka', 'name' => 'Osaka'],
        '28' => ['kanji' => '兵庫県', 'romaji' => 'Hyogo', 'name' => 'Hyogo'],
        '29' => ['kanji' => '奈良県', 'romaji' => 'Nara', 'name' => 'Nara'],
        '30' => ['kanji' => '和歌山県', 'romaji' => 'Wakayama', 'name' => 'Wakayama'],
        '31' => ['kanji' => '鳥取県', 'romaji' => 'Tottori', 'name' => 'Tottori'],
        '32' => ['kanji' => '島根県', 'romaji' => 'Shimane', 'name' => 'Shimane'],
        '33' => ['kanji' => '岡山県', 'romaji' => 'Okayama', 'name' => 'Okayama'],
        '34' => ['kanji' => '広島県', 'romaji' => 'Hiroshima', 'name' => 'Hiroshima'],
        '35' => ['kanji' => '山口県', 'romaji' => 'Yamaguchi', 'name' => 'Yamaguchi'],
        '36' => ['kanji' => '徳島県', 'romaji' => 'Tokushima', 'name' => 'Tokushima'],
        '37' => ['kanji' => '香川県', 'romaji' => 'Kagawa', 'name' => 'Kagawa'],
        '38' => ['kanji' => '愛媛県', 'romaji' => 'Ehime', 'name' => 'Ehime'],
        '39' => ['kanji' => '高知県', 'romaji' => 'Kochi', 'name' => 'Kochi'],
        '40' => ['kanji' => '福岡県', 'romaji' => 'Fukuoka', 'name' => 'Fukuoka'],
        '41' => ['kanji' => '佐賀県', 'romaji' => 'Saga', 'name' => 'Saga'],
        '42' => ['kanji' => '長崎県', 'romaji' => 'Nagasaki', 'name' => 'Nagasaki'],
        '43' => ['kanji' => '熊本県', 'romaji' => 'Kumamoto', 'name' => 'Kumamoto'],
        '44' => ['kanji' => '大分県', 'romaji' => 'Oita', 'name' => 'Oita'],
        '45' => ['kanji' => '宮崎県', 'romaji' => 'Miyazaki', 'name' => 'Miyazaki'],
        '46' => ['kanji' => '鹿児島県', 'romaji' => 'Kagoshima', 'name' => 'Kagoshima'],
        '47' => ['kanji' => '沖縄県', 'romaji' => 'Okinawa', 'name' => 'Okinawa'],
    ],
];
