<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;

class QaSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DatabaseSeeder::class);

        User::create([
            'name' => 'QA Administrator',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => 'admin',
            'is_primary_admin' => true,
        ]);

        Product::create([
            'name' => 'QA Sandbox Product',
            'slug' => 'qa-sandbox',
            'description' => 'Inactive product for eligibility and filtering checks',
            'status' => 'inactive',
            'default_commission_type' => 'fixed',
            'default_commission_rate' => 500,
        ]);
    }
}
