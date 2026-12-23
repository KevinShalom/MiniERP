<?php

namespace App\Http\Controllers;

use App\Exports\ReportExport;
use App\Models\Warehouse;
use App\Reports\ReportQueries;
use App\Services\TreasuryService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

class ReportExportController extends Controller
{
    /** Columnas que solo ve quien tiene el permiso costos.ver. */
    public const COST_COLUMNS = ['Costo', 'Margen', 'Margen %', 'Costo prom.', 'Valor a costo'];

    public function __invoke(Request $request, string $report)
    {
        abort_unless(in_array($report, $this->allowedReports($request), true), 403);

        $q = ReportQueries::forRange($request->query('from'), $request->query('to'));
        $range = $q->from->format('Ymd').'-'.$q->to->format('Ymd');

        // Columnas: encabezado => formato (null = texto). Las filas llegan en el mismo orden.
        [$title, $columns, $rows] = match ($report) {
            'ventas' => ['Ventas por mes',
                ['Mes' => null, 'Ventas' => 'int', 'Venta neta' => 'money', 'IVA' => 'money', 'Total' => 'money', 'Devoluciones' => 'money', 'Costo' => 'money', 'Margen' => 'money', 'Margen %' => 'percent', 'Ticket promedio' => 'money'],
                $q->salesByMonth()->map(fn ($r) => [$r['label'], $r['count'], $r['subtotal'], $r['tax'], $r['total'], $r['returns'], $r['cost'], $r['margin'], $r['margin_pct'], $r['avg_ticket']])->all()],
            'clientes' => ['Ventas por cliente',
                ['Cliente' => null, 'RFC' => null, 'Ventas' => 'int', 'Total' => 'money', 'Pagado' => 'money', 'Saldo' => 'money'],
                $q->salesByCustomer()->map(fn ($r) => array_values($r))->all()],
            'productos' => ['Ventas por producto',
                ['SKU' => null, 'Producto' => null, 'Categoría' => null, 'Piezas' => 'int', 'Venta' => 'money', 'Costo' => 'money', 'Margen' => 'money', 'Margen %' => 'percent'],
                $q->salesByProduct()->map(fn ($r) => array_values($r))->all()],
            'inventario' => ['Inventario valorizado',
                ['SKU' => null, 'Producto' => null, 'Categoría' => null, 'Ubicación' => null, 'Stock' => 'int', 'Mínimo' => 'int', 'Costo prom.' => 'money', 'Valor a costo' => 'money', 'Precio' => 'money', 'Valor a precio' => 'money', 'Estado' => null],
                $q->inventoryValuation(Warehouse::find($request->query('warehouse')))->map(fn ($r) => array_values($r))->all()],
            'compras' => ['Compras por proveedor',
                ['Proveedor' => null, 'Órdenes' => 'int', 'Total' => 'money', 'Abiertas' => 'int'],
                $q->purchasesBySupplier()->map(fn ($r) => array_values($r))->all()],
            'flujo' => ['Flujo de efectivo',
                ['Mes' => null, 'Entradas' => 'money', 'Salidas' => 'money', 'Neto' => 'money'],
                app(TreasuryService::class)->cashFlow($q->from, $q->to)->map(fn ($r) => [$r['label'], $r['income'], $r['expense'], $r['net']])->all()],
            default => abort(404),
        };

        // Sin permiso de costos, el Excel tampoco lleva costo ni margen.
        if (! $request->user()->can('costos.ver')) {
            [$columns, $rows] = self::withoutColumns($columns, $rows, self::COST_COLUMNS);
        }

        $headings = array_keys($columns);
        $formats = [];
        foreach (array_values($columns) as $i => $format) {
            if ($format) {
                $formats[Coordinate::stringFromColumnIndex($i + 1)] = $format;
            }
        }

        $filename = 'minierp-'.$report.($report === 'inventario' ? '-'.now()->format('Ymd') : '-'.$range).'.xlsx';

        return Excel::download(new ReportExport($title, $headings, $rows, $formats), $filename);
    }

    /** @return array<int, string> */
    public static function allowedReportsFor($user): array
    {
        return array_values(array_filter([
            $user->can('ventas.ver') ? 'ventas' : null,
            $user->can('ventas.ver') ? 'clientes' : null,
            $user->can('ventas.ver') || $user->can('compras.ver') ? 'productos' : null,
            $user->can('inventario.ver') && $user->can('costos.ver') ? 'inventario' : null,
            $user->can('compras.ver') ? 'compras' : null,
            $user->can('bancos.ver') ? 'flujo' : null,
        ]));
    }

    /**
     * Quita columnas por encabezado.
     *
     * @param  array<string, ?string>  $columns
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, string>  $remove
     * @return array{0: array<string, ?string>, 1: array<int, array<int, mixed>>}
     */
    public static function withoutColumns(array $columns, array $rows, array $remove): array
    {
        $keep = array_keys(array_filter(array_keys($columns), fn ($h) => ! in_array($h, $remove, true)));

        return [
            array_intersect_key($columns, array_flip(array_diff(array_keys($columns), $remove))),
            array_map(fn ($row) => array_values(array_intersect_key($row, array_flip($keep))), $rows),
        ];
    }

    private function allowedReports(Request $request): array
    {
        return self::allowedReportsFor($request->user());
    }
}
