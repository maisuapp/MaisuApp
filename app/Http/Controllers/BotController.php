<?php

namespace App\Http\Controllers;

use App\Services\BotService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BotController extends Controller
{
    private $botService;

    public function __construct(BotService $botService)
    {
        $this->botService = $botService;
        $this->middleware('throttle:10,1')->only('handle');
        $this->middleware('throttle:5,1')->only('confirmOrder');
    }

    public function handle(Request $request)
    {
        $validated = $request->validate([
            'message' => 'required|string|min:1|max:4000',
            'target_lang' => ['nullable', 'string', Rule::in(['pt', 'ja', 'en', 'es', 'vi', 'fil', 'id', 'ne', 'zh', 'ko'])],
            'conversation_id' => 'nullable|string|max:80|regex:/^[A-Za-z0-9._:-]+$/',
        ]);

        $result = $this->botService->handleMessage(
            trim($validated['message']),
            $validated['target_lang'] ?? null,
            $validated['conversation_id'] ?? null
        );

        return response()->json($result);
    }

    public function confirmOrder(Request $request)
    {
        $user = $request->user();
        $isGuest = !$user;
        $validated = $request->validate([
            'service_category' => 'required|string|max:120',
            'description' => 'required|string|min:5|max:4000',
            'price' => 'nullable|numeric|min:0|max:99999999.99',
            'guest_name' => ($isGuest ? 'required' : 'nullable') . '|string|max:120',
            'guest_contact' => ($isGuest ? 'required' : 'nullable') . '|string|max:160',
            'privacy_consent' => 'required|accepted',
            'conversation_id' => 'nullable|string|max:80|regex:/^[A-Za-z0-9._:-]+$/',
        ]);

        $order = $this->botService->createConfirmedOrder($validated, $user ? (int) $user->id : null);
        return response()->json([
            'success' => true,
            'message' => 'Solicitação registrada. A equipe MaisuApp poderá acompanhar o próximo passo.',
            'order' => $order,
        ], 201);
    }
}
