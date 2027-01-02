<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MarketGapInsight;
use App\Models\ServiceProvider;
use App\Services\LLMEnrichmentService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class MarketGapAnalyzer
{
    public function __construct(
        protected LLMEnrichmentService $llmService
    ) {}

    /**
     * Analyze market supply vs. demand and identify skill gaps for a specific category and prefecture.
     *
     * @param int $categoryId
     * @param string $prefectureCode
     * @return MarketGapInsight
     */
    public function generateInsightsForCategory(int $categoryId, string $prefectureCode): MarketGapInsight
    {
        // 1. Analyze existing supply in our database
        $providersQuery = ServiceProvider::where('category_id', $categoryId)
            ->where('prefecture_code', $prefectureCode);

        $totalProviders = $providersQuery->count();
        $claimedProviders = (clone $providersQuery)->where('claim_status', 'claimed')->count();
        $avgScore = (float) (clone $providersQuery)->avg('quality_score') ?: 50.0;

        // Determine trend baseline
        $demandTrend = match (true) {
            $totalProviders < 5 => 'rising',
            $totalProviders > 30 => 'stable',
            default => 'rising',
        };

        // 2. Synthesize gap analysis via LLM
        $prompt = <<<PROMPT
Você é o Gap-Analyzer do MaisuApp. Analise a seguinte métrica de mercado no Japão:
- Categoria de Serviço ID: {$categoryId}
- Província Código: {$prefectureCode}
- Profissionais cadastrados na região: {$totalProviders}
- Profissionais verificados/claimados: {$claimedProviders}
- Pontuação média de qualidade da oferta: {$avgScore}

Gere um JSON com:
1. "demand_trend": "rising" | "stable" | "falling"
2. "skill_gap": ["skill_1", "skill_2", "skill_3"] (habilidades escassas nesta região)
3. "recommendation_text_en": (orientação de 2 frases para profissionais aproveitarem o gap de mercado em Inglês)
4. "recommendation_text_ja": (orientação de 2 frases em Japonês)

Retorne estritamente o JSON.
PROMPT;

        $llmResult = [];
        try {
            $llmResult = $this->llmService->extractStructuredData($prompt, 'market_gap_intelligence');
        } catch (Throwable $e) {
            Log::warning("MarketGapAnalyzer LLM synthesis failed: " . $e->getMessage());
        }

        $trend = in_array($llmResult['demand_trend'] ?? '', ['rising', 'stable', 'falling'], true)
            ? $llmResult['demand_trend']
            : $demandTrend;

        $skillGap = !empty($llmResult['skill_gap']) && is_array($llmResult['skill_gap'])
            ? $llmResult['skill_gap']
            : ['multilingual_support', 'digital_invoicing', 'rapid_response'];

        $recEn = (string) ($llmResult['recommendation_text_en'] ?? "High unmet demand observed for category #{$categoryId} in prefecture {$prefectureCode}. Professionals offering multilingual coordination and swift online quotes will capture disproportionate market share.");
        $recJa = (string) ($llmResult['recommendation_text_ja'] ?? "都道府県コード{$prefectureCode}におけるカテゴリー#{$categoryId}の供給は依然として不足しています。迅速な見積対応および多言語対応スキルを持つプロフェッショナルの需要が急増しています。");

        // 3. Persist and return insight record
        return MarketGapInsight::create([
            'category_id' => $categoryId,
            'prefecture_code' => $prefectureCode,
            'demand_trend' => $trend,
            'skill_gap' => $skillGap,
            'recommendation_text_en' => $recEn,
            'recommendation_text_ja' => $recJa,
            'generated_at' => Carbon::now(),
        ]);
    }
}
