<?php

namespace Database\Factories;

use App\Models\Trip;
use App\Models\TripExpense;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TripExpense>
 */
class TripExpenseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $amountCents = fake()->numberBetween(100, 50_000);

        return [
            'trip_id' => Trip::factory(),
            'description' => fake()->randomElement(['Almoço', 'Transporte', 'Hospedagem', 'Passeio']),
            'amount_cents' => $amountCents,
            'is_equal_split' => true,
            'user_share_cents' => intdiv($amountCents + 1, 2),
        ];
    }

    public function forTrip(Trip $trip): static
    {
        return $this->state(['trip_id' => $trip->getKey()]);
    }
}
