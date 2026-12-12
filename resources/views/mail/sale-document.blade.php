<x-mail::message>
# {{ $documentName }}

Hola {{ $sale->customer->name }},

Te compartimos en PDF la {{ $sale->isDraft() ? 'cotización que nos solicitaste' : 'factura de tu compra' }} por un total de **${{ number_format((float) $sale->total, 2) }} MXN**.

@if ($sale->isDraft())
La cotización es válida por 15 días y los precios están sujetos a existencia.
@else
Fecha de vencimiento: **{{ $sale->due_date->format('d/m/Y') }}**.
@endif

Gracias por tu preferencia,<br>
{{ config('minierp.emisor.nombre') }}
</x-mail::message>
