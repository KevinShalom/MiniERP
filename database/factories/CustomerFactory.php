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
            // RFC con fecha válida y homoclave, para que el XML pase el patrón del XSD.
            'rfc' => strtoupper(fake()->lexify('???')).sprintf('%02d%02d%02d', fake()->numberBetween(0, 99), fake()->numberBetween(1, 12), fake()->numberBetween(1, 28)).strtoupper(fake()->bothify('?#')).fake()->randomDigit(),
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
