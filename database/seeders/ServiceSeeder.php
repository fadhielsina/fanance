<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    /**
     * Seed the master services.
     */
    public function run(): void
    {
        $serviceNames = ['Paylater', 'Tunai'];

        foreach ($serviceNames as $serviceName) {
            Service::firstOrCreate(['name' => $serviceName]);
        }
    }
}
