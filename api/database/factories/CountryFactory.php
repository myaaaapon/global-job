<?php

namespace Database\Factories;

use App\Models\Country;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Country>
 */
class CountryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition()
    {
        return [
            /** ISO 3166-1 で利用者定義とされる範囲を使い、実在の国のコードと重ならないようにする */
            'code' => $this->faker->unique()->regexify('X[A-Z]'),
            'name' => $this->faker->unique()->country(),
        ];
    }
}
