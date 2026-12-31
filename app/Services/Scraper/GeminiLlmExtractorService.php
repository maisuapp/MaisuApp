<?php

declare(strict_types=1);

namespace App\Services\Scraper;

use App\Services\Scraper\Contracts\LlmExtractorInterface;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use Throwable;

class GeminiLlmExtractorService implements LlmExtractorInterface
{
    private ?string $apiKey;
    private GuzzleClient $httpClient;

    public function __construct(?string $apiKey = null)
    {
        $this->apiKey = $apiKey ?: config('services.gemini.api_key', env('GEMINI_API_KEY'));
        $this->httpClient = new GuzzleClient([
            'timeout' => 20.0,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
        ]);
    }

    /**
     * @inheritDoc
     */
    public function extractProvider(string $htmlOrText, string $targetLanguage = 'pt'): array
    {
        if (empty($this->apiKey)) {
            Log::warning("Gemini API key is not configured. Falling back to heuristic text parser.");
            return $this->fallbackHeuristicParser($htmlOrText);
        }

        // Limit input size to prevent token exhaustion
        $sanitizedInput = mb_substr(strip_tags($htmlOrText), 0, 4000, 'UTF-8');

        $prompt = <<<PROMPT
You are a Japanese directory data extraction expert for MaisuApp (a marketplace for services in Japan).
Extract the service professional / business entity details from the following Japanese text.
If text contains Japanese, translate the main service description / notes to {$targetLanguage}.
Standardize the output into STRICT JSON ONLY with the following keys:
{
  "business_name": "Company or shop name in original Japanese or Romaji",
  "name": "Owner or representative person name (if available)",
  "phone": "Japanese phone number (e.g. 03-XXXX-XXXX, 090-XXXX-XXXX)",
  "email": "Contact email if present",
  "website": "Official website URL if present",
  "prefecture": "Standard Japanese prefecture name (e.g., 東京都, 愛知県, Shizuoka)",
  "city": "City/ward (e.g., 名古屋市中区, 浜松市)",
  "address": "Full street address",
  "category_suggestion": "Suggested category in English/Portuguese (e.g., plumbing, aircon_cleaning, translation, reform, electrician)",
  "rating": null,
  "reviews_count": null,
  "notes": "Short summary of services provided translated to {$targetLanguage}"
}
Never invent ratings or review counts; return null unless the source explicitly states them.

Input text:
{$sanitizedInput}
PROMPT;

        try {
            $model = config('services.gemini.model', 'gemini-3.8-flash');
            $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';

            $response = $this->httpClient->post($endpoint, [
                'headers' => ['x-goog-api-key' => $this->apiKey],
                'json' => [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt]
                            ]
                        ]
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'temperature' => 0.1,
                    ]
                ]
            ]);

            $body = (string) $response->getBody();
            $data = json_decode($body, true);

            $rawJson = $data['candidates'][0]['content']['parts'][0]['text'] ?? '{}';
            $parsed = json_decode($rawJson, true);

            return is_array($parsed) ? $parsed : $this->fallbackHeuristicParser($htmlOrText);
        } catch (Throwable $e) {
            Log::error("GeminiLlmExtractorService request failed: " . $e->getMessage());
            return $this->fallbackHeuristicParser($htmlOrText);
        }
    }

    /**
     * Minimal regex-based fallback if LLM is unavailable or unconfigured.
     *
     * @param string $text
     * @return array<string, mixed>
     */
    private function fallbackHeuristicParser(string $text): array
    {
        $clean = strip_tags($text);

        // Simple Japanese phone regex heuristic
        preg_match('/(0\d{1,4}[- ]?\d{1,4}[- ]?\d{4}|\+81[- ]?\d{1,4}[- ]?\d{1,4}[- ]?\d{4})/', $clean, $phoneMatches);
        // Simple email heuristic
        preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $clean, $emailMatches);
        // Simple URL heuristic
        preg_match('/https?:\/\/[^\s]+/', $clean, $urlMatches);

        return [
            'business_name' => mb_substr(trim(explode("\n", $clean)[0] ?? ''), 0, 100),
            'phone' => $phoneMatches[1] ?? null,
            'email' => $emailMatches[0] ?? null,
            'website' => $urlMatches[0] ?? null,
            'raw_text_snippet' => mb_substr($clean, 0, 500),
        ];
    }
}
