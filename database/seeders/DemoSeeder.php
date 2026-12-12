<?php

namespace Database\Seeders;

use App\Enums\MovementType;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * Datos de demostración: una distribuidora ficticia de ferretería con 6 meses
 * de ventas, compras y cobranza, generados con los mismos servicios que usa la app
 * (así el kardex y los saldos cuadran).
 */
class DemoSeeder extends Seeder
{
    private const CATALOG = [
        'Herramienta manual' => [
            ['HER-001', 'Martillo de uña 16 oz', '27111602', 'H87', 189],
            ['HER-002', 'Juego de desarmadores 6 pzas', '27111701', 'H87', 245],
            ['HER-003', 'Pinza de electricista 8"', '27112100', 'H87', 210],
            ['HER-004', 'Flexómetro 5 m', '27111801', 'H87', 98],
            ['HER-005', 'Llave ajustable 10"', '27112000', 'H87', 175],
        ],
        'Herramienta eléctrica' => [
            ['ELE-001', 'Taladro percutor 1/2" 650 W', '27112700', 'H87', 1290],
            ['ELE-002', 'Esmeriladora angular 4 1/2"', '27112700', 'H87', 1150],
            ['ELE-003', 'Juego de brocas para concreto 5 pzas', '27112800', 'H87', 165],
        ],
        'Material eléctrico' => [
            ['MAT-001', 'Cable THW calibre 12 (rollo 100 m)', '26121600', 'H87', 1380],
            ['MAT-002', 'Foco LED 9 W luz blanca', '39101600', 'H87', 39],
            ['MAT-003', 'Apagador sencillo', '39121400', 'H87', 32],
            ['MAT-004', 'Contacto dúplex polarizado', '39121400', 'H87', 45],
            ['MAT-005', 'Cinta de aislar 19 mm', '31201500', 'H87', 22],
        ],
        'Tornillería' => [
            ['TOR-001', 'Tornillo para madera 1" (caja 100)', '31161500', 'XBX', 85],
            ['TOR-002', 'Taquete plástico 1/4" (caja 100)', '31162000', 'XBX', 55],
            ['TOR-003', 'Clavo estándar 2 1/2" (kg)', '31162100', 'KGM', 48],
        ],
        'Pintura' => [
            ['PIN-001', 'Pintura vinílica blanca 19 L', '31211500', 'H87', 1450],
            ['PIN-002', 'Esmalte negro brillante 1 L', '31211500', 'LTR', 165],
            ['PIN-003', 'Brocha de cerda 3"', '31211900', 'H87', 42],
            ['PIN-004', 'Rodillo de felpa 9"', '31211900', 'H87', 78],
            ['PIN-005', 'Thinner estándar 1 L', '12191500', 'LTR', 55],
        ],
        'Seguridad industrial' => [
            ['SEG-001', 'Guantes de carnaza (par)', '46181500', 'H87', 69],
            ['SEG-002', 'Lentes de seguridad claros', '46181800', 'H87', 45],
            ['SEG-003', 'Casco de seguridad tipo I', '46181700', 'H87', 135],
        ],
    ];

    private const CUSTOMERS = [
        ['Público en general', 'XAXX010101000', '616', 'S01', '44100', 0],
        ['Constructora Tapatía del Bajío SA de CV', 'CTB150312KJ4', '601', 'G03', '44600', 30],
        ['Mantenimiento Industrial Zapopan SA de CV', 'MIZ180705AB1', '601', 'G01', '45130', 30],
        ['Remodelaciones Arcos SC', 'RAR200118QW8', '601', 'G03', '44130', 15],
        ['Ferretería La Paloma SA de CV', 'FPA110920LM3', '601', 'G01', '45500', 45],
        ['Instalaciones Eléctricas del Valle SA de CV', 'IEV170224TT7', '601', 'G01', '45640', 30],
        ['María Fernanda López Ruiz', 'LORM900514HD2', '612', 'G03', '44270', 0],
        ['José Luis Hernández Castro', 'HECJ850823P41', '626', 'G03', '45050', 0],
        ['Pinturas y Acabados Chapala SA de CV', 'PAC190601RX9', '601', 'G01', '45900', 30],
        ['Escuela Técnica Industrial Tlaquepaque AC', 'ETI050915GH6', '603', 'G03', '45500', 15],
    ];

    public function run(): void
    {
        mt_srand(2026);

        $inventory = app(InventoryService::class);
        $sales = app(SaleService::class);

        $admin = $this->user('Administrador Demo', 'admin@minierp.test', 'admin');
        $seller = $this->user('Valeria Vendedora', 'vendedor@minierp.test', 'vendedor');
        $warehouse = $this->user('Alberto Almacén', 'almacen@minierp.test', 'almacen');

        $start = now()->subMonths(6)->startOfMonth();

        // Catálogo + inventario inicial
        $products = collect();
        foreach (self::CATALOG as $categoryName => $rows) {
            $category = Category::firstOrCreate(['name' => $categoryName]);

            foreach ($rows as [$sku, $name, $satKey, $unit, $price]) {
                $product = Product::create([
                    'category_id' => $category->id,
                    'sku' => $sku,
                    'name' => $name,
                    'sat_product_key' => $satKey,
                    'sat_unit_key' => $unit,
                    'price' => $price,
                    'cost' => round($price * (mt_rand(55, 68) / 100), 2),
                    'min_stock' => $price > 1000 ? 3 : ($price > 150 ? 8 : 25),
                ]);

                $initial = $price > 1000 ? mt_rand(6, 12) : ($price > 150 ? mt_rand(20, 40) : mt_rand(80, 150));
                $inventory->move($product, MovementType::Entrada, $initial, 'Inventario inicial', $warehouse,
                    unitCost: (float) $product->cost, at: $start->copy()->subDay()->setTime(9, 0));
                $products->push($product->fresh());
            }
        }

        $customers = collect(self::CUSTOMERS)->map(fn ($c) => Customer::create([
            'name' => $c[0], 'rfc' => $c[1], 'tax_regime' => $c[2], 'cfdi_use' => $c[3],
            'zip_code' => $c[4], 'credit_days' => $c[5],
            'email' => $c[1] === Customer::RFC_PUBLICO_GENERAL ? null : 'compras@'.strtolower(substr($c[1], 0, 4)).'.example.com',
        ]));

        // ~6 meses de ventas
        $date = $start->copy();
        while ($date->lte(today())) {
            if (! $date->isSunday() && mt_rand(1, 100) <= 55) {
                $this->createSale($date->copy()->setTime(mt_rand(9, 18), mt_rand(0, 59)), $customers, $products, $inventory, $sales, mt_rand(0, 1) ? $seller : $admin, $warehouse);
            }
            $date->addDay();
        }

        // Un par de cotizaciones en borrador y una venta cancelada para ver todos los estados
        foreach ([2, 1] as $daysAgo) {
            $sales->saveDraft(null, ['customer_id' => $customers[mt_rand(1, 5)]->id, 'issued_at' => today()->subDays($daysAgo)->toDateString(), 'notes' => 'Cotización solicitada por correo'],
                $this->randomItems($products, 2), $seller);
        }
        $toCancel = $sales->saveDraft(null, ['customer_id' => $customers[3]->id, 'issued_at' => today()->subDays(5)->toDateString()], $this->randomItems($products, 1), $seller);
        $sales->confirm($toCancel, $seller);
        $sales->cancel($toCancel, $admin);

        // Algunos productos en stock bajo para que el dashboard tenga alertas
        foreach (['ELE-001', 'MAT-005', 'PIN-001', 'SEG-003'] as $sku) {
            $product = Product::where('sku', $sku)->first();
            $target = max(0, $product->min_stock - mt_rand(1, 3));
            if ($product->stock > $target) {
                $inventory->adjustTo($product, $target, 'Conteo físico mensual', $warehouse);
            }
        }
    }

    private function createSale(Carbon $at, $customers, $products, InventoryService $inventory, SaleService $service, User $seller, User $warehouse): void
    {
        // 40% de las ventas son de mostrador (público en general)
        $customer = mt_rand(1, 100) <= 40 ? $customers[0] : $customers[mt_rand(1, $customers->count() - 1)];
        $isCompany = $customer->tax_regime === '601';
        $items = $this->randomItems($products, mt_rand(1, $isCompany ? 4 : 2), $isCompany ? 8 : 2);

        // Reabastece antes de vender si no alcanza (simula compras a proveedor)
        foreach ($items as $item) {
            $product = Product::find($item['product_id']);
            if ($product->stock < $item['quantity'] + $product->min_stock) {
                $qty = max($item['quantity'] * 3, $product->min_stock * 4);
                $inventory->move($product, MovementType::Entrada, $qty, 'Compra a proveedor', $warehouse,
                    unitCost: round((float) $product->cost * (mt_rand(97, 106) / 100), 2), at: $at->copy()->subDay()->setTime(8, 30));
            }
        }

        $sale = $service->saveDraft(null, [
            'customer_id' => $customer->id,
            'issued_at' => $at->toDateString(),
        ], $items, $seller);
        $sale = $service->confirm($sale, $seller, $at);
        $sale->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();

        // Cobranza: contado se paga al momento; crédito depende de qué tan vieja es la venta
        $total = (float) $sale->total;
        if ($customer->credit_days === 0) {
            $service->registerPayment($sale, $total, mt_rand(0, 1) ? '01' : '04', $at, null, $seller);
        } else {
            $age = (int) $at->diffInDays(now());
            $roll = mt_rand(1, 100);
            if ($age > $customer->credit_days + 20 && $roll <= 85) {
                $service->registerPayment($sale, $total, '03', $at->copy()->addDays(mt_rand(5, $customer->credit_days + 10)), 'SPEI '.mt_rand(100000, 999999), $seller);
            } elseif ($age > 10 && $roll <= 50) {
                $service->registerPayment($sale, round($total * 0.5, 2), '03', $at->copy()->addDays(mt_rand(3, 10)), 'Anticipo SPEI '.mt_rand(100000, 999999), $seller);
            }
        }
    }

    private function randomItems($products, int $count, int $maxQty = 2): array
    {
        return $products->random($count)->map(fn (Product $p) => [
            'product_id' => $p->id,
            'quantity' => (float) $p->price > 1000 ? 1 : mt_rand(1, $maxQty * ((float) $p->price < 100 ? 3 : 1)),
            'unit_price' => (float) $p->price,
        ])->values()->all();
    }

    private function user(string $name, string $email, string $role): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password'),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->assignRole($role);

        return $user;
    }
}
