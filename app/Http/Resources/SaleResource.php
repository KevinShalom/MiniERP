<?php

namespace App\Http\Resources;

use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Sale */
class SaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'folio' => $this->folio,
            'status' => $this->status->value,
            'payment_status' => $this->paymentStatus()->value,
            'issued_at' => $this->issued_at->toDateString(),
            'due_date' => $this->due_date->toDateString(),
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'payment_method' => $this->payment_method,
            'payment_form' => $this->payment_form,
            'subtotal' => (float) $this->subtotal,
            'tax' => (float) $this->tax,
            'total' => (float) $this->total,
            'paid_total' => (float) $this->paid_total,
            'credited_total' => (float) $this->credited_total,
            'balance' => $this->balance(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'product_id' => $i->product_id,
                'description' => $i->description,
                'quantity' => $i->quantity,
                'unit_price' => (float) $i->unit_price,
                'subtotal' => (float) $i->subtotal,
                'tax' => (float) $i->tax,
                'total' => (float) $i->total,
            ])),
        ];
    }
}
