<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\LLMEnrichmentService;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use Throwable;

class CulturalIntelligenceService
{
    /**
     * Standardized Japanese cultural tags taxonomy.
     */
    public const ALLOWED_TAGS = [
        'high_formality',       // Alta formalidade e respeito à etiqueta tradicional
        'keigo_advanced',       // Domínio avançado de linguagem polida/honorífica
        'foreigner_friendly',   // Experiência prévia e flexibilidade no atendimento a estrangeiros
        'startup_agile',        // Velocidade e comunicação informal moderna
        'technical_deep_dive',  // Foco cirúrgico em especificações técnicas de engenharia/reforma
        'punctual_precision',   // Rigor extremo em horários e prazos de entrega
        'cost_conscious',       // Foco em custo-benefício e orçamentos transparentes
    ];

    public function __construct(
        protected LLMEnrichmentService $llmService
    ) {}

    /**
     * Extract cultural fit tags from a Japanese service provider profile.
     *
     * @param string $description
     * @param array<int, string> $services
     * @return array<int, string>
     */
    public function extractCulturalTags(string $description, array $services = []): array
    {
        $sanitizedText = mb_substr(strip_tags($description), 0, 3000, 'UTF-8');
        $servicesText = implode(', ', $services);

        $prompt = <<<PROMPT
Analise o perfil de prestador de serviços no Japão abaixo e retorne um JSON com tags culturais relevantes para o mercado japonês.
Opções permitidas: high_formality, keigo_advanced, foreigner_friendly, startup_agile, technical_deep_dive, punctual_precision, cost_conscious.

Retorne estritamente um JSON com a chave "tags" (array contendo entre 2 a 4 tags mais representativas):
{"tags": ["..."]}

Perfil:
{$sanitizedText}
Serviços: {$servicesText}
PROMPT;

        try {
            $extracted = $this->llmService->extractStructuredData($prompt, 'cultural_analysis');
            if (!empty($extracted['tags']) && is_array($extracted['tags'])) {
                $filtered = array_values(array_intersect(self::ALLOWED_TAGS, $extracted['tags']));
                if (!empty($filtered)) {
                    return $filtered;
                }
            }
        } catch (Throwable $e) {
            Log::warning("CulturalIntelligenceService: LLM extraction failed: " . $e->getMessage());
        }

        // Fallback: Keyword analysis in Japanese / English
        return $this->heuristicCulturalTags($sanitizedText);
    }

    /**
     * Generate dense cultural embeddings array for semantic cultural matching.
     * Combines English profile summary with extracted cultural tags.
     *
     * @param array<string, mixed> $profileData
     * @return array<int, float>
     */
    public function generateCulturalEmbeddings(array $profileData): array
    {
        $summary = $profileData['ai_profile_summary_en'] ?? $profileData['ai_profile_summary_ja'] ?? '';
        $tags = is_array($profileData['cultural_tags'] ?? null)
            ? implode(', ', $profileData['cultural_tags'])
            : '';

        $textToEmbed = "Cultural communication style in Japan: {$tags}. Profile summary: {$summary}";

        if (trim($textToEmbed) === '') {
            return [];
        }

        return $this->llmService->generateEmbeddings($textToEmbed);
    }

    /**
     * Heuristic fallback keyword scanner for Japanese/English keywords.
     *
     * @param string $text
     * @return array<int, string>
     */
    private function heuristicCulturalTags(string $text): array
    {
        $tags = [];
        $lower = mb_strtolower($text, 'UTF-8');

        if (preg_match('/(英語|ポルトガル語|foreigner|english|multilingual|estrangeiro|外国人)/u', $lower)) {
            $tags[] = 'foreigner_friendly';
        }

        if (preg_match('/(敬語|丁寧|礼儀|マナー|誠心誠意|polite|traditional)/u', $lower)) {
            $tags[] = 'high_formality';
            $tags[] = 'keigo_advanced';
        }

        if (preg_match('/(スピード|迅速|アジャイル|ベンチャー|flexible|agile|quick)/u', $lower)) {
            $tags[] = 'startup_agile';
        }

        if (preg_match('/(資格|技術|国家資格|設計|施工|expert|certified)/u', $lower)) {
            $tags[] = 'technical_deep_dive';
        }

        if (empty($tags)) {
            $tags = ['high_formality', 'punctual_precision'];
        }

        return array_values(array_unique($tags));
    }
}
