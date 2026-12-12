<?php

namespace App\Livewire\Receivables;

use App\Models\Sale;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Cuentas por cobrar')]
class Index extends Component
{
    #[Url(except: '')]
    public string $bucket = '';

    /** Rangos de antigüedad de saldos (días vencidos). */
    public const BUCKETS = [
        'corriente' => 'Por vencer',
        '1-30' => '1 a 30 días',
        '31-60' => '31 a 60 días',
        '60+' => 'Más de 60 días',
    ];

    public static function bucketFor(Sale $sale): string
    {
        $days = (int) $sale->due_date->copy()->startOfDay()->diffInDays(today(), false);

        return match (true) {
            $days <= 0 => 'corriente',
            $days <= 30 => '1-30',
            $days <= 60 => '31-60',
            default => '60+',
        };
    }

    public function mount(): void
    {
        $this->authorize('ventas.gestionar');
    }

    public function render()
    {
        $sales = Sale::withBalance()->with('customer')->orderBy('due_date')->get()
            ->each(function (Sale $sale) {
                $sale->setAttribute('bucket', self::bucketFor($sale));
                $sale->setAttribute('days_overdue', max(0, (int) $sale->due_date->copy()->startOfDay()->diffInDays(today(), false)));
            });

        $summary = collect(self::BUCKETS)->map(fn ($label, $key) => [
            'label' => $label,
            'total' => $sales->where('bucket', $key)->sum(fn ($s) => $s->balance()),
            'count' => $sales->where('bucket', $key)->count(),
        ]);

        $byCustomer = $sales->groupBy('customer_id')->map(fn ($group) => [
            'customer' => $group->first()->customer,
            'total' => $group->sum(fn ($s) => $s->balance()),
            'count' => $group->count(),
        ])->sortByDesc('total')->take(5);

        return view('livewire.receivables.index', [
            'sales' => $this->bucket ? $sales->where('bucket', $this->bucket) : $sales,
            'summary' => $summary,
            'grandTotal' => $sales->sum(fn ($s) => $s->balance()),
            'byCustomer' => $byCustomer,
        ]);
    }
}
