<?php

namespace Database\Factories;

use App\Models\Postulacion;
use App\Models\PostulacionVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PostulacionVersion>
 */
class PostulacionVersionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'postulacion_id' => Postulacion::factory(),
            'numero_version' => 1,
            'informacion' => ['texto' => fake()->sentence()],
            'documentos' => [],
            'enviado_por' => User::factory(),
            'enviado_en' => now(),
        ];
    }
}
