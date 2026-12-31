<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ServiceProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RecalculateReputationFingerprintJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 30;

    public function __construct(public int $providerId) {}

    /**
     * Execute the fingerprint recalculation.
     */
    public function handle(): void
    {
        $provider = ServiceProvider::find($this->providerId);
        if (!$provider) {
            return;
        }

        $sealedHash = $provider->recalculateCredibilityFingerprint(true);

        Log::info("Credibility Fingerprint sealed for Provider #{$provider->id}: {$sealedHash}");
    }
}
