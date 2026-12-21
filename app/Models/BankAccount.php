<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Cuenta bancaria o caja general. El saldo es el inicial más ingresos menos egresos. */
class BankAccount extends Model
{
    public const TYPES = ['banco' => 'Cuenta bancaria', 'caja' => 'Caja general'];

    protected $fillable = ['name', 'type', 'bank', 'last4', 'opening_balance', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['opening_balance' => 'decimal:2', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return HasMany<BankTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(BankTransaction::class);
    }

    /** Saldo al cierre del día indicado (o actual). */
    public function balance(?Carbon $until = null): float
    {
        $q = $this->transactions()->toBase()
            ->when($until, fn ($q) => $q->where('date', '<=', $until->copy()->endOfDay()->toDateTimeString()))
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'ingreso' THEN amount ELSE -amount END), 0) as net")
            ->value('net');

        return round((float) $this->opening_balance + (float) $q, 2);
    }

    public function label(): string
    {
        return $this->name.($this->last4 ? ' ••'.$this->last4 : '');
    }

    /**
     * @param  Builder<BankAccount>  $query
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
