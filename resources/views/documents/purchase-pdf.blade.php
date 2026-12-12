@php use App\Support\Money; @endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $order->folio }}</title>
    @include('documents.partials.styles')
</head>
<body>
    <table class="header">
        <tr>
            <td>
                <div class="brand">MiniERP</div>
                <div><strong>{{ $emisor['nombre'] }}</strong></div>
                <div class="muted">RFC {{ $emisor['rfc'] }} · CP {{ $emisor['lugar_expedicion'] }}</div>
            </td>
            <td class="right">
                <div class="doc-title">ORDEN DE COMPRA</div>
                <div>Folio <strong>{{ $order->folio }}</strong></div>
                <div class="muted">Fecha {{ $order->ordered_at?->format('d/m/Y') }}</div>
                <div class="muted">Entrega esperada {{ $order->expected_at?->format('d/m/Y') }}</div>
            </td>
        </tr>
    </table>

    <table style="margin-bottom: 14px;">
        <tr>
            <td class="box" style="width: 60%;">
                <h3>Proveedor</h3>
                <div><strong>{{ $order->supplier->name }}</strong></div>
                @if ($order->supplier->rfc)<div>RFC {{ $order->supplier->rfc }}</div>@endif
                @if ($order->supplier->contact_name)<div class="muted">Atención: {{ $order->supplier->contact_name }}</div>@endif
                @if ($order->supplier->email)<div class="muted">{{ $order->supplier->email }}</div>@endif
            </td>
            <td style="width: 2%;"></td>
            <td class="box">
                <h3>Condiciones</h3>
                <div>Crédito: {{ $order->supplier->payment_days ? $order->supplier->payment_days.' días' : 'Contado' }}</div>
                <div>Moneda: MXN</div>
                <div>Solicitó: {{ $order->user?->name ?? '—' }}</div>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr><th>SKU</th><th>Descripción</th><th class="right">Cantidad</th><th class="right">Costo unit.</th><th class="right">Importe</th></tr>
        </thead>
        <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td>{{ $item->product->sku }}</td>
                    <td>{{ $item->product->name }}</td>
                    <td class="right">{{ $item->quantity }}</td>
                    <td class="right">{{ Money::format($item->unit_cost) }}</td>
                    <td class="right">{{ Money::format($item->subtotal) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals" style="width: 40%; margin-left: 60%; margin-top: 10px;">
        <tr><td>Subtotal</td><td class="right">{{ Money::format($order->subtotal) }}</td></tr>
        <tr><td>IVA</td><td class="right">{{ Money::format($order->tax) }}</td></tr>
        <tr class="total-row"><td>Total</td><td class="right">{{ Money::format($order->total) }}</td></tr>
    </table>

    @if ($order->notes)
        <p class="muted" style="margin-top: 14px;"><strong>Notas:</strong> {{ $order->notes }}</p>
    @endif
</body>
</html>
