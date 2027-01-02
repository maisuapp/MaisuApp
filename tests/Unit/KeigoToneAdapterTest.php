<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\KeigoToneAdapter;
use App\Services\LLMEnrichmentService;
use PHPUnit\Framework\TestCase;

class KeigoToneAdapterTest extends TestCase
{
    private KeigoToneAdapter $adapter;

    protected function setUp(): void
    {
        parent::setUp();

        // Mock LLM service
        $mockLlm = $this->createMock(LLMEnrichmentService::class);
        $mockLlm->method('extractStructuredData')
            ->willReturnCallback(function (string $content, string $context) {
                if (str_contains($context, 'Contexto da conversa: dispute')) {
                    return [
                        'suggested' => '恐れ入りますが、納品内容について再度ご確認いただけますと幸いでございます。',
                        'explanation' => 'Tom diplomático conciliatório para desescalar tensão conforme etiqueta japonesa.',
                    ];
                }

                return [
                    'suggested' => "お世話になっております。見積もりについてご連絡いたしました。ご確認のほどよろしくお願い申し上げます。",
                    'explanation' => 'Tom elevado para Teineigo com saudações formais para contato inicial.',
                ];
            });

        $this->adapter = new KeigoToneAdapter($mockLlm);
    }

    /**
     * Test Keigo tone adaptation for informal foreign initial inquiry.
     */
    public function test_adapts_informal_message_to_polite_teineigo(): void
    {
        $rawMessage = "Hey, how much for aircon cleaning in Nagoya next week?";
        $result = $this->adapter->adaptTone(
            inputText: $rawMessage,
            senderRole: 'foreigner',
            receiverRole: 'provider',
            context: 'initial_contact'
        );

        $this->assertEquals($rawMessage, $result['original']);
        $this->assertNotEmpty($result['suggested']);
        $this->assertStringContainsString('お世話になっております', $result['suggested']);
        $this->assertStringContainsString('よろしくお願い申し上げます', $result['suggested']);
        $this->assertNotEmpty($result['explanation']);
    }

    /**
     * Test diplomatic de-escalation tone adaptation for dispute context.
     */
    public function test_adapts_dispute_message_with_diplomatic_phrasing(): void
    {
        $disputeMessage = "You did not finish the job properly, refund my money now!";
        $result = $this->adapter->adaptTone(
            inputText: $disputeMessage,
            senderRole: 'japanese_local',
            receiverRole: 'provider',
            context: 'dispute'
        );

        $this->assertEquals($disputeMessage, $result['original']);
        $this->assertStringContainsString('恐れ入りますが', $result['suggested']);
        $this->assertStringContainsString('ご確認いただけますと幸い', $result['suggested']);
        $this->assertStringContainsString('diplomático', strtolower($result['explanation']));
    }
}
