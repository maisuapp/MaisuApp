<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\LLMEnrichmentService;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use Throwable;

class KeigoToneAdapter
{
    public function __construct(
        protected LLMEnrichmentService $llmService
    ) {}

    /**
     * Adapt message tone according to Japanese business etiquette (Keigo/Teineigo)
     * and cultural relationship context.
     *
     * @param string $inputText
     * @param string $senderRole 'foreigner', 'japanese_local', 'admin'
     * @param string $receiverRole 'client', 'provider'
     * @param string $context 'initial_contact', 'negotiation', 'dispute'
     * @return array{original: string, suggested: string, explanation: string}
     */
    public function adaptTone(
        string $inputText,
        string $senderRole = 'foreigner',
        string $receiverRole = 'provider',
        string $context = 'initial_contact'
    ): array {
        $inputText = trim($inputText);
        if ($inputText === '') {
            return [
                'original' => '',
                'suggested' => '',
                'explanation' => 'Mensagem vazia.',
            ];
        }

        $systemPrompt = <<<SYS
Você é o Keigo AI Co-Pilot do MaisuApp, especialista em mediação intercultural e etiqueta de negócios no Japão.
Seu objetivo é analisar a mensagem abaixo e adaptá-la para o tom de etiqueta japonesa mais adequado (Teineigo / Kenjougo / Sonkeigo / Diplomacia em Disputas).

Papéis:
- Remetente: {$senderRole}
- Destinatário: {$receiverRole}
- Contexto da conversa: {$context}

Instruções Estritas:
1. Se o contexto for 'initial_contact', eleve o tom para Teineigo com saudações respeitosas (ex: お世話になっております / 初めまして).
2. Se o contexto for 'dispute', amenize palavras duras ou acusações diretas, usando fórmulas diplomáticas japonesas de desescalada de conflito (ex: 恐れ入りますが、ご確認いただけますと幸いです).
3. Se o contexto for 'negotiation', preserve o objetivo financeiro/escopo com firmeza porém extrema cortesia comercial (何卒ご検討のほどよろしくお願いいたします).
4. Retorne APENAS um JSON estrito no seguinte formato:
{
  "suggested": "Texto adaptado polido (em japonês se a entrada for japonesa, ou em inglês formal se for inglês/português)",
  "explanation": "Explicação concisa (1-2 frases em português) do porquê o tom foi ajustado."
}
SYS;

        try {
            $response = $this->llmService->extractStructuredData($inputText, $systemPrompt);

            if (!empty($response['suggested'])) {
                return [
                    'original' => $inputText,
                    'suggested' => (string) $response['suggested'],
                    'explanation' => (string) ($response['explanation'] ?? 'Tom ajustado para a etiqueta profissional japonesa.'),
                ];
            }
        } catch (Throwable $e) {
            Log::warning("KeigoToneAdapter LLM call failed: " . $e->getMessage());
        }

        // Rule-based heuristic fallback
        return $this->heuristicToneAdaptation($inputText, $senderRole, $context);
    }

    /**
     * Deterministic rule-based fallback when LLM is unavailable.
     *
     * @param string $text
     * @param string $senderRole
     * @param string $context
     * @return array{original: string, suggested: string, explanation: string}
     */
    private function heuristicToneAdaptation(string $text, string $senderRole, string $context): array
    {
        $suggested = $text;
        $explanation = 'Ajuste padrão de polidez aplicado.';

        if ($context === 'initial_contact') {
            $prefix = "お世話になっております。MaisuAppを通じてご連絡いたしました。\n\n";
            $suffix = "\n\nお忙しいところ恐れ入りますが、ご検討のほどよろしくお願い申し上げます。";
            $suggested = $prefix . $text . $suffix;
            $explanation = 'O tom foi elevado para Teineigo formal com saudações tradicionais de contato inicial no Japão.';
        } elseif ($context === 'dispute') {
            $prefix = "大変お手数をおかけして恐縮ですが、一点ご確認させていただきたい事項がございます。\n\n";
            $suffix = "\n\n円滑な解決に向けてご協力いただけますと幸甚に存じます。何卒よろしくお願いいたします。";
            $suggested = $prefix . $text . $suffix;
            $explanation = 'Sugestão diplomática aplicada para prevenir mal-entendidos e preservar a relação profissional.';
        } elseif ($context === 'negotiation') {
            $suffix = "\n\n恐れ入りますが、上記条件につきましてご確認・ご検討のほどお願い申し上げます。";
            $suggested = $text . $suffix;
            $explanation = 'Cláusula de fechamento polida adicionada para formalizar a negociação.';
        }

        return [
            'original' => $text,
            'suggested' => $suggested,
            'explanation' => $explanation,
        ];
    }
}
