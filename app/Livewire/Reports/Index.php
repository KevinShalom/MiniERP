<?php

namespace App\Livewire\Reports;

use App\Http\Controllers\ReportExportController;
use App\Models\Warehouse;
use App\Reports\ReportQueries;
use App\Services\TreasuryService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Reportes')]
class Index extends Component
{
    public const TABS = [
        'ventas' => ['label' => 'Ventas por mes', 'icon' => 'calendar'],
        'clientes' => ['label' => 'Por cliente', 'icon' => 'users'],
        'productos' => ['label' => 'Por producto', 'icon' => 'cube'],
        'inventario' => ['label' => 'Inventario valorizado', 'icon' => 'archive-box'],
        'compras' => ['label' => 'Compras por proveedor', 'icon' => 'truck'],
        'flujo' => ['label' => 'Flujo de efectivo', 'icon' => 'building-library'],
    ];

    #[Url]
    public string $tab = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(except: '')]
    public string $warehouse = '';

    public function mount(): void
    {
        $allowed = $this->allowedTabs();
        $this->tab = in_array($this->tab, $allowed, true) ? $this->tab : ($allowed[0] ?? 'inventario');
        $this->from = $this->from ?: now()->subMonths(5)->startOfMonth()->toDateString();
        $this->to = $this->to ?: now()->toDateString();
    }

    public function allowedTabs(): array
    {
        return ReportExportController::allowedReportsFor(auth()->user());
    }

    public function setRange(string $preset): void
    {
        [$this->from, $this->to] = match ($preset) {
            'mes' => [now()->startOfMonth()->toDateString(), now()->toDateString()],
            'trimestre' => [now()->subMonths(2)->startOfMonth()->toDateString(), now()->toDateString()],
            'anio' => [now()->startOfYear()->toDateString(), now()->toDateString()],
            default => [now()->subMonths(5)->startOfMonth()->toDateString(), now()->toDateString()],
        };
    }

    public function render()
    {
        abort_unless(in_array($this->tab, $this->allowedTabs(), true), 403);

        $q = ReportQueries::forRange($this->from, $this->to);

        $rows = match ($this->tab) {
            'ventas' => $q->salesByMonth(),
            'clientes' => $q->salesByCustomer(),
            'productos' => $q->salesByProduct(),
            'inventario' => $q->inventoryValuation(Warehouse::find($this->warehouse ?: null)),
            'compras' => $q->purchasesBySupplier(),
            'flujo' => app(TreasuryService::class)->cashFlow($q->from, $q->to),
            default => abort(404),
        };

        return view('livewire.reports.index', [
            'rows' => $rows,
            'tabs' => array_intersect_key(self::TABS, array_flip($this->allowedTabs())),
            'warehouses' => Warehouse::orderBy('code')->get(),
            'showCosts' => auth()->user()->can('costos.ver'),
            'byCategory' => $this->tab === 'flujo' ? $q->cashFlowByCategory() : collect(),
            'byWarehouse' => $this->tab === 'inventario' && ! $this->warehouse ? $q->valuationByWarehouse() : collect(),
        ]);
    }
}
