@php use App\Support\Money; $isQuote = $sale->isDraft(); @endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $sale->displayFolio() }}</title>
    @include('documents.partials.styles')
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
                <div class="doc-title">{{ $isQuote ? 'COTIZACIÓN' : 'FACTURA (PRE-CFDI)' }}</div>
                <div>{{ $isQuote ? 'Número' : 'Folio' }} <strong>{{ $isQuote ? 'COT-'.str_pad((string) $sale->id, 6, '0', STR_PAD_LEFT) : $sale->folio }}</strong></div>
                <div class="muted">Fecha {{ $sale->issued_at->format('d/m/Y') }}</div>
                @if ($isQuote)
                    <div class="muted">Vigente hasta {{ $sale->issued_at->copy()->addDays(15)->format('d/m/Y') }}</div>
                @else
                    <div class="muted">Vence {{ $sale->due_date->format('d/m/Y') }}</div>
                    @if ($sale->uuid)<div class="muted" style="font-size: 8px;">UUID simulado {{ $sale->uuid }}</div>@endif
                @endif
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
                @if ((float) $sale->discount > 0)<th class="right">Descuento</th>@endif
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
                    @if ((float) $sale->discount > 0)<td class="right">{{ (float) $item->discount > 0 ? '−'.Money::format($item->discount) : '' }}</td>@endif
                    <td class="right">{{ Money::format($item->subtotal) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals" style="width: 40%; margin-left: 60%; margin-top: 10px;">
        @if ((float) $sale->discount > 0)
            <tr><td>Importe</td><td class="right">{{ Money::format((float) $sale->subtotal + (float) $sale->discount) }}</td></tr>
            <tr><td>Descuento</td><td class="right">−{{ Money::format($sale->discount) }}</td></tr>
        @endif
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
        @if ($isQuote)
            Precios en pesos mexicanos más IVA, sujetos a existencia. Cotización válida por 15 días.
        @else
            Representación impresa de una pre-factura generada por MiniERP con fines de demostración.
            No cuenta con sello digital ni timbre fiscal, por lo que no tiene validez ante el SAT.
        @endif
    </div>
</body>
</html>
