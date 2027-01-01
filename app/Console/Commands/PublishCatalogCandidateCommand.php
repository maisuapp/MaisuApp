<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ProviderAuditLog;
use App\Models\ServiceProvider;
use Illuminate\Console\Command;

/**
 * Human-in-the-loop publication gate for a candidate already imported from an approved source.
 */
class PublishCatalogCandidateCommand extends Command
{
    protected $signature = 'maisu:publish-candidate
        {provider_id : Internal service_providers ID}
        {category_id : Reviewed MaisuApp service category ID}
        {--confirm-relevance : Confirm this business actually offers the selected service}
        {--confirm-source-rights : Confirm the source terms permit this public business listing}';

    protected $description = 'Publish a reviewed Chugoku business candidate in the public discovery catalog';

    public function handle(): int
    {
        if (!$this->option('confirm-relevance') || !$this->option('confirm-source-rights')) {
            $this->error('Publication blocked. Both --confirm-relevance and --confirm-source-rights are required.');
            return self::FAILURE;
        }

        $provider = ServiceProvider::query()->find((int) $this->argument('provider_id'));
        if (!$provider) {
            $this->error('Candidate not found.');
            return self::FAILURE;
        }

        if ($provider->status === 'opted_out' || $provider->claim_status === 'disputed') {
            $this->error('Opted-out or disputed profiles cannot be published.');
            return self::FAILURE;
        }

        if (!in_array($provider->prefecture_code, ['31', '32', '33', '34', '35'], true)
            || empty($provider->business_name)
            || empty($provider->source_name)
            || empty($provider->source_license_code)) {
            $this->error('Candidate is missing required Chugoku location, business name or source provenance.');
            return self::FAILURE;
        }

        $before = $provider->toArray();
        $provider->category_id = (int) $this->argument('category_id');
        $provider->catalog_status = 'published';
        $provider->status = 'active';
        $provider->public_listing_approved_at = now();
        $provider->save();

        ProviderAuditLog::record(
            $provider->id,
            'catalog_publication_approved',
            $before,
            $provider->fresh()->toArray(),
            'admin_review'
        );

        $this->info('Candidate published. Claim and verification labels remain unchanged.');
        return self::SUCCESS;
    }
}
