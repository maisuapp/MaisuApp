<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Table for MaisuApp's proactive "Gap-Analyzer" intelligence engine.
     * Tracks regional supply vs. demand discrepancies across Japanese prefectures.
     */
    public function up(): void
    {
        Schema::create('market_gap_insights', function (Blueprint $table) {
            $table->id();

            $table->unsignedInteger('category_id')->nullable()->index()->comment('Service Category ID');
            $table->string('prefecture_code', 10)->index()->comment('Canonical Japanese Prefecture Code (01..47)');

            $table->enum('demand_trend', ['rising', 'stable', 'falling'])->default('stable')->index();
            $table->json('skill_gap')->nullable()->comment('High-demand keywords vs scarce local skill supply');

            $table->text('recommendation_text_en')->comment('Actionable guidance for professionals in English');
            $table->text('recommendation_text_ja')->comment('Actionable guidance for professionals in Japanese');

            $table->timestamp('generated_at')->index()->comment('Date and time when the analysis was executed');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('market_gap_insights');
    }
};
