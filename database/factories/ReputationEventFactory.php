<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ReputationEvent;
use App\Models\ServiceProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ReputationEvent>
 */
class ReputationEventFactory extends Factory
{
    protected $model = ReputationEvent::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $eventTypes = [
            'milestone_completed',
            'positive_feedback',
            'early_delivery',
            'late_delivery',
            'dispute_resolved',
        ];

        return [
            'provider_id' => ServiceProvider::factory(),
            'event_type' => fake()->randomElement($eventTypes),
            'payload' => [
                'order_id' => fake()->randomNumber(6),
                'client_rating' => fake()->numberBetween(1, 5),
                'lateness_hours' => fake()->numberBetween(0, 12),
                'amount_jpy' => fake()->numberBetween(10000, 150000),
            ],
            'fingerprint_hash' => fake()->sha256(),
        ];
    }
}
