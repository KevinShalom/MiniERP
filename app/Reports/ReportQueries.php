<?php

namespace App\Reports;

use App\Enums\PurchaseStatus;
use App\Models\BankTransaction;
use App\Models\CreditNote;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consultas de reportes. Las usan tanto la pantalla como la exportación a Excel,
 * así lo que ves es exactamente lo que descargas.
 */
class ReportQueries
{
    public function __construct(public Carbon $from, public Carbon $to) {}

    public static function forRange(?string $from, ?string $to): self
    {
        return new self(
            Carbon::parse($from ?: now()->subMonths(5)->startOfMonth())->startOfDay(),
            Carbon::parse($to ?: now())->endOfDay(),
        );
    }

    private function confirmedSales()
    {
        return Sale::confirmed()->whereBetween('issued_at', [$this->from, $this->to]);
    }

    /** Notas de crédito del periodo: las devoluciones restan venta y costo en el mes en que se emiten. */
    private function creditNotes(): Collection
    {
        return CreditNote::with('items:id,credit_note_id,product_id,quantity,unit_cost,subtotal')
            ->whereBetween('issued_at', [$this->from, $this->to])
            ->get(['id', 'issued_at', 'subtotal', 'tax', 'total']);
    }

    /** Ventas netas de devoluciones agrupadas por mes, con costo y margen. */
    public function salesByMonth(): Collection
    {
        $sales = $this->confirmedSales()->with('items:id,sale_id,quantity,unit_cost')->get(['id', 'issued_at', 'subtotal', 'tax', 'total'])
            ->groupBy(fn (Sale $s) => $s->issued_at->format('Y-m'));
        $returns = $this->creditNotes()->groupBy(fn (CreditNote $n) => $n->issued_at->format('Y-m'));

        return $sales->keys()->merge($returns->keys())->unique()->sort()->values()
            ->map(function (string $month) use ($sales, $returns) {
                $group = $sales->get($month, collect());
                $back = $returns->get($month, collect());
                $returned = (float) $back->sum('total');
                $subtotal = (float) $group->sum('subtotal') - (float) $back->sum('subtotal');
                $total = (float) $group->sum('total') - $returned;
                $cost = (float) $group->sum(fn ($s) => $s->items->sum(fn ($i) => $i->quantity * (float) $i->unit_cost))
                    - (float) $back->sum(fn ($n) => $n->items->sum(fn ($i) => $i->quantity * (float) $i->unit_cost));

                return [
                    'month' => $month,
                    'label' => ucfirst(Carbon::createFromFormat('Y-m', $month)->translatedFormat('F Y')),
                    'count' => $group->count(),
                    'subtotal' => $subtotal,
                    'tax' => (float) $group->sum('tax') - (float) $back->sum('tax'),
                    'total' => $total,
                    'returns' => $returned,
                    'cost' => $cost,
                    'margin' => $subtotal - $cost,
                    'margin_pct' => $subtotal > 0 ? ($subtotal - $cost) / $subtotal * 100 : 0,
                    'avg_ticket' => $group->count() ? (float) $group->sum('total') / $group->count() : 0,
                ];
            })->values();
    }

    public function salesByCustomer(): Collection
    {
        return $this->confirmedSales()
            ->join('customers', 'customers.id', '=', 'sales.customer_id')
            ->groupBy('customers.id', 'customers.name', 'customers.rfc')
            ->select('customers.name', 'customers.rfc',
                DB::raw('COUNT(sales.id) as count'),
                DB::raw('SUM(sales.total) as total'),
                DB::raw('SUM(sales.paid_total) as paid'),
                DB::raw('SUM(sales.total - sales.paid_total - sales.credited_total) as balance'))
            ->orderByDesc('total')
            ->toBase()
            ->get()
            ->map(fn ($r) => [
                'name' => $r->name, 'rfc' => $r->rfc, 'count' => (int) $r->count,
                'total' => (float) $r->total, 'paid' => (float) $r->paid, 'balance' => (float) $r->balance,
            ]);
    }

    public function salesByProduct(): Collection
    {
        // Lo devuelto en el periodo se resta del producto (piezas, venta y costo).
        $returned = $this->creditNotes()->flatMap->items->groupBy('product_id')->map(fn ($items) => [
            'qty' => (int) $items->sum('quantity'),
            'revenue' => (float) $items->sum('subtotal'),
            'cost' => (float) $items->sum(fn ($i) => $i->quantity * (float) $i->unit_cost),
        ]);

        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('sales.status', 'confirmada')
            ->whereBetween('sales.issued_at', [$this->from, $this->to])
            ->groupBy('products.id', 'products.sku', 'products.name', 'categories.name')
            ->select('products.id', 'products.sku', 'products.name', 'categories.name as category',
                DB::raw('SUM(sale_items.quantity) as qty'),
                DB::raw('SUM(sale_items.subtotal) as revenue'),
                DB::raw('SUM(sale_items.quantity * sale_items.unit_cost) as cost'))
            ->orderByDesc('revenue')
            ->toBase()
            ->get()
            ->map(function ($r) use ($returned) {
                $back = $returned->get($r->id, ['qty' => 0, 'revenue' => 0.0, 'cost' => 0.0]);
                $revenue = (float) $r->revenue - $back['revenue'];
                $cost = (float) $r->cost - $back['cost'];

                return [
                    'sku' => $r->sku, 'name' => $r->name, 'category' => $r->category ?? 'Sin categoría',
                    'qty' => (int) $r->qty - $back['qty'], 'revenue' => $revenue, 'cost' => $cost,
                    'margin' => $revenue - $cost,
                    'margin_pct' => $revenue > 0 ? ($revenue - $cost) / $revenue * 100 : 0,
                ];
            })
            ->sortByDesc('revenue')
            ->values();
    }

    /** Inventario valorizado a la fecha (no depende del rango), total o de un almacén. */
    public function inventoryValuation(?Warehouse $warehouse = null): Collection
    {
        return Product::query()->active()->with(['category', 'stocks'])->orderBy('sku')->get()
            ->map(function (Product $p) use ($warehouse) {
                $ws = $warehouse ? $p->stocks->firstWhere('warehouse_id', $warehouse->id) : null;
                $hasRow = $ws instanceof ProductStock;
                $stock = $warehouse ? ($hasRow ? $ws->stock : 0) : $p->stock;
                $min = $warehouse && $hasRow && $ws->min_stock !== null ? $ws->min_stock : $p->min_stock;

                return [
                    'sku' => $p->sku, 'name' => $p->name, 'category' => $p->category ? $p->category->name : 'Sin categoría',
                    'location' => $hasRow ? $ws->location : null,
                    'stock' => $stock, 'min_stock' => $min,
                    'cost' => (float) $p->cost, 'value' => $stock * (float) $p->cost,
                    'price' => (float) $p->price, 'retail_value' => $stock * (float) $p->price,
                    'status' => $stock == 0 ? 'Agotado' : ($stock <= $min ? 'Stock bajo' : 'OK'),
                ];
            });
    }

    /** Valor del inventario por almacén. */
    public function valuationByWarehouse(): Collection
    {
        return ProductStock::query()
            ->join('products', 'products.id', '=', 'product_stocks.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'product_stocks.warehouse_id')
            ->whereNull('products.deleted_at')
            ->groupBy('warehouses.id', 'warehouses.code', 'warehouses.name')
            ->selectRaw('warehouses.code, warehouses.name, SUM(product_stocks.stock) as pieces, SUM(product_stocks.stock * products.cost) as value')
            ->orderBy('warehouses.code')
            ->toBase()
            ->get()
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'pieces' => (int) $r->pieces, 'value' => (float) $r->value]);
    }

    public function purchasesBySupplier(): Collection
    {
        return PurchaseOrder::query()
            ->join('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
            ->whereNotIn('purchase_orders.status', [PurchaseStatus::Borrador->value, PurchaseStatus::Cancelada->value])
            ->whereBetween('purchase_orders.ordered_at', [$this->from, $this->to])
            ->groupBy('suppliers.id', 'suppliers.name')
            ->select('suppliers.name',
                DB::raw('COUNT(purchase_orders.id) as count'),
                DB::raw('SUM(purchase_orders.total) as total'),
                DB::raw("SUM(CASE WHEN purchase_orders.status IN ('ordenada','parcial') THEN 1 ELSE 0 END) as open_orders"))
            ->orderByDesc('total')
            ->toBase()
            ->get()
            ->map(fn ($r) => [
                'name' => $r->name, 'count' => (int) $r->count, 'total' => (float) $r->total, 'open' => (int) $r->open_orders,
            ]);
    }

    /**
     * Entradas y salidas de dinero por categoría (sin transferencias entre cuentas propias).
     *
     * @return Collection<int, array{category:string, label:string, type:string, count:int, total:float}>
     */
    public function cashFlowByCategory(): Collection
    {
        return DB::table('bank_transactions')
            ->whereBetween('date', [$this->from->copy()->startOfDay()->toDateTimeString(), $this->to->copy()->endOfDay()->toDateTimeString()])
            ->where('category', '!=', 'transferencia')
            ->selectRaw('category, type, COUNT(*) as n, SUM(amount) as total')
            ->groupBy('category', 'type')
            ->get()
            ->map(fn ($r) => [
                'category' => (string) $r->category,
                'label' => BankTransaction::CATEGORIES[$r->category][0] ?? (string) $r->category,
                'type' => (string) $r->type,
                'count' => (int) $r->n,
                'total' => round((float) $r->total, 2),
            ])
            ->sortBy([['type', 'desc'], ['total', 'desc']])
            ->values();
    }
}
