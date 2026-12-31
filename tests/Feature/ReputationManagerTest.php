<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ReputationEvent;
use App\Models\ServiceProvider;
use App\Services\ReputationManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReputationManagerTest extends TestCase
{
    /**
     * Test successful milestone with 5-star rating elevates score.
     */
    public function test_positive_milestone_increases_reputation_score(): void
    {
        $manager = new ReputationManager();

        $provider = new ServiceProvider([
            'identity_hash' => hash('sha256', 'test_provider_1'),
            'business_name' => 'Tanaka Electric Tokyo',
            'prefecture_code' => '13',
            'reputation_score' => 60.0,
        ]);
        $provider->id = 101;
        $provider->exists = true;

        $outcomeData = [
            'status' => 'completed',
            'client_rating' => 5,
            'lateness_hours' => 0,
        ];

        $manager->processTransactionOutcome($provider, $outcomeData);

        $this->assertEquals(70.0, $provider->reputation_score);
        $this->assertNull($provider->cooling_period_until);
        $this->assertNotEmpty($provider->credibility_fingerprint);
    }

    /**
     * Test late delivery and dispute sanctions trigger Reputation Escrow cooling period.
     */
    public function test_dispute_and_lateness_trigger_cooling_period(): void
    {
        $manager = new ReputationManager();

        $provider = new ServiceProvider([
            'identity_hash' => hash('sha256', 'test_provider_2'),
            'business_name' => 'Fast Move Cleaners',
            'prefecture_code' => '23',
            'reputation_score' => 50.0,
        ]);
        $provider->id = 102;
        $provider->exists = true;

        // Severe dispute outcome: -20 dispute, -5 lateness, -10 low rating => drops from 50 to 15
        $outcomeData = [
            'status' => 'disputed',
            'client_rating' => 1,
            'lateness_hours' => 48,
            'dispute_fault' => true,
        ];

        $manager->processTransactionOutcome($provider, $outcomeData);

        $this->assertEquals(15.0, $provider->reputation_score);
        $this->assertNotNull($provider->cooling_period_until);
        $this->assertTrue($provider->cooling_period_until->isFuture());
        // Since score < 30, penalty should be 30 days
        $this->assertGreaterThan(25, now()->diffInDays($provider->cooling_period_until));
    }
}
