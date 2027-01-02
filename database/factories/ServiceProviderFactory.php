<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ServiceProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ServiceProvider>
 */
class ServiceProviderFactory extends Factory
{
    protected $model = ServiceProvider::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $businessNames = [
            'Sato Soluções Elétricas',
            'Yamada Reformas & Construção',
            'Kanto Clean Service',
            'Nagoya Aircon Express',
            'Tokyo English & IT Consult',
            'Osaka Quick Plumbing',
            'Fukuoka Multilingual Relocation',
        ];

        $prefectureCodes = ['13', '23', '27', '01', '14', '11', '40'];
        $culturalTagsPool = [
            ['high_formality', 'keigo_advanced', 'punctual_precision'],
            ['foreigner_friendly', 'startup_agile', 'cost_conscious'],
            ['technical_deep_dive', 'high_formality', 'punctual_precision'],
            ['foreigner_friendly', 'keigo_advanced'],
        ];

        $phone = '+81' . (string) fake()->numberBetween(7000000000, 9099999999);
        $name = fake()->name();
        $business = fake()->randomElement($businessNames);
        $pref = fake()->randomElement($prefectureCodes);

        return [
            'identity_hash' => ServiceProvider::calculateIdentityHash($name, $phone, $pref, $business),
            'user_id' => null,
            'name' => $name,
            'business_name' => $business,
            'category_id' => fake()->numberBetween(1, 10),
            'prefecture_code' => $pref,
            'city' => fake()->city(),
            'address' => fake()->streetAddress(),
            'contact_phone' => $phone,
            'contact_email' => fake()->safeEmail(),
            'website' => fake()->url(),
            'social_links' => ['https://twitter.com/' . fake()->userName()],
            'rating_avg' => fake()->randomFloat(2, 3.5, 5.0),
            'reviews_count' => fake()->numberBetween(5, 120),
            'source_name' => fake()->randomElement(['apify_gmaps', 'browse_ai', 'native_crawler', 'manual']),
            'source_ref_id' => fake()->uuid(),
            'source_metadata' => ['batch_id' => fake()->randomNumber(5)],
            'claim_status' => 'unclaimed',
            'verification_level' => 'scraped_only',
            'quality_score' => fake()->numberBetween(60, 100),
            'reputation_score' => fake()->randomFloat(2, 40.0, 98.0),
            'cultural_tags' => fake()->randomElement($culturalTagsPool),
            'cultural_embedding' => array_map(fn () => fake()->randomFloat(4, -1, 1), range(1, 10)),
            'ai_profile_summary_en' => 'Reliable professional delivering certified services with verified punctuality across Japan.',
            'ai_profile_summary_ja' => '日本国内で迅速かつ誠実なサービスを提供する認定プロフェッショナルです。',
            'status' => 'active',
            'last_verified_at' => now(),
        ];
    }

    /**
     * State: High trust provider.
     */
    public function highTrust(): static
    {
        return $this->state(fn (array $attributes) => [
            'reputation_score' => 95.0,
            'verification_level' => 'verified_identity',
            'claim_status' => 'claimed',
            'cooling_period_until' => null,
        ]);
    }

    /**
     * State: Provider in cooling period penalty.
     */
    public function inCoolingPeriod(): static
    {
        return $this->state(fn (array $attributes) => [
            'reputation_score' => 25.0,
            'cooling_period_until' => now()->addDays(14),
        ]);
    }
}
