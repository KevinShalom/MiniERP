<?php

namespace App\Http\Controllers;

use App\Exports\ReportExport;
use App\Models\Warehouse;
use App\Reports\ReportQueries;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ReportExportController extends Controller
{
    public function __invoke(Request $request, string $report)
    {
        abort_unless(in_array($report, $this->allowedReports($request), true), 403);

        $q = ReportQueries::forRange($request->query('from'), $request->query('to'));
        $range = $q->from->format('Ymd').'-'.$q->to->format('Ymd');

        [$title, $headings, $rows, $formats] = match ($report) {
            'ventas' => ['Ventas por mes', ['Mes', 'Ventas', 'Subtotal', 'IVA', 'Total', 'Costo', 'Margen', 'Margen %', 'Ticket promedio'],
                $q->salesByMonth()->map(fn ($r) => [$r['label'], $r['count'], $r['subtotal'], $r['tax'], $r['total'], $r['cost'], $r['margin'], $r['margin_pct'], $r['avg_ticket']])->all(),
                ['B' => 'int', 'C' => 'money', 'D' => 'money', 'E' => 'money', 'F' => 'money', 'G' => 'money', 'H' => 'percent', 'I' => 'money']],
            'clientes' => ['Ventas por cliente', ['Cliente', 'RFC', 'Ventas', 'Total', 'Pagado', 'Saldo'],
                $q->salesByCustomer()->map(fn ($r) => array_values($r))->all(),
                ['C' => 'int', 'D' => 'money', 'E' => 'money', 'F' => 'money']],
            'productos' => ['Ventas por producto', ['SKU', 'Producto', 'Categoría', 'Piezas', 'Venta', 'Costo', 'Margen', 'Margen %'],
                $q->salesByProduct()->map(fn ($r) => array_values($r))->all(),
                ['D' => 'int', 'E' => 'money', 'F' => 'money', 'G' => 'money', 'H' => 'percent']],
            'inventario' => ['Inventario valorizado', ['SKU', 'Producto', 'Categoría', 'Ubicación', 'Stock', 'Mínimo', 'Costo prom.', 'Valor a costo', 'Precio', 'Valor a precio', 'Estado'],
                $q->inventoryValuation(Warehouse::find($request->query('warehouse')))->map(fn ($r) => array_values($r))->all(),
                ['E' => 'int', 'F' => 'int', 'G' => 'money', 'H' => 'money', 'I' => 'money', 'J' => 'money']],
            'compras' => ['Compras por proveedor', ['Proveedor', 'Órdenes', 'Total', 'Abiertas'],
                $q->purchasesBySupplier()->map(fn ($r) => array_values($r))->all(),
                ['B' => 'int', 'C' => 'money', 'D' => 'int']],
            default => abort(404),
        };

        $filename = 'minierp-'.$report.($report === 'inventario' ? '-'.now()->format('Ymd') : '-'.$range).'.xlsx';

        return Excel::download(new ReportExport($title, $headings, $rows, $formats), $filename);
    }

    /** @return array<int, string> */
    public static function allowedReportsFor($user): array
    {
        return array_values(array_filter([
            $user->can('ventas.gestionar') ? 'ventas' : null,
            $user->can('ventas.gestionar') ? 'clientes' : null,
            $user->can('ventas.gestionar') || $user->can('compras.gestionar') ? 'productos' : null,
            $user->can('inventario.gestionar') ? 'inventario' : null,
            $user->can('compras.gestionar') ? 'compras' : null,
        ]));
    }

    private function allowedReports(Request $request): array
    {
        return self::allowedReportsFor($request->user());
    }
}
