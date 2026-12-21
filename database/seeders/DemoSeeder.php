<?php

namespace Database\Seeders;

use App\Enums\MovementType;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Category;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CashRegisterService;
use App\Services\InventoryService;
use App\Services\PayablesService;
use App\Services\PurchaseService;
use App\Services\ReturnService;
use App\Services\SaleService;
use App\Services\TransferService;
use App\Services\TreasuryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * Datos de demostración: una distribuidora ficticia de ferretería con 6 meses
 * de ventas, compras y cobranza, generados con los mismos servicios que usa la app
 * (así el kardex y los saldos cuadran).
 */
class DemoSeeder extends Seeder
{
    /** @var array<string, BankAccount> */
    private array $bank = [];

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

    /** Proveedor ficticio por categoría: [nombre, rfc, contacto, días de entrega, días de crédito]. */
    private const SUPPLIERS = [
        'Herramienta manual' => ['Herramientas del Pacífico SA de CV', 'HPA120415RT3', 'Laura Méndez', 3, 30],
        'Herramienta eléctrica' => ['Herramientas del Pacífico SA de CV', 'HPA120415RT3', 'Laura Méndez', 3, 30],
        'Material eléctrico' => ['Eléctrica Industrial Jalisco SA de CV', 'EIJ090830KL2', 'Ricardo Salas', 2, 15],
        'Tornillería' => ['Tornillos y Sujetadores GDL SA de CV', 'TSG150210MN8', 'Ana Paula Ruiz', 1, 0],
        'Pintura' => ['Pinturas Occidente SA de CV', 'POC110505QZ1', 'Jorge Ibarra', 4, 30],
        'Seguridad industrial' => ['Seguridad Laboral MX SA de CV', 'SLM180922HB5', 'Diana Torres', 5, 15],
    ];

    /** @var array<int, Supplier> product_id => proveedor */
    private array $supplierFor = [];

    /** @var array<string, Warehouse> */
    private array $wh = [];

    private TransferService $transfers;

    public function run(): void
    {
        mt_srand(2026);

        $inventory = app(InventoryService::class);
        $sales = app(SaleService::class);
        $purchases = app(PurchaseService::class);
        $this->transfers = app(TransferService::class);

        // Tres almacenes: la bodega surte a empresas y reabastece a la sucursal y al mostrador.
        $this->wh = [
            'BOD' => Warehouse::create(['code' => 'BOD', 'name' => 'Bodega Central', 'address' => 'Av. Lázaro Cárdenas 2450, Guadalajara', 'is_default' => true]),
            'SUC' => Warehouse::create(['code' => 'SUC', 'name' => 'Sucursal Zapopan', 'address' => 'Av. Vallarta 5210, Zapopan']),
            'MOS' => Warehouse::create(['code' => 'MOS', 'name' => 'Mostrador Tlaquepaque', 'address' => 'Calle Independencia 180, Tlaquepaque']),
        ];

        $admin = $this->user('Administrador Demo', 'admin@minierp.test', 'admin');
        $seller = $this->user('Valeria Vendedora', 'vendedor@minierp.test', 'vendedor');
        $warehouse = $this->user('Alberto Almacén', 'almacen@minierp.test', 'almacen');
        $cashier = $this->user('Carlos Cajero', 'cajero@minierp.test', 'cajero');
        $cashier->warehouses()->attach($this->wh['MOS']);
        $finance = $this->user('Fernanda Finanzas', 'finanzas@minierp.test', 'finanzas');
        $this->user('Gerardo Gerente', 'gerente@minierp.test', 'gerente');
        // Varios roles a la vez: vende y además cobra en caja, solo en su sucursal.
        $branch = $this->user('Sofía Supervisora', 'sucursal@minierp.test', 'vendedor');
        $branch->assignRole('cajero');
        $branch->warehouses()->attach($this->wh['SUC']);

        $start = now()->subMonths(6)->startOfMonth();

        // Catálogo + inventario inicial
        $products = collect();
        foreach (self::CATALOG as $categoryName => $rows) {
            $category = Category::firstOrCreate(['name' => $categoryName]);
            [$supName, $supRfc, $contact, $lead, $credit] = self::SUPPLIERS[$categoryName];
            $supplier = Supplier::firstOrCreate(['rfc' => $supRfc], [
                'name' => $supName, 'contact_name' => $contact, 'lead_time_days' => $lead, 'payment_days' => $credit,
                'email' => 'ventas@'.strtolower(substr($supRfc, 0, 3)).'.example.com', 'phone' => '33 '.mt_rand(1000, 9999).' '.mt_rand(1000, 9999),
            ]);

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
                $split = ['BOD' => (int) ceil($initial * 0.65), 'SUC' => (int) floor($initial * 0.2), 'MOS' => (int) floor($initial * 0.15)];
                foreach ($split as $code => $qty) {
                    if ($qty > 0) {
                        $inventory->move($product, MovementType::Entrada, $qty, 'Inventario inicial', $warehouse,
                            unitCost: (float) $product->cost, at: $start->copy()->subDay()->setTime(9, 0), warehouse: $this->wh[$code]);
                    }
                }

                // Ubicación en bodega y mínimos más bajos en los puntos de venta
                $aisle = array_search($categoryName, array_keys(self::CATALOG), true) + 1;
                ProductStock::where('product_id', $product->id)->where('warehouse_id', $this->wh['BOD']->id)
                    ->update(['location' => 'Pasillo '.$aisle.' · Anaquel '.chr(64 + mt_rand(1, 5))]);
                ProductStock::where('product_id', $product->id)->whereIn('warehouse_id', [$this->wh['SUC']->id, $this->wh['MOS']->id])
                    ->update(['min_stock' => max(1, (int) ceil($product->min_stock / 3)), 'location' => 'Exhibidor '.$aisle]);
                $products->push($product->fresh());
                $this->supplierFor[$product->id] = $supplier;
            }
        }

        $customers = collect(self::CUSTOMERS)->map(fn ($c) => Customer::create([
            'name' => $c[0], 'rfc' => $c[1], 'tax_regime' => $c[2], 'cfdi_use' => $c[3],
            'zip_code' => $c[4], 'credit_days' => $c[5],
            'email' => $c[1] === Customer::RFC_PUBLICO_GENERAL ? null : 'compras@'.strtolower(substr($c[1], 0, 4)).'.example.com',
        ]));

        $this->createPriceLists($customers, $products);
        $this->bank = [
            'caja' => BankAccount::create(['name' => 'Caja general', 'type' => 'caja', 'opening_balance' => 5000, 'is_default' => true]),
            'bbva' => BankAccount::create(['name' => 'BBVA Empresas', 'type' => 'banco', 'bank' => 'BBVA', 'last4' => '4821', 'opening_balance' => 185000, 'is_default' => true]),
            'banorte' => BankAccount::create(['name' => 'Banorte Nómina', 'type' => 'banco', 'bank' => 'Banorte', 'last4' => '1093', 'opening_balance' => 12000]),
        ];

        // ~6 meses de ventas
        $date = $start->copy();
        while ($date->lte(today())) {
            $this->treasuryDay($date->copy(), $finance);

            // Reabasto quincenal: lo que esté por debajo de 3 veces el mínimo se pide a su proveedor
            if (in_array($date->day, [1, 16], true) && $date->lt(today()->subDays(7))) {
                $this->replenish($date->copy()->setTime(9, 0), $purchases, $warehouse);
            }

            // Cada lunes la bodega reabastece a la sucursal y al mostrador
            if ($date->isMonday() && $date->lt(today()->subDays(3))) {
                foreach (['SUC', 'MOS'] as $code) {
                    $this->restockStore($this->wh[$code], $date->copy()->setTime(8, 0), $warehouse);
                }
            }

            // Las últimas dos semanas el mostrador cobra con el punto de venta (hoy la caja sigue abierta).
            if (! $date->isSunday() && $date->gte(today()->subDays(13))) {
                $this->posDay($date->copy(), $cashier, $products);
            }

            if (! $date->isSunday() && mt_rand(1, 100) <= 55) {
                $saleAt = $date->copy()->setTime(mt_rand(9, 18), mt_rand(0, 59));
                $this->createSale($saleAt->isFuture() ? now()->subMinutes(mt_rand(20, 90)) : $saleAt, $customers, $products, $purchases, $sales, mt_rand(0, 1) ? $seller : $admin, $warehouse);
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

        // Órdenes de compra abiertas: una parcial, una en camino (atrasada) y un borrador
        $pacifico = Supplier::where('rfc', 'HPA120415RT3')->first();
        $partial = $purchases->saveDraft(null, ['supplier_id' => $pacifico->id, 'notes' => 'Cotización del proveedor #A-2291'], [
            ['product_id' => Product::where('sku', 'HER-001')->value('id'), 'quantity' => 24],
            ['product_id' => Product::where('sku', 'HER-002')->value('id'), 'quantity' => 12],
            ['product_id' => Product::where('sku', 'ELE-003')->value('id'), 'quantity' => 20],
        ], $warehouse);
        $purchases->place($partial, $warehouse, now()->subDays(6));
        $items = $partial->items()->get();
        $purchases->receive($partial, [$items[0]->id => 24, $items[1]->id => 6], $warehouse, now()->subDays(2));

        $pinturas = Supplier::where('rfc', 'POC110505QZ1')->first();
        $late = $purchases->saveDraft(null, ['supplier_id' => $pinturas->id], [
            ['product_id' => Product::where('sku', 'PIN-003')->value('id'), 'quantity' => 40],
            ['product_id' => Product::where('sku', 'PIN-004')->value('id'), 'quantity' => 25],
        ], $warehouse);
        $purchases->place($late, $warehouse, now()->subDays(9));

        $purchases->saveDraft(null, ['supplier_id' => Supplier::where('rfc', 'SLM180922HB5')->value('id'), 'notes' => 'Pendiente de autorizar'], [
            ['product_id' => Product::where('sku', 'SEG-001')->value('id'), 'quantity' => 50],
            ['product_id' => Product::where('sku', 'SEG-002')->value('id'), 'quantity' => 50],
        ], $warehouse);

        // Traspasos abiertos: uno en camino a la sucursal y un borrador para el mostrador
        $inTransit = $this->transfers->saveDraft(null, ['from_warehouse_id' => $this->wh['BOD']->id, 'to_warehouse_id' => $this->wh['SUC']->id, 'notes' => 'Unidad 2 · Chofer: Ramiro'], [
            ['product_id' => Product::where('sku', 'MAT-002')->value('id'), 'quantity' => 20],
            ['product_id' => Product::where('sku', 'HER-004')->value('id'), 'quantity' => 6],
            ['product_id' => Product::where('sku', 'TOR-001')->value('id'), 'quantity' => 10],
        ], $warehouse);
        $this->transfers->send($inTransit, $warehouse, now()->subHours(20));
        $inTransit->forceFill(['created_at' => now()->subHours(22)])->saveQuietly();

        $this->transfers->saveDraft(null, ['from_warehouse_id' => $this->wh['BOD']->id, 'to_warehouse_id' => $this->wh['MOS']->id, 'notes' => 'Pedido del encargado del mostrador'], [
            ['product_id' => Product::where('sku', 'PIN-003')->value('id'), 'quantity' => 8],
            ['product_id' => Product::where('sku', 'SEG-001')->value('id'), 'quantity' => 10],
        ], $warehouse);

        // Algunos productos en stock bajo para que el dashboard tenga alertas
        foreach (['ELE-001', 'MAT-005', 'PIN-001', 'SEG-003'] as $sku) {
            $product = Product::where('sku', $sku)->first();
            // Se deja en bajo la bodega (y por lo tanto el total) con un conteo físico
            $others = $product->stocks()->where('warehouse_id', '!=', $this->wh['BOD']->id)->sum('stock');
            $target = max(0, $product->min_stock - mt_rand(1, 3) - (int) $others);
            if ($inventory->stockOf($product, $this->wh['BOD']) > $target) {
                $inventory->adjustTo($product, $target, 'Conteo físico mensual', $warehouse, $this->wh['BOD']);
            }
        }

        // Un faltante detectado en la sucursal
        $taladro = Product::where('sku', 'ELE-002')->first();
        if ($inventory->stockOf($taladro, $this->wh['SUC']) > 0) {
            $inventory->adjustTo($taladro, 0, 'Conteo físico: equipo de exhibición dañado', $warehouse, $this->wh['SUC']);
        }

        $this->createReturns($seller);
        $this->paySuppliers($finance);

        // Lo de más de 5 días ya aparece en el estado de cuenta: conciliado. Lo reciente sigue pendiente.
        BankTransaction::where('date', '<', today()->subDays(5)->toDateString())->update(['reconciled_at' => now()]);

        // Las altas del catálogo ocurrieron antes de empezar a operar
        Activity::where('event', 'created')->update(['created_at' => $start->copy()->subDays(2)->setTime(10, 0)]);
    }

    /** Un turno de caja en el mostrador: apertura, tickets, quizá un retiro, y corte al cierre. */
    private function posDay(Carbon $day, User $cashier, $products): void
    {
        $register = app(CashRegisterService::class);
        $store = $this->wh['MOS'];
        $isToday = $day->isToday();
        $openAt = $day->copy()->setTime(9, 0);

        if ($openAt->isFuture()) {
            return;
        }

        $session = $register->open($cashier, $store, 500, $openAt);
        $tickets = mt_rand(4, 8);
        $hours = collect(range(1, $tickets))->map(fn () => $day->copy()->setTime(mt_rand(9, 17), mt_rand(30, 59)))->sort()->values();

        foreach ($hours as $at) {
            if ($at->isFuture()) {
                break;
            }

            $available = $products->filter(fn (Product $p) => $p->fresh()->stockIn($store) >= 2)->values();
            if ($available->isEmpty()) {
                break;
            }

            $items = $available->random(min(mt_rand(1, 3), $available->count()))
                ->map(fn (Product $p) => ['product_id' => $p->id, 'quantity' => (float) $p->price > 800 ? 1 : mt_rand(1, 2)])->values()->all();
            $roll = mt_rand(1, 100);
            $form = $roll <= 60 ? '01' : ($roll <= 85 ? '28' : ($roll <= 95 ? '04' : '03'));

            $sale = $register->checkout($session, $items, $form, null, null, $cashier, $at);
            if ($form === '01') {
                // El cliente paga con un billete que cubre el total.
                $bill = collect([50, 100, 200, 500, 1000])->first(fn ($b) => $b >= (float) $sale->total) ?? ceil((float) $sale->total / 500) * 500;
                $received = mt_rand(1, 100) <= 25 ? (float) $sale->total : (float) $bill;
                $sale->forceFill(['pos_received' => $received, 'pos_change' => round($received - (float) $sale->total, 2)])->saveQuietly();
            }
        }

        $expected = $register->summary($session)['expected_cash'];
        if ($expected > 2500 && ! $isToday) {
            $session->movements()->make(['user_id' => $cashier->id, 'type' => 'retiro', 'amount' => 1500, 'reason' => 'Resguardo a caja fuerte'])
                ->forceFill(['created_at' => $day->copy()->setTime(14, 5), 'updated_at' => $day->copy()->setTime(14, 5)])->save();
        }

        if ($isToday) {
            return;
        }

        $expected = $register->summary($session)['expected_cash'];
        // Casi siempre cuadra; de vez en cuando falta o sobra algo de cambio.
        $roll = mt_rand(1, 100);
        $difference = $roll <= 75 ? 0 : ($roll <= 90 ? -1 * mt_rand(1, 6) * 10 : mt_rand(1, 3) * 5);
        $register->close($session, $expected + $difference, [], $difference < 0 ? 'Faltante por cambio mal entregado' : ($difference > 0 ? 'Sobrante sin identificar' : null), $cashier, $day->copy()->setTime(18, 30));
    }

    /**
     * Algunas devoluciones de los últimos meses: piezas que regresan al almacén,
     * una merma por producto dañado y reembolsos de ventas ya pagadas.
     */
    private function createReturns(User $seller): void
    {
        $returns = app(ReturnService::class);
        $reasons = ['devolucion', 'devolucion', 'error', 'danado', 'devolucion', 'garantia', 'error'];

        $candidates = Sale::confirmed()->with('items')
            ->where('issued_at', '>=', today()->subDays(75))
            ->whereHas('items', fn ($q) => $q->where('quantity', '>=', 2))
            // De contado (se reembolsa) o a crédito aún sin abonos (baja el saldo), para que los REP cuadren.
            ->where(fn ($q) => $q->where('payment_method', 'PUE')->orWhere('paid_total', 0))
            ->inRandomOrder(7)->limit(count($reasons))->get();

        // Se emiten en orden cronológico para que los folios NC sigan las fechas.
        $planned = $candidates->values()->map(fn (Sale $sale, int $i) => [
            'sale' => $sale,
            'reason' => $reasons[$i],
            'at' => Carbon::parse($sale->issued_at)->addDays(mt_rand(2, 8))->setTime(mt_rand(10, 17), mt_rand(0, 59))->min(now()->subHours(mt_rand(2, 30))),
        ])->sortBy('at');

        foreach ($planned as ['sale' => $sale, 'reason' => $reason, 'at' => $at]) {
            $item = $sale->items->firstWhere('quantity', '>=', 2);

            $returns->create($sale, [$item->id => ['quantity' => max(1, intdiv($item->quantity, 3)), 'restock' => $reason !== 'danado']],
                $reason, mt_rand(0, 1) ? '01' : '03', $reason === 'danado' ? 'Llegó golpeado de fábrica' : null, $seller, $at);
        }
    }

    /**
     * Pagos a proveedores: casi todo lo vencido se pagó al vencer, unas cuantas
     * facturas quedaron atrasadas o con abono parcial, y lo que vence después sigue pendiente.
     */
    private function paySuppliers(User $finance): void
    {
        $payables = app(PayablesService::class);

        $orders = PurchaseOrder::withPayableBalance()->whereNotNull('due_date')->with('supplier')->orderBy('due_date')->get();
        // Las dos facturas vencidas más recientes quedan atrasadas: una sin pagar y otra con abono.
        $recentOverdue = $orders->filter(fn (PurchaseOrder $o) => $o->due_date->between(today()->subDays(45), today()->subDays(3)))->pluck('id')->reverse()->values();

        $orders->each(function (PurchaseOrder $order) use ($payables, $finance, $recentOverdue) {
            $invoice = 'F'.mt_rand(10, 99).'-'.mt_rand(1000, 9999);
            $order->forceFill(['supplier_invoice' => $invoice])->saveQuietly();

            $due = $order->due_date->copy()->setTime(12, 0);
            $receivedAt = $due->copy()->subDays($order->supplier->payment_days);
            $roll = mt_rand(1, 100);
            $form = mt_rand(1, 100) <= 85 ? '03' : '02';
            $ref = $form === '03' ? 'SPEI '.mt_rand(100000, 999999) : 'Cheque '.mt_rand(1000, 9999);

            if ($order->id === $recentOverdue->get(0)) {
                return;
            }

            if ($order->id === $recentOverdue->get(1)) {
                $payables->registerPayment($order, round($order->payableBalance() / 2, 2), $form, $due, $ref, $finance);

                return;
            }

            if ($due->lt(today()->subDays(3))) {
                // Las facturas viejas ya se liquidaron; los atrasos son de las últimas semanas.
                if ($roll <= 85 || $due->lt(today()->subDays(60))) {
                    $payables->registerPayment($order, $order->payableBalance(), $form, $due->copy()->addDays(mt_rand(0, 2))->min(now()), $ref, $finance);
                } elseif ($roll <= 95) {
                    $payables->registerPayment($order, round($order->payableBalance() / 2, 2), $form, $due, $ref, $finance);
                }
            } elseif ($roll <= 20) {
                $payables->registerPayment($order, round($order->payableBalance() * 0.4, 2), $form, $receivedAt->copy()->addDays(3)->min(now()), $ref.' (anticipo)', $finance);
            }
        });
    }

    private function createSale(Carbon $at, $customers, $products, PurchaseService $purchases, SaleService $service, User $seller, User $warehouse): void
    {
        // 40% de las ventas son de mostrador (público en general)
        $customer = mt_rand(1, 100) <= 40 ? $customers[0] : $customers[mt_rand(1, $customers->count() - 1)];
        $isCompany = $customer->tax_regime === '601';
        $items = $this->randomItems($products, mt_rand(1, $isCompany ? 4 : 2), $isCompany ? 8 : 2);
        // De vez en cuando el vendedor da un descuento por partida a una empresa (dentro de su tope).
        if ($isCompany && mt_rand(1, 100) <= 20) {
            $items[0]['discount_percent'] = [5, 5, 10][mt_rand(0, 2)];
        }

        // Empresas se surten de la bodega; público en general del mostrador o la sucursal; personas físicas de la sucursal
        $store = $isCompany ? $this->wh['BOD'] : ($customer->rfc === Customer::RFC_PUBLICO_GENERAL ? $this->wh[mt_rand(1, 100) <= 60 ? 'MOS' : 'SUC'] : $this->wh['SUC']);

        // Si la tienda no tiene, primero se intenta traer de la bodega con un traspaso
        if ($store->code !== 'BOD') {
            $short = collect($items)->filter(fn ($i) => $this->stockIn($i['product_id'], $store) < $i['quantity']);
            $this->ensureInBodega($short->all(), $at, $purchases, $warehouse);
            if ($short->isNotEmpty()) {
                $transfer = $this->transfers->saveDraft(null, ['from_warehouse_id' => $this->wh['BOD']->id, 'to_warehouse_id' => $store->id, 'notes' => 'Surtido urgente'],
                    $short->map(fn ($i) => ['product_id' => $i['product_id'], 'quantity' => $i['quantity'] * 3])->values()->all(), $warehouse);
                $this->transfers->send($transfer, $warehouse, $at->copy()->subDay()->setTime(9, 0));
                $this->transfers->receive($transfer, $warehouse, $at->copy()->subDay()->setTime(13, 0));
            }
        } else {
            $this->ensureInBodega($items, $at, $purchases, $warehouse);
        }

        $sale = $service->saveDraft(null, [
            'customer_id' => $customer->id,
            'warehouse_id' => $store->id,
            'issued_at' => $at->toDateString(),
        ], $items, $seller);
        $sale = $service->confirm($sale, $seller, $at);
        $sale->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();

        $this->collect($sale, $customer, $at, $service, $seller);
    }

    private function stockIn(int $productId, Warehouse $warehouse): int
    {
        return (int) ProductStock::where('product_id', $productId)->where('warehouse_id', $warehouse->id)->value('stock');
    }

    /**
     * Garantiza que la bodega tenga cada partida más 3x su cantidad (para poder traspasar); si no, compra al proveedor.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function ensureInBodega(array $items, Carbon $at, PurchaseService $purchases, User $warehouse): void
    {
        $toOrder = collect($items)->map(fn ($item) => Product::find($item['product_id']))
            ->filter(fn (Product $p) => $this->stockIn($p->id, $this->wh['BOD']) < collect($items)->firstWhere('product_id', $p->id)['quantity'] * 4 + $p->min_stock);

        foreach ($toOrder->groupBy(fn (Product $p) => $this->supplierFor[$p->id]->id) as $group) {
            $supplier = $this->supplierFor[$group->first()->id];
            $orderedAt = $at->copy()->subDays($supplier->lead_time_days + 1)->setTime(9, 0);
            $order = $purchases->saveDraft(null, ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh['BOD']->id], $group->map(fn (Product $p) => [
                'product_id' => $p->id,
                'quantity' => max($p->min_stock * 4, collect($items)->firstWhere('product_id', $p->id)['quantity'] * 5, 6),
                'unit_cost' => round((float) $p->cost * (mt_rand(97, 106) / 100), 2),
            ])->all(), $warehouse);
            $purchases->place($order, $warehouse, $orderedAt);
            $purchases->receive($order, $order->items()->pluck('quantity', 'id')->all(), $warehouse, $at->copy()->subDays(2)->setTime(10, 0));
            $order->forceFill(['created_at' => $orderedAt, 'updated_at' => $orderedAt])->saveQuietly();
        }
    }

    /** Traspaso semanal de la bodega a una tienda con lo que tenga en o bajo su mínimo. */
    private function restockStore(Warehouse $store, Carbon $at, User $warehouse): void
    {
        $lows = ProductStock::query()->low()->with('product')->where('product_stocks.warehouse_id', $store->id)->get();
        $items = $lows->map(function (ProductStock $s) {
            $available = $this->stockIn($s->product_id, $this->wh['BOD']) - $s->product->min_stock;
            $qty = min($s->effectiveMin() * 3 - $s->stock, $available);

            return ['product_id' => $s->product_id, 'quantity' => $qty];
        })->filter(fn ($i) => $i['quantity'] > 0)->values()->all();

        if ($items === []) {
            return;
        }

        $transfer = $this->transfers->saveDraft(null, ['from_warehouse_id' => $this->wh['BOD']->id, 'to_warehouse_id' => $store->id, 'notes' => 'Reabasto semanal'], $items, $warehouse);
        $this->transfers->send($transfer, $warehouse, $at);
        $this->transfers->receive($transfer, $warehouse, $at->copy()->addHours(5));
        $transfer->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
    }

    private function collect(Sale $sale, Customer $customer, Carbon $at, SaleService $service, User $seller): void
    {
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

    private function replenish(Carbon $at, PurchaseService $purchases, User $warehouse): void
    {
        $needed = Product::active()->whereColumn('stock', '<', DB::raw('min_stock * 3'))->get();

        foreach ($needed->groupBy(fn (Product $p) => $this->supplierFor[$p->id]->id) as $group) {
            $supplier = $this->supplierFor[$group->first()->id];
            $order = $purchases->saveDraft(null, ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh['BOD']->id, 'notes' => 'Reabasto quincenal'], $group->map(fn (Product $p) => [
                'product_id' => $p->id,
                'quantity' => $p->min_stock * 5 - $p->stock,
                'unit_cost' => round((float) $p->cost * (mt_rand(97, 105) / 100), 2),
            ])->all(), $warehouse);
            $purchases->place($order, $warehouse, $at);
            $purchases->receive($order, $order->items()->pluck('quantity', 'id')->all(), $warehouse, $at->copy()->addDays($supplier->lead_time_days)->setTime(11, 0));
            $order->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
        }
    }

    /**
     * Gastos fijos y depósitos: renta, servicios, nómina quincenal, impuestos, comisiones
     * y cada lunes el efectivo de la caja general se deposita al banco.
     */
    private function treasuryDay(Carbon $day, User $finance): void
    {
        $t = app(TreasuryService::class);
        ['caja' => $caja, 'bbva' => $bbva, 'banorte' => $banorte] = $this->bank;
        $month = ucfirst($day->translatedFormat('F'));

        match (true) {
            $day->day === 1 => $t->record($bbva, 'egreso', 4800, $day, 'renta', "Renta del local · {$month}", 'Transferencia', $finance),
            $day->day === 6 => $t->record($bbva, 'egreso', mt_rand(700, 1300) + 599, $day, 'servicios', "CFE e internet · {$month}", null, $finance),
            $day->day === 17 => $t->record($bbva, 'egreso', mt_rand(1400, 2600), $day, 'impuestos', "Pago provisional ISR e IVA · {$day->copy()->subMonth()->translatedFormat('F')}", 'SAT', $finance),
            $day->day === 28 => $t->record($bbva, 'egreso', 348, $day, 'comisiones', 'Comisión por manejo de cuenta', null, $finance),
            default => null,
        };

        // Nómina quincenal: se fondea la cuenta de nómina y de ahí se paga.
        if ($day->day === 15 || $day->isLastOfMonth()) {
            $id = (string) Str::uuid();
            $t->record($bbva, 'egreso', 6000, $day, 'transferencia', 'Fondeo de nómina', user: $finance, transferId: $id);
            $t->record($banorte, 'ingreso', 6000, $day, 'transferencia', 'Fondeo de nómina', user: $finance, transferId: $id);
            $t->record($banorte, 'egreso', 5850, $day, 'nomina', 'Nómina quincenal · 2 colaboradores', 'Dispersión', $finance);
        }

        // Cada lunes se deposita al banco el efectivo de la caja general, dejando $3,000 de cambio.
        if ($day->isMonday() && ($cash = $caja->balance($day->copy()->subDay())) > 5000) {
            $id = (string) Str::uuid();
            $amount = floor(($cash - 3000) / 100) * 100;
            $t->record($caja, 'egreso', $amount, $day, 'transferencia', 'Depósito de efectivo al banco', user: $finance, transferId: $id);
            $t->record($bbva, 'ingreso', $amount, $day, 'transferencia', 'Depósito de efectivo al banco', 'Ficha de depósito', $finance, transferId: $id);
        }
    }

    /** Mayoreo para revendedores, precios de obra para constructoras y un descuento para escuelas. */
    private function createPriceLists($customers, $products): void
    {
        $mayoreo = PriceList::create(['name' => 'Mayoreo', 'description' => 'Ferreterías y revendedores', 'discount_percent' => 5]);
        $obra = PriceList::create(['name' => 'Constructoras', 'description' => 'Precio de obra para clientes con volumen', 'discount_percent' => 8]);
        $escuelas = PriceList::create(['name' => 'Instituciones educativas', 'description' => 'Escuelas y universidades', 'discount_percent' => 3]);

        // Escalones de mayoreo en lo que más rota (lo barato que se vende por pieza).
        foreach ($products->filter(fn (Product $p) => (float) $p->price < 150)->take(8) as $p) {
            $mayoreo->items()->create(['product_id' => $p->id, 'min_quantity' => 12, 'price' => round((float) $p->price * 0.88, 2)]);
            $mayoreo->items()->create(['product_id' => $p->id, 'min_quantity' => 50, 'price' => round((float) $p->price * 0.82, 2)]);
        }
        foreach ($products->filter(fn (Product $p) => (float) $p->price >= 150)->take(5) as $p) {
            $obra->items()->create(['product_id' => $p->id, 'min_quantity' => 1, 'price' => round((float) $p->price * 0.88, 2)]);
        }

        $byRfc = $customers->keyBy('rfc');
        foreach (['FPA110920LM3', 'PAC190601RX9'] as $rfc) {
            $byRfc[$rfc]?->update(['price_list_id' => $mayoreo->id]);
        }
        foreach (['CTB150312KJ4', 'RAR200118QW8', 'MIZ180705AB1'] as $rfc) {
            $byRfc[$rfc]?->update(['price_list_id' => $obra->id]);
        }
        $byRfc['ETI050915GH6']?->update(['price_list_id' => $escuelas->id]);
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
