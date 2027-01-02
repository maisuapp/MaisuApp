<?php

namespace App\Services;

use App\Models\Order;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class BotService
{
    private $http;
    private $geminiKey;
    private $geminiModel;
    private $translateKey;

    public function __construct()
    {
        $this->http = new Client(['timeout' => 25, 'connect_timeout' => 8]);
        $this->geminiKey = config('services.gemini.api_key');
        $this->geminiModel = config('services.gemini.model', 'gemini-3.8-flash');
        $this->translateKey = config('services.google_translate.key');
    }

    public function handleMessage(string $message, ?string $targetLang = null, ?string $conversationId = null): array
    {
        $conversationId = $conversationId ?: (string) \Illuminate\Support\Str::uuid();
        $cacheKey = 'maisuapp:bot:conversation:' . $conversationId;
        $history = Cache::get($cacheKey, []);

        if (!$this->geminiKey) {
            $fallbackReply = 'Posso ajudar você a encontrar um profissional ou preparar uma solicitação. Conte qual serviço precisa e em qual cidade do Japão. Para ativar as respostas inteligentes, a equipe precisa configurar a chave do Gemini.';
            return [
                'reply' => $fallbackReply,
                'translation' => $targetLang ? $this->translate($fallbackReply, $targetLang) : null,
                'conversation_id' => $conversationId,
                'mode' => 'fallback',
            ];
        }

        $system = 'Você é o assistente comercial do MaisuApp, marketplace de serviços no Japão. Responda no idioma da mensagem do usuário, com tom cordial, persuasivo e objetivo. Ajude o usuário a descrever o serviço, cidade, prazo e orçamento. Nunca invente profissionais, preços, disponibilidade, verificações, pagamentos ou garantias. Não diga que um pedido foi enviado ou criado. Colete dados passo a passo e, quando houver informações suficientes, apresente um resumo e peça confirmação explícita. Não crie pedidos nem cadastros por conta própria. Mantenha o usuário dentro do MaisuApp explicando os próximos passos com transparência.';
        $contents = [];
        foreach ($history as $item) {
            $contents[] = ['role' => $item['role'], 'parts' => [['text' => $item['text']]]];
        }
        $contents[] = ['role' => 'user', 'parts' => [['text' => $message]]];

        try {
            $response = $this->http->post(
                'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($this->geminiModel) . ':generateContent',
                [
                    'headers' => ['x-goog-api-key' => $this->geminiKey],
                    'json' => [
                        'system_instruction' => ['parts' => [['text' => $system]]],
                        'contents' => $contents,
                        'generationConfig' => ['temperature' => 0.45, 'maxOutputTokens' => 700],
                    ],
                ]
            );
            $data = json_decode((string) $response->getBody(), true);
            $reply = trim($data['candidates'][0]['content']['parts'][0]['text'] ?? '');
            if ($reply === '') {
                throw new \RuntimeException('Gemini returned an empty response.');
            }

            $history[] = ['role' => 'user', 'text' => $message];
            $history[] = ['role' => 'model', 'text' => $reply];
            Cache::put($cacheKey, array_slice($history, -16), now()->addHours(12));

            $translation = $targetLang ? $this->translate($reply, $targetLang) : null;
            return [
                'reply' => $reply,
                'translation' => $translation,
                'conversation_id' => $conversationId,
                'mode' => 'gemini',
            ];
        } catch (Throwable $e) {
            Log::error('MaisuApp bot request failed', ['error' => $e->getMessage()]);
            return [
                'reply' => 'Tive uma dificuldade técnica para responder agora. Para não perder seu atendimento, informe novamente o serviço desejado e sua cidade. Nossa equipe poderá ajudar.',
                'translation' => null,
                'conversation_id' => $conversationId,
                'mode' => 'fallback',
            ];
        }
    }

    private function translate(string $text, string $targetLang): ?string
    {
        if ($this->translateKey) {
            try {
                $googleTarget = $targetLang === 'fil' ? 'tl' : $targetLang;
                $response = $this->http->post('https://translation.googleapis.com/language/translate/v2', [
                    'query' => ['key' => $this->translateKey],
                    'json' => ['q' => $text, 'target' => $googleTarget, 'format' => 'text'],
                ]);
                $data = json_decode((string) $response->getBody(), true);
                $translated = $data['data']['translations'][0]['translatedText'] ?? null;
                if (is_string($translated) && $translated !== '') {
                    return html_entity_decode($translated, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            } catch (Throwable $e) {
                Log::warning('Google Translate failed; trying Gemini fallback.', ['error' => $e->getMessage()]);
            }
        }

        if ($this->geminiKey) {
            try {
                $response = $this->http->post(
                    'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($this->geminiModel) . ':generateContent',
                    [
                        'headers' => ['x-goog-api-key' => $this->geminiKey],
                        'json' => [
                            'contents' => [[
                                'role' => 'user',
                                'parts' => [['text' => 'Translate the following text into language code ' . $targetLang . '. Return only the translation, preserving meaning and tone.' . "\n\n" . $text]],
                            ]],
                            'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 700],
                        ],
                    ]
                );
                $data = json_decode((string) $response->getBody(), true);
                return trim($data['candidates'][0]['content']['parts'][0]['text'] ?? '') ?: null;
            } catch (Throwable $e) {
                Log::warning('Gemini translation fallback failed.', ['error' => $e->getMessage()]);
            }
        }

        return null;
    }

    /**
     * Persist an order only after the client explicitly confirms the draft.
     * The controller passes validated fields; AI output is never executed as JSON.
     */
    public function createConfirmedOrder(array $data, ?int $userId): Order
    {
        return Order::create([
            'user_id' => $userId,
            'service_category' => $data['service_category'],
            'description' => $data['description'],
            'price' => $data['price'] ?? null,
            'status' => 'pending',
            'guest_name' => $data['guest_name'] ?? null,
            'guest_contact' => $data['guest_contact'] ?? null,
            'conversation_id' => $data['conversation_id'] ?? null,
        ]);
    }
}
