<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Nota de crédito (CFDI tipo E) por devolución de mercancía.
 *
 * @property Carbon $issued_at
 */
class CreditNote extends Model
{
    public const REASONS = [
        'devolucion' => 'Devolución de mercancía',
        'danado' => 'Producto dañado o defectuoso',
        'error' => 'Error en el pedido',
        'garantia' => 'Garantía',
    ];

    protected $fillable = [
        'folio', 'uuid', 'sale_id', 'customer_id', 'warehouse_id', 'cash_session_id', 'user_id', 'reason', 'notes',
        'subtotal', 'tax', 'total', 'applied_total', 'refunded_total', 'refund_form', 'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'applied_total' => 'decimal:2',
            'refunded_total' => 'decimal:2',
            'issued_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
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

    /** @return HasMany<CreditNoteItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class);
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }
}
