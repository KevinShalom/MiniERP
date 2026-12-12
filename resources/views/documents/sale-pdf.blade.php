@php use App\Support\Money; @endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $sale->folio }}</title>
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { font-size: 10px; color: #222; margin: 0; }
        .header { width: 100%; border-bottom: 2px solid #0ea5e9; padding-bottom: 10px; margin-bottom: 14px; }
        .brand { font-size: 20px; font-weight: bold; color: #0ea5e9; }
        .muted { color: #666; }
        .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; }
        .box { border: 1px solid #ddd; border-radius: 4px; padding: 8px; vertical-align: top; }
        .items th { background: #f1f5f9; text-align: left; padding: 6px; border-bottom: 1px solid #cbd5e1; font-size: 9px; text-transform: uppercase; }
        .items td { padding: 6px; border-bottom: 1px solid #eee; }
        .totals td { padding: 3px 6px; }
        .total-row td { font-size: 12px; font-weight: bold; border-top: 1px solid #333; }
        .stamp { margin-top: 20px; padding: 8px; border: 1px dashed #f59e0b; color: #92400e; background: #fffbeb; font-size: 9px; }
        h3 { font-size: 11px; margin: 0 0 4px; text-transform: uppercase; color: #0369a1; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <div class="brand">MiniERP</div>
                <div><strong>{{ $emisor['nombre'] }}</strong></div>
                <div class="muted">RFC {{ $emisor['rfc'] }} · Régimen {{ $emisor['regimen_fiscal'] }} · CP {{ $emisor['lugar_expedicion'] }}</div>
            </td>
            <td class="right">
                <div style="font-size: 14px; font-weight: bold;">FACTURA (PRE-CFDI)</div>
                <div>Folio <strong>{{ $sale->folio }}</strong></div>
                <div class="muted">Fecha {{ $sale->issued_at->format('d/m/Y') }}</div>
                <div class="muted">Vence {{ $sale->due_date->format('d/m/Y') }}</div>
            </td>
        </tr>
    </table>

    <table style="margin-bottom: 14px;">
        <tr>
            <td class="box" style="width: 60%;">
                <h3>Receptor</h3>
                <div><strong>{{ $sale->customer->name }}</strong></div>
                <div>RFC {{ $sale->customer->rfc }}</div>
                <div class="muted">Régimen {{ $sale->customer->tax_regime }} · {{ config('sat.regimenes.'.$sale->customer->tax_regime) }}</div>
                <div class="muted">Uso CFDI {{ $sale->customer->cfdi_use }} · {{ config('sat.usos_cfdi.'.$sale->customer->cfdi_use) }}</div>
                <div class="muted">CP {{ $sale->customer->zip_code }}</div>
            </td>
            <td style="width: 2%;"></td>
            <td class="box">
                <h3>Pago</h3>
                <div>Método: {{ $sale->payment_method }} · {{ config('sat.metodos_pago.'.$sale->payment_method) }}</div>
                <div>Forma: {{ $sale->payment_method === 'PPD' ? '99' : $sale->payment_form }} · {{ config('sat.formas_pago.'.($sale->payment_method === 'PPD' ? '99' : $sale->payment_form)) }}</div>
                <div>Moneda: MXN</div>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Clave SAT</th>
                <th>SKU</th>
                <th>Descripción</th>
                <th class="right">Cant.</th>
                <th>Unidad</th>
                <th class="right">P. unitario</th>
                <th class="right">Importe</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($sale->items as $item)
                <tr>
                    <td>{{ $item->product->sat_product_key }}</td>
                    <td>{{ $item->product->sku }}</td>
                    <td>{{ $item->description }}</td>
                    <td class="right">{{ $item->quantity }}</td>
                    <td>{{ $item->product->sat_unit_key }}</td>
                    <td class="right">{{ Money::format($item->unit_price) }}</td>
                    <td class="right">{{ Money::format($item->subtotal) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals" style="width: 40%; margin-left: 60%; margin-top: 10px;">
        <tr><td>Subtotal</td><td class="right">{{ Money::format($sale->subtotal) }}</td></tr>
        <tr><td>IVA trasladado</td><td class="right">{{ Money::format($sale->tax) }}</td></tr>
        <tr class="total-row"><td>Total</td><td class="right">{{ Money::format($sale->total) }}</td></tr>
        @if ((float) $sale->paid_total > 0)
            <tr><td class="muted">Pagado</td><td class="right muted">{{ Money::format($sale->paid_total) }}</td></tr>
            <tr><td><strong>Saldo</strong></td><td class="right"><strong>{{ Money::format($sale->balance()) }}</strong></td></tr>
        @endif
    </table>

    @if ($sale->notes)
        <p class="muted" style="margin-top: 14px;"><strong>Notas:</strong> {{ $sale->notes }}</p>
    @endif

    <div class="stamp">
        Representación impresa de una pre-factura generada por MiniERP con fines de demostración.
        No cuenta con sello digital ni timbre fiscal, por lo que no tiene validez ante el SAT.
    </div>
</body>
</html>
