<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Database\Seeder;

class QaDataSeeder extends Seeder
{
    /**
     * Datos de prueba locales para QA: negocio tipo tienda con productos y un cliente.
     */
    public function run(): void
    {
        $business = Business::firstOrCreate(
            ['name' => 'Tienda QA (pruebas)'],
            ['type' => 'tienda'],
        );

        $user = User::firstOrCreate(
            ['email' => 'qa@tienda.test'],
            [
                'business_id' => $business->id,
                'name' => 'QA Admin',
                'password' => bcrypt('password123'),
                'role' => 'admin',
                'email_verified_at' => now(),
            ],
        );

        $products = [
            ['name' => 'Gaseosa 350ml', 'price' => 3500, 'stock' => 50, 'min_stock' => 5],
            ['name' => 'Empanada de pollo', 'price' => 2800, 'stock' => 30, 'min_stock' => 5],
            ['name' => 'Cuaderno 100 hojas', 'price' => 6000, 'stock' => 20, 'min_stock' => 5],
        ];

        foreach ($products as $data) {
            Product::firstOrCreate(
                ['business_id' => $business->id, 'name' => $data['name']],
                $data,
            );
        }

        Customer::firstOrCreate(
            ['business_id' => $business->id, 'name' => 'Cliente QA'],
            ['phone' => '3000000000'],
        );

        $this->command?->info(sprintf(
            'QA listo: business=%d user=%d products=%d customers=%d | totals: sales=%d sale_items=%d',
            $business->id,
            $user->id,
            Product::where('business_id', $business->id)->count(),
            Customer::where('business_id', $business->id)->count(),
            Sale::count(),
            SaleItem::count(),
        ));
    }
}
