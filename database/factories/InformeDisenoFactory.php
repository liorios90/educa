<?php

namespace Database\Factories;

use App\Enums\BaseInforme;
use App\Models\Establecimiento;
use App\Models\InformeDiseno;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InformeDiseno>
 */
class InformeDisenoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'establecimiento_id' => Establecimiento::factory(),
            'user_id' => User::factory(),
            'nombre' => fake()->unique()->words(3, true),
            'base' => BaseInforme::LibretaParcial,
            'bloques' => [],
        ];
    }
}
