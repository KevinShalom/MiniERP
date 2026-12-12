<?php

namespace App\Models;

use App\Enums\PurchaseStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property PurchaseStatus $status
 * @property Carbon|null $ordered_at
 * @property Carbon|null $expected_at
 * @property Carbon|null $received_at
 * @property Carbon|null $cancelled_at
 */
class PurchaseOrder extends Model
{
    use HasFactory;

    protected $fillable = ['supplier_id', 'warehouse_id', 'user_id', 'status', 'expected_at', 'notes'];

    protected function casts(): array
    {
        return [
            'status' => PurchaseStatus::class,
            'ordered_at' => 'date',
            'expected_at' => 'date',
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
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

    /** @return HasMany<PurchaseOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function isDraft(): bool
    {
        return $this->status === PurchaseStatus::Borrador;
    }

    public function displayFolio(): string
    {
        return $this->folio ?? 'Borrador OC #'.$this->id;
    }

    /** Porcentaje recibido (por piezas). */
    public function receivedPercent(): int
    {
        $ordered = $this->items->sum('quantity');

        return $ordered > 0 ? (int) round($this->items->sum('received_quantity') / $ordered * 100) : 0;
    }

    public function isLate(): bool
    {
        return $this->status->canReceive() && $this->expected_at?->isPast();
    }
}
