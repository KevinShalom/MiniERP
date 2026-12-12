<?php

namespace App\Http\Resources;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Customer */
class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'rfc' => $this->rfc,
            'email' => $this->email,
            'tax_regime' => $this->tax_regime,
            'zip_code' => $this->zip_code,
            'cfdi_use' => $this->cfdi_use,
            'credit_days' => $this->credit_days,
        ];
    }
}
