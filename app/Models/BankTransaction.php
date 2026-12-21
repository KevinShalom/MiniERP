<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Movimiento de dinero en una cuenta. Los que vienen de cobros, pagos, cortes y reembolsos
 * se crean solos y quedan ligados a su documento (source).
 *
 * @property Carbon $date
 * @property Carbon|null $reconciled_at
 */
class BankTransaction extends Model
{
    public const CATEGORIES = [
        'cobro_cliente' => ['Cobro a cliente', 'ingreso'],
        'venta_mostrador' => ['Ventas de mostrador con tarjeta', 'ingreso'],
        'corte_caja' => ['Depósito de corte de caja', 'ingreso'],
        'retiro_caja' => ['Retiro de caja del mostrador', 'ingreso'],
        'otros_ingresos' => ['Otros ingresos', 'ingreso'],
        'pago_proveedor' => ['Pago a proveedor', 'egreso'],
        'reembolso' => ['Reembolso a cliente', 'egreso'],
        'fondo_caja' => ['Cambio para el mostrador', 'egreso'],
        'renta' => ['Renta', 'egreso'],
        'servicios' => ['Luz, agua e internet', 'egreso'],
        'nomina' => ['Nómina', 'egreso'],
        'impuestos' => ['Impuestos', 'egreso'],
        'comisiones' => ['Comisiones bancarias', 'egreso'],
        'gastos' => ['Otros gastos', 'egreso'],
        'transferencia' => ['Transferencia entre cuentas', null],
        'ajuste' => ['Ajuste', null],
    ];

    /** Categorías que se pueden capturar a mano (las demás las crea el sistema). */
    public const MANUAL = ['otros_ingresos', 'renta', 'servicios', 'nomina', 'impuestos', 'comisiones', 'gastos', 'ajuste'];

    protected $fillable = ['bank_account_id', 'type', 'amount', 'date', 'category', 'concept', 'reference', 'transfer_id', 'user_id', 'reconciled_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'date' => 'date', 'reconciled_at' => 'datetime'];
    }

    /** @return BelongsTo<BankAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category][0] ?? $this->category;
    }

    public function signedAmount(): float
    {
        return $this->type === 'ingreso' ? (float) $this->amount : -(float) $this->amount;
    }
}
