<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ProviderIntelligenceService;
use PHPUnit\Framework\TestCase;

class ProviderIntelligenceServiceTest extends TestCase
{
    private ProviderIntelligenceService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ProviderIntelligenceService();
    }

    /**
     * Test Japanese phone number normalization across domestic, mobile, toll-free, and E.164 formats.
     */
    public function test_normalizes_japanese_phone_numbers_to_e164(): void
    {
        // Domestic Mobile (090 / 080 / 070)
        $this->assertEquals('+819012345678', $this->service->normalizePhoneNumber('090-1234-5678'));
        $this->assertEquals('+818099887766', $this->service->normalizePhoneNumber('080 9988 7766'));
        $this->assertEquals('+817011223344', $this->service->normalizePhoneNumber('(070) 1122-3344'));

        // Tokyo Landline (03)
        $this->assertEquals('+81312345678', $this->service->normalizePhoneNumber('03-1234-5678'));

        // Nagoya Landline (052)
        $this->assertEquals('+81521234567', $this->service->normalizePhoneNumber('052-123-4567'));

        // Already with 81 prefix
        $this->assertEquals('+819012345678', $this->service->normalizePhoneNumber('819012345678'));

        // Japanese Full-width characters (ゼンカク)
        $this->assertEquals('+819012345678', $this->service->normalizePhoneNumber('０９０ー１２３４ー５６７８'));

        // Invalid numbers return null
        $this->assertNull($this->service->normalizePhoneNumber(''));
        $this->assertNull($this->service->normalizePhoneNumber('123'));
        $this->assertNull($this->service->normalizePhoneNumber('invalid_text'));
    }

    /**
     * Test Japanese prefecture mapping across Kanji, Romaji, and ISO codes.
     */
    public function test_standardizes_japanese_prefectures_to_canonical_code(): void
    {
        // Tokyo ('13')
        $this->assertEquals('13', $this->service->standardizePrefecture('東京都'));
        $this->assertEquals('13', $this->service->standardizePrefecture('東京'));
        $this->assertEquals('13', $this->service->standardizePrefecture('Tokyo'));
        $this->assertEquals('13', $this->service->standardizePrefecture('tokyo-to'));
        $this->assertEquals('13', $this->service->standardizePrefecture('13'));

        // Aichi / Nagoya ('23')
        $this->assertEquals('23', $this->service->standardizePrefecture('愛知県'));
        $this->assertEquals('23', $this->service->standardizePrefecture('愛知'));
        $this->assertEquals('23', $this->service->standardizePrefecture('Aichi'));

        // Osaka ('27')
        $this->assertEquals('27', $this->service->standardizePrefecture('大阪府'));
        $this->assertEquals('27', $this->service->standardizePrefecture('Osaka'));

        // Hokkaido ('01')
        $this->assertEquals('01', $this->service->standardizePrefecture('北海道'));
        $this->assertEquals('01', $this->service->standardizePrefecture('Hokkaido'));

        // Okinawa ('47')
        $this->assertEquals('47', $this->service->standardizePrefecture('沖縄県'));
        $this->assertEquals('47', $this->service->standardizePrefecture('Okinawa'));

        // Unknown / Empty
        $this->assertNull($this->service->standardizePrefecture(''));
        $this->assertNull($this->service->standardizePrefecture('New York'));
    }

    /**
     * Test deterministic SHA-256 identity hash calculation.
     */
    public function test_generates_consistent_identity_hash(): void
    {
        $payload1 = [
            'name' => 'Yamada Taro',
            'contact_phone' => '+819012345678',
            'prefecture_code' => '13',
        ];

        $payload2 = [
            'name' => '  YAMADA TARO  ', // Case and whitespace insensitivity
            'contact_phone' => '+819012345678',
            'prefecture_code' => '13',
        ];

        $hash1 = $this->service->generateIdentityHash($payload1);
        $hash2 = $this->service->generateIdentityHash($payload2);

        $this->assertNotEmpty($hash1);
        $this->assertEquals(64, strlen($hash1));
        $this->assertEquals($hash1, $hash2);
    }
}
