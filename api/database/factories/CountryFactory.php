<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class CountryFactory extends Factory
{
    /**
     * @return array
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
