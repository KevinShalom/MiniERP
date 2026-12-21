<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\SaleStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property SaleStatus $status
 * @property Carbon $issued_at
 * @property Carbon $due_date
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $cancelled_at
 */
class Sale extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id', 'warehouse_id', 'user_id', 'status', 'issued_at', 'due_date', 'payment_method',
        'payment_form', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => SaleStatus::class,
            'issued_at' => 'date',
            'due_date' => 'date',
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_total' => 'decimal:2',
            'credited_total' => 'decimal:2',
            'discount' => 'decimal:2',
            'pos_received' => 'decimal:2',
            'pos_change' => 'decimal:2',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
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

    /** @return HasMany<SaleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('paid_at');
    }

    /** @param Builder<Sale> $query */
    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('status', SaleStatus::Confirmada);
    }

    /** @param Builder<Sale> $query */
    public function scopeWithBalance(Builder $query): Builder
    {
        return $query->confirmed()->whereRaw('total - paid_total - credited_total > 0.005');
    }

    /** Saldo por cobrar: total menos pagos y menos notas de crédito aplicadas. */
    public function balance(): float
    {
        return max(0, round((float) $this->total - (float) $this->paid_total - (float) $this->credited_total, 2));
    }

    /** @return BelongsTo<CashSession, $this> */
    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    public function isPosSale(): bool
    {
        return $this->cash_session_id !== null;
    }

    /** @return HasMany<CreditNote, $this> */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class)->orderBy('issued_at')->orderBy('id');
    }

    /** Hay piezas que todavía se pueden devolver. */
    public function hasReturnableItems(): bool
    {
        return $this->status === SaleStatus::Confirmada
            && $this->items->contains(fn (SaleItem $i) => $i->returnable() > 0);
    }

    public function paymentStatus(): PaymentStatus
    {
        return match (true) {
            $this->balance() <= 0 => PaymentStatus::Pagada,
            (float) $this->paid_total > 0 => PaymentStatus::Parcial,
            default => PaymentStatus::Pendiente,
        };
    }

    public function isOverdue(): bool
    {
        return $this->status === SaleStatus::Confirmada
            && $this->balance() > 0
            && $this->due_date->isPast();
    }

    public function isDraft(): bool
    {
        return $this->status === SaleStatus::Borrador;
    }

    public function displayFolio(): string
    {
        return $this->folio ?? 'Borrador #'.$this->id;
    }
}
