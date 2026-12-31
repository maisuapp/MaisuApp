<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ProviderAuditLog;
use App\Models\ReputationEvent;
use App\Models\ServiceProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class ReputationManager
{
    /**
     * Process transaction milestone / escrow outcome and recalculate dynamic reputation score,
     * cooling periods, and cryptographic credibility fingerprint.
     *
     * @param ServiceProvider $provider
     * @param array<string, mixed> $outcomeData
     * @return void
     */
    public function processTransactionOutcome(ServiceProvider $provider, array $outcomeData): void
    {
        $currentScore = (float) ($provider->reputation_score > 0.0 ? $provider->reputation_score : 50.0);
        $scoreDelta = 0.0;
        $eventType = 'milestone_completed';

        $clientRating = isset($outcomeData['client_rating']) ? (int) $outcomeData['client_rating'] : null;
        $latenessHours = isset($outcomeData['lateness_hours']) ? (int) $outcomeData['lateness_hours'] : 0;
        $disputeFault = (bool) ($outcomeData['dispute_fault'] ?? false);
        $earlyDelivery = (bool) ($outcomeData['early_delivery'] ?? false);

        // 1. Rating Incentives
        if ($clientRating === 5) {
            $scoreDelta += 10.0;
            $eventType = 'positive_feedback';
        } elseif ($clientRating === 4) {
            $scoreDelta += 5.0;
            $eventType = 'positive_feedback';
        } elseif ($clientRating !== null && $clientRating <= 2) {
            $scoreDelta -= 10.0;
            $eventType = 'negative_feedback';
        }

        // 2. Timeliness Penalties & Rewards
        if ($latenessHours > 24) {
            $scoreDelta -= 5.0;
            $eventType = 'late_delivery';
        } elseif ($earlyDelivery) {
            $scoreDelta += 3.0;
            $eventType = 'early_delivery';
        }

        // 3. Dispute Sanctions
        if ($disputeFault) {
            $scoreDelta -= 20.0;
            $eventType = 'dispute_resolved';
        }

        // Compute and clamp dynamic score (0.00 to 100.00)
        $newScore = max(0.00, min(100.00, $currentScore + $scoreDelta));
        $provider->reputation_score = $newScore;

        // 4. Reputation Escrow Cooling Period Rules
        if ($newScore < 30.00) {
            // Severe penalty: 30 days cooling period
            $provider->cooling_period_until = Carbon::now()->addDays(30);
            Log::warning("Provider #{$provider->id} placed in 30-day cooling period (score: {$newScore})");
        } elseif ($newScore < 50.00) {
            // Moderate penalty: 7 days cooling period
            $provider->cooling_period_until = Carbon::now()->addDays(7);
            Log::warning("Provider #{$provider->id} placed in 7-day cooling period (score: {$newScore})");
        }

        $provider->saveQuietly();

        // 5. Create immutable ledger event
        $previousFingerprint = (string) $provider->credibility_fingerprint;
        $eventPayload = array_merge($outcomeData, [
            'score_before' => $currentScore,
            'score_after' => $newScore,
            'score_delta' => $scoreDelta,
            'timestamp' => Carbon::now()->toIso8601String(),
        ]);

        $eventFingerprint = hash('sha256', "{$previousFingerprint}|{$provider->id}|{$eventType}|" . json_encode($eventPayload));

        ReputationEvent::create([
            'provider_id' => $provider->id,
            'event_type' => $eventType,
            'payload' => $eventPayload,
            'fingerprint_hash' => $eventFingerprint,
        ]);

        // 6. Recalculate rolling cumulative credibility fingerprint
        $provider->recalculateCredibilityFingerprint(true);

        // 7. Audit log for APPI and platform transparency
        ProviderAuditLog::record(
            $provider->id,
            "reputation_{$eventType}",
            ['reputation_score' => $currentScore],
            ['reputation_score' => $newScore, 'cooling_period_until' => $provider->cooling_period_until],
            'reputation_engine'
        );
    }
}
