<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\KeigoToneAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ChatAiAssistController extends Controller
{
    /**
     * Provide real-time Keigo AI Co-Pilot tone adaptation before sending a chat message.
     *
     * @param Request $request
     * @param string|int $chatId
     * @param KeigoToneAdapter $toneAdapter
     * @return JsonResponse
     */
    public function assist(Request $request, string|int $chatId, KeigoToneAdapter $toneAdapter): JsonResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
            'context' => ['nullable', 'string', 'in:initial_contact,negotiation,dispute'],
            'sender_role' => ['nullable', 'string', 'in:foreigner,japanese_local,admin'],
            'receiver_role' => ['nullable', 'string', 'in:client,provider'],
        ]);

        $text = $validated['text'];
        $context = $validated['context'] ?? 'initial_contact';
        $senderRole = $validated['sender_role'] ?? 'foreigner';
        $receiverRole = $validated['receiver_role'] ?? 'provider';

        $adaptation = $toneAdapter->adaptTone($text, $senderRole, $receiverRole, $context);

        return response()->json([
            'success' => true,
            'chat_id' => $chatId,
            'data' => $adaptation,
        ], Response::HTTP_OK);
    }
}
