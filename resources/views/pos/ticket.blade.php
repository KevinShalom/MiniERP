@php use App\Support\Money; use App\Services\CashRegisterService; @endphp
<x-pos-ticket :title="'Ticket '.$sale->folio" :emisor="$emisor" :autoprint="$autoprint">
    <table>
        <tr><td>Ticket</td><td class="right bold">{{ $sale->folio }}</td></tr>
        <tr><td>Fecha</td><td class="right">{{ ($sale->confirmed_at ?? $sale->issued_at)->format('d/m/Y H:i') }}</td></tr>
        <tr><td>Tienda</td><td class="right">{{ $sale->warehouse?->name }}</td></tr>
        <tr><td>Cajero</td><td class="right">{{ $sale->cashSession?->user?->name }}</td></tr>
        @if ($sale->customer->rfc !== \App\Models\Customer::RFC_PUBLICO_GENERAL)
            <tr><td>Cliente</td><td class="right">{{ $sale->customer->name }}</td></tr>
            <tr><td>RFC</td><td class="right">{{ $sale->customer->rfc }}</td></tr>
        @endif
    </table>
    <hr>
    <table>
        @foreach ($sale->items as $item)
            <tr><td colspan="2">{{ $item->description }}</td></tr>
            <tr class="muted"><td>&nbsp;&nbsp;{{ $item->quantity }} × {{ Money::format((float) $item->unit_price * (1 + (float) $item->tax_rate)) }}</td><td class="right">{{ Money::format($item->total) }}</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr class="muted"><td>Subtotal</td><td class="right">{{ Money::format($sale->subtotal) }}</td></tr>
        <tr class="muted"><td>IVA</td><td class="right">{{ Money::format($sale->tax) }}</td></tr>
        <tr class="big bold"><td>TOTAL</td><td class="right">{{ Money::format($sale->total) }}</td></tr>
        <tr><td>{{ CashRegisterService::PAYMENT_FORMS[$sale->payment_form] ?? $sale->payment_form }}</td><td class="right">{{ Money::format($sale->pos_received ?? $sale->total) }}</td></tr>
        @if ((float) $sale->pos_change > 0)
            <tr class="bold"><td>Cambio</td><td class="right">{{ Money::format($sale->pos_change) }}</td></tr>
        @endif
    </table>
    <hr>
    <div class="center muted">
        {{ $sale->items->sum('quantity') }} artículos · ¡Gracias por su compra!<br>
        ¿Requiere factura? Solicítela con su folio {{ $sale->folio }}.<br>
        Cambios y devoluciones con este ticket.
    </div>
</x-pos-ticket>
