@php use App\Support\Money; $diff = (float) $session->difference; @endphp
<x-pos-ticket :title="'Corte '.$session->folio" :emisor="$emisor" :autoprint="$autoprint">
    <div class="center bold big">CORTE DE CAJA</div>
    <table>
        <tr><td>Caja</td><td class="right bold">{{ $session->folio }}</td></tr>
        <tr><td>Tienda</td><td class="right">{{ $session->warehouse->name }}</td></tr>
        <tr><td>Cajero</td><td class="right">{{ $session->user->name }}</td></tr>
        <tr><td>Apertura</td><td class="right">{{ $session->opened_at->format('d/m/Y H:i') }}</td></tr>
        <tr><td>Cierre</td><td class="right">{{ $session->closed_at->format('d/m/Y H:i') }}</td></tr>
    </table>
    <hr>
    <div class="bold">Ventas ({{ $summary['sales_count'] }} tickets)</div>
    <table>
        @foreach ($summary['by_form'] as $row)
            <tr><td>{{ $row['label'] }} ({{ $row['count'] }})</td><td class="right">{{ Money::format($row['total']) }}</td></tr>
        @endforeach
        <tr class="bold"><td>Total vendido</td><td class="right">{{ Money::format($summary['sales_total']) }}</td></tr>
    </table>
    <hr>
    <div class="bold">Efectivo</div>
    <table>
        <tr><td>Fondo inicial</td><td class="right">{{ Money::format($summary['opening']) }}</td></tr>
        <tr><td>+ Ventas efectivo</td><td class="right">{{ Money::format($summary['cash_sales']) }}</td></tr>
        <tr><td>+ Entradas</td><td class="right">{{ Money::format($summary['entries']) }}</td></tr>
        <tr><td>− Retiros</td><td class="right">{{ Money::format($summary['withdrawals']) }}</td></tr>
        <tr><td>− Reembolsos</td><td class="right">{{ Money::format($summary['refunds']) }}</td></tr>
        <tr class="bold"><td>Esperado</td><td class="right">{{ Money::format($session->expected_cash) }}</td></tr>
        <tr class="bold"><td>Contado</td><td class="right">{{ Money::format($session->counted_cash) }}</td></tr>
        <tr class="big bold"><td>{{ $diff == 0 ? 'CUADRA' : ($diff > 0 ? 'SOBRANTE' : 'FALTANTE') }}</td><td class="right">{{ Money::format(abs($diff)) }}</td></tr>
    </table>
    @if ($session->denominations)
        <hr>
        <div class="bold">Conteo</div>
        <table>
            @foreach ($session->denominations as $value => $pieces)
                <tr class="muted"><td>{{ $pieces }} × ${{ $value }}</td><td class="right">{{ Money::format($pieces * (float) $value) }}</td></tr>
            @endforeach
        </table>
    @endif
    @if ($session->notes)
        <hr><div class="muted">Obs.: {{ $session->notes }}</div>
    @endif
    <hr>
    <br><br>
    <div class="center">______________________<br>Firma del cajero</div>
</x-pos-ticket>
