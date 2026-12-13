<?php

namespace App\Livewire\Payables;

use App\Livewire\Concerns\HasFlashMessages;
use App\Livewire\Concerns\RegistersSupplierPayments;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Cuentas por pagar: lo que se le debe a cada proveedor, por antigüedad. */
#[Layout('components.layouts.app')]
#[Title('Cuentas por pagar')]
class Index extends Component
{
    use HasFlashMessages, RegistersSupplierPayments;

    public const BUCKETS = [
        'semana' => 'Vence en 7 días',
        'corriente' => 'Por vencer',
        '1-30' => 'Vencido 1 a 30 días',
        '30+' => 'Vencido más de 30 días',
    ];

    #[Url(except: '')]
    public string $bucket = '';

    #[Url(except: '')]
    public string $supplier = '';

    public static function bucketFor(PurchaseOrder $order): string
    {
        $days = $order->due_date ? (int) $order->due_date->copy()->startOfDay()->diffInDays(today(), false) : -999;

        return match (true) {
            $days > 30 => '30+',
            $days > 0 => '1-30',
            $days >= -7 => 'semana',
            default => 'corriente',
        };
    }

    public function mount(): void
    {
        $this->authorize('compras.ver');
    }

    public function render()
    {
        $orders = PurchaseOrder::withPayableBalance()->with('supplier')->orderBy('due_date')->get()
            ->each(function (PurchaseOrder $o) {
                $o->setAttribute('bucket', self::bucketFor($o));
                $o->setAttribute('days_overdue', $o->due_date ? max(0, (int) $o->due_date->copy()->startOfDay()->diffInDays(today(), false)) : 0);
            });

        $summary = collect(self::BUCKETS)->map(fn ($label, $key) => [
            'label' => $label,
            'total' => $orders->where('bucket', $key)->sum(fn ($o) => $o->payableBalance()),
            'count' => $orders->where('bucket', $key)->count(),
        ]);

        $bySupplier = $orders->groupBy('supplier_id')->map(fn ($group) => [
            'supplier' => $group->first()->supplier,
            'total' => $group->sum(fn ($o) => $o->payableBalance()),
            'overdue' => $group->filter(fn ($o) => $o->getAttribute('days_overdue') > 0)->sum(fn ($o) => $o->payableBalance()),
        ])->sortByDesc('total')->values();

        $filtered = $orders
            ->when($this->bucket, fn ($c) => $c->where('bucket', $this->bucket))
            ->when($this->supplier, fn ($c) => $c->where('supplier_id', (int) $this->supplier));

        return view('livewire.payables.index', [
            'orders' => $filtered,
            'summary' => $summary,
            'grandTotal' => $orders->sum(fn ($o) => $o->payableBalance()),
            'bySupplier' => $bySupplier,
            'suppliers' => Supplier::whereIn('id', $orders->pluck('supplier_id'))->orderBy('name')->get(),
            'recentPayments' => SupplierPayment::with(['supplier', 'purchaseOrder'])->latest('paid_at')->latest('id')->limit(6)->get(),
            'paidThisMonth' => (float) SupplierPayment::where('paid_at', '>=', now()->startOfMonth()->toDateString())->sum('amount'),
        ]);
    }
}
