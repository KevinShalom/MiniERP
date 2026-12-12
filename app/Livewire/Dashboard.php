<?php

namespace App\Livewire;

use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Reports\ReportQueries;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    public function render()
    {
        $now = now();
        $monthStart = $now->copy()->startOfMonth();
        $prevStart = $monthStart->copy()->subMonth();

        $salesThisMonth = $this->salesBetween($monthStart, $now->copy()->endOfMonth());
        // Compara contra el mismo número de días del mes anterior (mes en curso vs. periodo equivalente).
        $prevEnd = $prevStart->copy()->addDays($now->day - 1)->min($prevStart->copy()->endOfMonth());
        $salesPrevMonth = $this->salesBetween($prevStart, $prevEnd);
        $growth = $salesPrevMonth > 0 ? (($salesThisMonth - $salesPrevMonth) / $salesPrevMonth) * 100 : null;

        $receivables = Sale::withBalance()->get(['total', 'paid_total', 'due_date', 'status']);

        // Ventas de los últimos 6 meses (una consulta por mes para que funcione igual en SQLite y MySQL).
        $chart = collect(range(5, 0))->map(function (int $back) use ($now) {
            $start = $now->copy()->startOfMonth()->subMonths($back);

            return [
                'label' => ucfirst($start->translatedFormat('M')),
                'total' => $this->salesBetween($start, $start->copy()->endOfMonth()),
            ];
        });

        $topProducts = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'confirmada')
            ->where('sales.issued_at', '>=', $now->copy()->subDays(90)->startOfDay())
            ->groupBy('sale_items.product_id', 'sale_items.description')
            ->select('sale_items.product_id', 'sale_items.description', DB::raw('SUM(sale_items.quantity) as qty'), DB::raw('SUM(sale_items.subtotal) as amount'))
            ->orderByDesc('amount')
            ->limit(5)
            ->get();

        return view('livewire.dashboard', [
            'salesThisMonth' => $salesThisMonth,
            'growth' => $growth,
            'receivableTotal' => $receivables->sum(fn (Sale $s) => $s->balance()),
            'overdueTotal' => $receivables->filter(fn (Sale $s) => $s->due_date->isPast())->sum(fn (Sale $s) => $s->balance()),
            'inventoryValue' => (float) Product::active()->sum(DB::raw('stock * cost')),
            // Alertas por almacén: un producto puede sobrar en la bodega y faltar en la sucursal.
            'lowStockCount' => ProductStock::query()->low()->count(),
            'lowStock' => ProductStock::query()->low()->with(['product', 'warehouse'])->orderBy('product_stocks.stock')->limit(6)->get(),
            'chart' => $chart,
            'chartMax' => max($chart->max('total'), 1),
            'topProducts' => $topProducts,
            'recentSales' => Sale::with('customer')->latest('id')->limit(5)->get(),
            'byWarehouse' => ReportQueries::forRange(null, null)->valuationByWarehouse(),
        ]);
    }

    private function salesBetween(Carbon $from, Carbon $to): float
    {
        return (float) Sale::confirmed()
            ->whereBetween('issued_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->sum('total');
    }
}
