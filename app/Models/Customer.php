<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    /** RFC genérico del SAT para ventas a público en general. */
    public const RFC_PUBLICO_GENERAL = 'XAXX010101000';

    protected $fillable = [
        'name', 'rfc', 'email', 'phone', 'tax_regime', 'zip_code', 'cfdi_use', 'credit_days',
    ];

    protected function casts(): array
    {
        return ['credit_days' => 'integer'];
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    protected function rfc(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => mb_strtoupper(trim($value)),
        );
    }
}
