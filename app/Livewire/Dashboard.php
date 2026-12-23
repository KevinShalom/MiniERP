<?php

namespace App\Livewire;

use App\Models\BankAccount;
use App\Models\CreditNote;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Reports\ReportQueries;
use App\Services\CashRegisterService;
use App\Services\TreasuryService;
use App\Support\Money;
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

        $receivables = Sale::withBalance()->get(['total', 'paid_total', 'credited_total', 'due_date', 'status']);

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

        $user = auth()->user();
        $receivableTotal = $receivables->sum(fn (Sale $s) => $s->balance());
        $overdueTotal = $receivables->filter(fn (Sale $s) => $s->due_date->isPast())->sum(fn (Sale $s) => $s->balance());
        $byWarehouse = ReportQueries::forRange(null, null)->valuationByWarehouse();
        $lowStockCount = ProductStock::query()->low()->count();

        // Tarjetas según lo que el rol puede ver.
        $cards = [];
        $register = app(CashRegisterService::class);
        $session = $user->can('pos.usar') ? $register->currentFor($user) : null;
        // La tarjeta de caja se muestra a quien cobra en mostrador, o a cualquiera con su caja abierta.
        if ($session || ($user->can('pos.usar') && ! $user->can('ventas.ver'))) {
            $summary = $session ? $register->summary($session) : null;
            $cards[] = ['label' => 'Mi caja', 'value' => $summary ? Money::format($summary['sales_total']) : 'Cerrada', 'icon' => 'calculator',
                'tone' => $session ? 'green' : 'zinc',
                'hint' => $summary ? $summary['sales_count'].' tickets · efectivo '.Money::format($summary['expected_cash']) : 'Ábrela para empezar a cobrar', 'href' => route('pos.index')];
        }
        if ($user->can('ventas.ver')) {
            $cards[] = ['label' => 'Ventas del mes', 'value' => Money::format($salesThisMonth), 'icon' => 'arrow-trending-up',
                'tone' => $growth === null ? 'zinc' : ($growth >= 0 ? 'green' : 'red'),
                'hint' => $growth === null ? 'Sin ventas el mes anterior' : (($growth >= 0 ? '+' : '').number_format($growth, 1).'% vs mismo periodo del mes anterior'),
                'href' => route('sales.index')];
            $cards[] = ['label' => 'Cuentas por cobrar', 'value' => Money::format($receivableTotal), 'icon' => 'banknotes', 'tone' => 'red',
                'hint' => 'Vencido: '.Money::format($overdueTotal), 'href' => route('receivables.index')];
        }
        if ($user->can('compras.ver')) {
            $payables = PurchaseOrder::withPayableBalance()->get(['payable_total', 'paid_total', 'due_date']);
            $cards[] = ['label' => 'Cuentas por pagar', 'value' => Money::format($payables->sum(fn (PurchaseOrder $o) => $o->payableBalance())), 'icon' => 'credit-card', 'tone' => 'amber',
                'hint' => 'Vencido: '.Money::format($payables->filter(fn (PurchaseOrder $o) => $o->isPayableOverdue())->sum(fn (PurchaseOrder $o) => $o->payableBalance())), 'href' => route('payables.index')];
        }
        if ($user->can('bancos.ver')) {
            $bankAccounts = BankAccount::active()->get();
            $cards[] = ['label' => 'Caja y bancos', 'value' => Money::format($bankAccounts->sum(fn (BankAccount $a) => $a->balance())), 'icon' => 'building-library', 'tone' => 'emerald',
                'hint' => $bankAccounts->count().' cuentas · flujo del mes '.Money::format(($f = app(TreasuryService::class)->cashFlow(today()->startOfMonth(), today())->first()) ? $f['net'] : 0), 'href' => route('banks.index')];
        }
        if ($user->can('costos.ver')) {
            $cards[] = ['label' => 'Valor del inventario (costo)', 'value' => Money::format((float) Product::active()->sum(DB::raw('stock * cost'))), 'icon' => 'cube', 'tone' => 'blue',
                'hint' => $byWarehouse->map(fn ($w) => $w['code'].' '.Money::format($w['value']))->join(' · ')];
        }
        $cards[] = ['label' => 'Alertas de stock bajo', 'value' => (string) $lowStockCount, 'icon' => 'exclamation-triangle', 'tone' => 'amber',
            'hint' => 'Producto + almacén en o bajo su mínimo', 'href' => $user->can('productos.ver') ? route('products.index', ['lowStock' => 1]) : null];

        return view('livewire.dashboard', [
            'cards' => $cards,
            'salesThisMonth' => $salesThisMonth,
            'growth' => $growth,
            // Alertas por almacén: un producto puede sobrar en la bodega y faltar en la sucursal.
            'lowStockCount' => $lowStockCount,
            'lowStock' => ProductStock::query()->low()->with(['product', 'warehouse'])->orderBy('product_stocks.stock')->limit(6)->get(),
            'chart' => $chart,
            'chartMax' => max($chart->max('total'), 1),
            'topProducts' => $topProducts,
            'recentSales' => Sale::with('customer')->latest('id')->limit(5)->get(),

        ]);
    }

    /** Ventas netas de devoluciones, igual que en el reporte de ventas por mes. */
    private function salesBetween(Carbon $from, Carbon $to): float
    {
        $range = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];

        return (float) Sale::confirmed()->whereBetween('issued_at', $range)->sum('total')
            - (float) CreditNote::query()->whereBetween('issued_at', $range)->sum('total');
    }
}
