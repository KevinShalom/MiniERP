@php use App\Support\Money; use App\Services\CreditNoteXmlBuilder; @endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $note->folio }}</title>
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
                <div class="doc-title">NOTA DE CRÉDITO (CFDI E)</div>
                <div>Folio <strong>{{ $note->folio }}</strong></div>
                <div class="muted">Fecha {{ $note->issued_at->format('d/m/Y H:i') }}</div>
                <div class="muted">Relacionada con {{ $note->sale->folio }} (TipoRelacion 01)</div>
                <div class="muted" style="font-size: 8px;">UUID relacionado {{ $note->sale->uuid }}</div>
            </td>
        </tr>
    </table>

    <table style="margin-bottom: 14px;">
        <tr>
            <td class="box" style="width: 60%;">
                <h3>Receptor</h3>
                <div><strong>{{ $note->customer->name }}</strong></div>
                <div>RFC {{ $note->customer->rfc }}</div>
                <div class="muted">Uso CFDI {{ CreditNoteXmlBuilder::USO_DEVOLUCIONES }} · Devoluciones, descuentos o bonificaciones</div>
            </td>
            <td style="width: 2%;"></td>
            <td class="box">
                <h3>Devolución</h3>
                <div>Motivo: {{ $note->reasonLabel() }}</div>
                <div>Método: PUE</div>
                <div>Forma: {{ (float) $note->refunded_total > 0 ? $note->refund_form.' · '.config('sat.formas_pago.'.$note->refund_form) : CreditNoteXmlBuilder::FORMA_COMPENSACION.' · Compensación' }}</div>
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
                <th class="right">P. unitario</th>
                <th class="right">Importe</th>
                <th>Destino</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($note->items as $item)
                <tr>
                    <td>{{ $item->product->sat_product_key }}</td>
                    <td>{{ $item->product->sku }}</td>
                    <td>{{ $item->description }}</td>
                    <td class="right">{{ $item->quantity }}</td>
                    <td class="right">{{ Money::format($item->unit_price) }}</td>
                    <td class="right">{{ Money::format($item->subtotal) }}</td>
                    <td>{{ $item->restock ? 'Regresa a inventario' : 'Merma' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals" style="width: 40%; margin-left: 60%; margin-top: 10px;">
        <tr><td>Subtotal</td><td class="right">{{ Money::format($note->subtotal) }}</td></tr>
        <tr><td>IVA trasladado</td><td class="right">{{ Money::format($note->tax) }}</td></tr>
        <tr class="total-row"><td>Total</td><td class="right">{{ Money::format($note->total) }}</td></tr>
        <tr><td class="muted">Aplicado al saldo</td><td class="right muted">{{ Money::format($note->applied_total) }}</td></tr>
        <tr><td class="muted">Reembolsado</td><td class="right muted">{{ Money::format($note->refunded_total) }}</td></tr>
    </table>

    @if ($note->notes)
        <p class="muted" style="margin-top: 14px;"><strong>Notas:</strong> {{ $note->notes }}</p>
    @endif

    <div class="stamp">
        Representación impresa de una nota de crédito generada por MiniERP con fines de demostración.
        El XML va sellado con el CSD de pruebas del SAT, pero sin timbre fiscal no tiene validez ante el SAT.
    </div>
</body>
</html>
