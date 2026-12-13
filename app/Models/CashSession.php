<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Turno de caja del punto de venta.
 *
 * @property Carbon $opened_at
 * @property Carbon|null $closed_at
 * @property array<string, int>|null $denominations
 * @property-read string $folio
 */
class CashSession extends Model
{
    /** Billetes y monedas para el conteo del corte. */
    public const DENOMINATIONS = ['1000', '500', '200', '100', '50', '20', '10', '5', '2', '1', '0.5'];

    protected $fillable = ['warehouse_id', 'user_id', 'status', 'opening_amount', 'opened_at', 'notes'];

    protected function casts(): array
    {
        return [
            'opening_amount' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'difference' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'denominations' => 'array',
        ];
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /** @return HasMany<CashMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class)->orderBy('id');
    }

    /** @return HasMany<CreditNote, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'abierta';
    }

    /** Folio visible del turno, p. ej. CJ-00012. */
    protected function folio(): Attribute
    {
        return Attribute::get(fn () => 'CJ-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT));
    }

    /** @param Builder<CashSession> $query */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'abierta');
    }
}
