<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\KeigoToneAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChatMessageResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     * Enriches outgoing message payload with Keigo AI Co-Pilot suggestions.
     *
     * @param Request $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $text = (string) ($this->resource['message'] ?? $this->resource['text'] ?? $this->resource['body'] ?? '');
        $senderRole = (string) ($this->resource['sender_role'] ?? 'foreigner');
        $context = (string) ($request->query('context') ?? $this->resource['context'] ?? 'initial_contact');

        $aiSuggestions = null;

        // If client requested AI assistance or message originates from cross-cultural interaction
        if ($request->boolean('with_ai_assist', true) && !empty($text)) {
            $toneAdapter = app(KeigoToneAdapter::class);
            $aiSuggestions = $toneAdapter->adaptTone($text, $senderRole, 'provider', $context);
        }

        return [
            'id' => $this->resource['id'] ?? null,
            'chat_id' => $this->resource['chat_id'] ?? null,
            'sender_id' => $this->resource['sender_id'] ?? null,
            'sender_role' => $senderRole,
            'message' => $text,
            'ai_suggestions' => $aiSuggestions,
            'created_at' => $this->resource['created_at'] ?? now()->toIso8601String(),
        ];
    }
}
