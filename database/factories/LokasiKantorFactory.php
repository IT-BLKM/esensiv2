<?php

namespace Database\Factories;

use App\Models\LokasiKantor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LokasiKantor>
 */
class LokasiKantorFactory extends Factory
{
    protected $model = LokasiKantor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => 'Kantor '.fake()->city(),
            'latitude' => (string) config('presensi.latitude'),
            'longitude' => (string) config('presensi.longitude'),
            'radius' => (int) config('presensi.radius'),
        ];
    }
}
