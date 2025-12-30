<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\PaymentMethod;
use App\Models\Customer;

class PaymentAndCustomerSeeder extends Seeder
{
    public function run(): void
    {
        // Seeder untuk metode pembayaran
        $methods = [
            ['name' => 'Cash', 'description' => 'Pembayaran tunai'],
            ['name' => 'E-Wallet', 'description' => 'Saldo member atau dompet digital'],
            ['name' => 'Bank Transfer', 'description' => 'Transfer melalui rekening'],
        ];

        foreach ($methods as $method) {
            PaymentMethod::create($method);
        }

        // Seeder untuk customer
        Customer::factory()->count(5)->create([
            'balance' => 100000, // saldo awal 100 ribu
        ]);
    }
}
