<?php

declare(strict_types=1);

namespace App\Services\LLM;

use App\Services\LLMEnrichmentService;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use Throwable;

class OpenAILLMAdapter implements LLMEnrichmentService
{
    private ?string $apiKey;
    private string $model;
    private string $embeddingModel;
    private GuzzleClient $client;

    public function __construct(?string $apiKey = null)
    {
        $this->apiKey = $apiKey ?: config('professionals.llm.openai.api_key', env('OPENAI_API_KEY'));
        $this->model = (string) config('professionals.llm.openai.model', 'gpt-4o-mini');
        $this->embeddingModel = (string) config('professionals.llm.openai.embedding_model', 'text-embedding-3-small');

        $this->client = new GuzzleClient([
            'base_uri' => 'https://api.openai.com/v1/',
            'timeout' => 30.0,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->apiKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
        ]);
    }

    /**
     * @inheritDoc
     */
    public function extractStructuredData(string $htmlContent, string $categoryContext = ''): array
    {
        if (empty($this->apiKey)) {
            Log::warning('OpenAI API Key not configured. Using heuristic parser.');
            return $this->fallbackHeuristicExtraction($htmlContent);
        }

        $cleanText = mb_substr(strip_tags($htmlContent), 0, 5000, 'UTF-8');
        $systemPrompt = "Você é um extrator de dados especialista no mercado japonês. Extraia os dados do HTML abaixo e retorne um JSON estrito com as chaves: name, business_name, phone, email, website, services (array), description_ja, description_en. Se um dado não existir, retorne null.";

        if (!empty($categoryContext)) {
            $systemPrompt .= " Contexto da categoria do serviço: {$categoryContext}.";
        }

        try {
            $response = $this->client->post('chat/completions', [
                'json' => [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $cleanText],
                    ],
                    'response_format' => ['type' => 'json_object'],
                    'temperature' => 0.1,
                ],
            ]);

            $body = json_decode((string) $response->getBody(), true);
            $content = $body['choices'][0]['message']['content'] ?? '{}';
            $parsed = json_decode($content, true);

            return is_array($parsed) ? $parsed : $this->fallbackHeuristicExtraction($htmlContent);
        } catch (Throwable $e) {
            Log::error('OpenAILLMAdapter extractStructuredData failed: ' . $e->getMessage());
            return $this->fallbackHeuristicExtraction($htmlContent);
        }
    }

    /**
     * @inheritDoc
     */
    public function generateEmbeddings(string $text): array
    {
        if (empty($this->apiKey) || trim($text) === '') {
            return [];
        }

        try {
            $response = $this->client->post('embeddings', [
                'json' => [
                    'model' => $this->embeddingModel,
                    'input' => mb_substr($text, 0, 2000, 'UTF-8'),
                ],
            ]);

            $body = json_decode((string) $response->getBody(), true);
            return $body['data'][0]['embedding'] ?? [];
        } catch (Throwable $e) {
            Log::warning('OpenAILLMAdapter generateEmbeddings failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * @inheritDoc
     */
    public function generateProfileSummary(array $providerData): array
    {
        $defaultJa = '日本全国で信頼できる専門サービスを提供しています。';
        $defaultEn = 'Providing professional and trusted services across Japan.';

        if (empty($this->apiKey)) {
            return ['en' => $defaultEn, 'ja' => $defaultJa];
        }

        $summaryInput = json_encode([
            'business_name' => $providerData['business_name'] ?? null,
            'category' => $providerData['category_name'] ?? null,
            'city' => $providerData['city'] ?? null,
            'description' => $providerData['description_ja'] ?? $providerData['description_en'] ?? null,
        ], JSON_UNESCAPED_UNICODE);

        try {
            $response = $this->client->post('chat/completions', [
                'json' => [
                    'model' => $this->model,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Gere um resumo atrativo para SEO/UI de exatamente 50 palavras em Inglês e Japonês para este profissional. Retorne JSON estrito com as chaves "en" e "ja".'
                        ],
                        ['role' => 'user', 'content' => (string) $summaryInput],
                    ],
                    'response_format' => ['type' => 'json_object'],
                    'temperature' => 0.3,
                ],
            ]);

            $body = json_decode((string) $response->getBody(), true);
            $content = $body['choices'][0]['message']['content'] ?? '{}';
            $parsed = json_decode($content, true);

            return [
                'en' => (string) ($parsed['en'] ?? $defaultEn),
                'ja' => (string) ($parsed['ja'] ?? $defaultJa),
            ];
        } catch (Throwable $e) {
            Log::warning('OpenAILLMAdapter generateProfileSummary failed: ' . $e->getMessage());
            return ['en' => $defaultEn, 'ja' => $defaultJa];
        }
    }

    /**
     * Fallback heuristic parser when API key is missing or offline.
     *
     * @param string $htmlContent
     * @return array<string, mixed>
     */
    private function fallbackHeuristicExtraction(string $htmlContent): array
    {
        $clean = strip_tags($htmlContent);

        preg_match('/(0\d{1,4}[- ]?\d{1,4}[- ]?\d{4}|\+81[- ]?\d{1,4}[- ]?\d{4})/', $clean, $phoneMatches);
        preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $clean, $emailMatches);
        preg_match('/https?:\/\/[^\s\'"]+/', $clean, $urlMatches);

        $firstLine = trim(explode("\n", $clean)[0] ?? '');

        return [
            'name' => null,
            'business_name' => mb_substr($firstLine, 0, 100),
            'phone' => $phoneMatches[1] ?? null,
            'email' => $emailMatches[0] ?? null,
            'website' => $urlMatches[0] ?? null,
            'services' => [],
            'description_ja' => mb_substr($clean, 0, 300),
            'description_en' => null,
        ];
    }
}
