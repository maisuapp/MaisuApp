<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_providers', function (Blueprint $table) {
            $table->string('corporate_number', 13)->nullable()->index()->after('business_name');
            $table->enum('catalog_status', ['candidate', 'published', 'hidden'])
                ->default('candidate')->index()->after('claim_status');
            $table->string('source_license_code', 80)->nullable()->after('source_name');
            $table->text('source_terms_url')->nullable()->after('source_license_code');
            $table->text('source_record_url')->nullable()->after('source_terms_url');
            $table->timestamp('source_collected_at')->nullable()->after('source_record_url');
            $table->timestamp('public_listing_approved_at')->nullable()->after('source_collected_at');
        });
    }

    public function down(): void
    {
        Schema::table('service_providers', function (Blueprint $table) {
            $table->dropColumn([
                'corporate_number',
                'catalog_status',
                'source_license_code',
                'source_terms_url',
                'source_record_url',
                'source_collected_at',
                'public_listing_approved_at',
            ]);
        });
    }
};
