<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'rfc' => strtoupper(fake()->bothify('???').'0'.fake()->numberBetween(10101, 91231).fake()->bothify('?#?')),
            'tax_regime' => '601',
            'zip_code' => '44100',
            'cfdi_use' => 'G03',
            'credit_days' => 0,
        ];
    }

    public function credit(int $days = 30): static
    {
        return $this->state(['credit_days' => $days]);
    }
}
