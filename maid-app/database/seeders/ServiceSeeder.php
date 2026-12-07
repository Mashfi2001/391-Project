<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    /**
     * Seed the default household chore services.
     */
    public function run(): void
    {
        $services = [
            [
                'name' => 'Floor Cleaning',
                'description' => 'Sweeping and mopping living rooms, bedrooms, and hallways.',
                'base_price' => 500.00,
            ],
            [
                'name' => 'Kitchen Cleaning',
                'description' => 'Countertops, stove, sink, and kitchen floor sanitization.',
                'base_price' => 650.00,
            ],
            [
                'name' => 'Washroom Cleaning',
                'description' => 'Deep cleaning of bathroom tiles, sink, mirror, and toilet.',
                'base_price' => 450.00,
            ],
            [
                'name' => 'Sofa & Upholstery Cleaning',
                'description' => 'Vacuuming and spot-cleaning sofas, cushions, and curtains.',
                'base_price' => 800.00,
            ],
            [
                'name' => 'Dishes & Kitchen Prep',
                'description' => 'Washing dishes, organizing utensils, and basic meal prep.',
                'base_price' => 400.00,
            ],
            [
                'name' => 'Laundry & Folding',
                'description' => 'Washing, drying, ironing, and folding clothes.',
                'base_price' => 550.00,
            ],
        ];

        foreach ($services as $service) {
            Service::firstOrCreate(
                ['name' => $service['name']],
                [
                    'description' => $service['description'],
                    'base_price' => $service['base_price'],
                ]
            );
        }
    }
}
