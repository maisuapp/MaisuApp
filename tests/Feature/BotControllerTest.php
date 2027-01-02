<?php

namespace Tests\Feature;

use Tests\TestCase;

class BotControllerTest extends TestCase
{
    public function test_message_endpoint_returns_safe_fallback_without_gemini_key(): void
    {
        config([
            'services.gemini.api_key' => null,
            'services.google_translate.key' => null,
        ]);

        $this->postJson('/api/bot/message', [
            'message' => 'Preciso de um eletricista em Izumo.',
            'target_lang' => 'pt',
        ])->assertOk()
          ->assertJsonPath('mode', 'fallback')
          ->assertJsonStructure(['reply', 'translation', 'conversation_id', 'mode']);
    }

    public function test_message_endpoint_rejects_unsupported_target_language(): void
    {
        $this->postJson('/api/bot/message', [
            'message' => 'Hello',
            'target_lang' => 'xx',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['target_lang']);
    }

    public function test_guest_order_confirmation_requires_contact_details(): void
    {
        $this->postJson('/api/bot/orders/confirm', [
            'service_category' => 'Cleaning',
            'description' => 'Limpeza de apartamento em Izumo.',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['guest_name', 'guest_contact']);
    }
}
