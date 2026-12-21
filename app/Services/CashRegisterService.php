<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Punto de venta: apertura de caja, cobro en mostrador, movimientos de efectivo y corte.
 *
 * Cada venta de mostrador es una venta normal (PUE, con folio y CFDI) que además queda
 * ligada al turno de caja, así el corte cuadra con ventas, inventario y bitácora.
 */
class CashRegisterService
{
    public const PAYMENT_FORMS = ['01' => 'Efectivo', '04' => 'Tarjeta de crédito', '28' => 'Tarjeta de débito', '03' => 'Transferencia'];

    public function __construct(private SaleService $sales, private TreasuryService $treasury) {}

    public function currentFor(User $user): ?CashSession
    {
        return CashSession::open()->where('user_id', $user->id)->with('warehouse')->latest('id')->first();
    }

    public function open(User $user, Warehouse $warehouse, float $openingAmount, ?Carbon $at = null): CashSession
    {
        if ($openingAmount < 0) {
            throw new BusinessRuleException('El fondo de caja no puede ser negativo.');
        }

        $user->ensureWarehouse($warehouse);

        return DB::transaction(function () use ($user, $warehouse, $openingAmount, $at) {
            if (CashSession::open()->where('user_id', $user->id)->lockForUpdate()->exists()) {
                throw new BusinessRuleException('Ya tienes una caja abierta. Haz el corte antes de abrir otra.');
            }

            $session = CashSession::create([
                'warehouse_id' => $warehouse->id,
                'user_id' => $user->id,
                'status' => 'abierta',
                'opening_amount' => round($openingAmount, 2),
                'opened_at' => $at ?? now(),
            ]);

            AuditLog::record($session, 'creado', "Caja {$session->folio} abierta en {$warehouse->code} con fondo de \$".number_format($openingAmount, 2), $user, at: $at, logName: 'caja');

            return $session;
        });
    }

    /**
     * Cobra una venta de mostrador.
     *
     * @param  array<int, array{product_id:int|string, quantity:int|string}>  $items
     */
    public function checkout(CashSession $session, array $items, string $paymentForm, ?float $received = null, ?Customer $customer = null, ?User $user = null, ?Carbon $at = null, ?string $reference = null): Sale
    {
        if (! array_key_exists($paymentForm, self::PAYMENT_FORMS)) {
            throw new BusinessRuleException('Elige una forma de pago válida.');
        }

        return DB::transaction(function () use ($session, $items, $paymentForm, $received, $customer, $user, $at, $reference) {
            $session = CashSession::lockForUpdate()->with('warehouse')->findOrFail($session->id);

            if (! $session->isOpen()) {
                throw new BusinessRuleException('La caja está cerrada. Ábrela para seguir cobrando.');
            }

            if ($user && $session->user_id !== $user->id) {
                throw new BusinessRuleException('Solo quien abrió la caja puede cobrar en ella.');
            }

            $customer ??= Customer::publicoGeneral();
            $at ??= now();

            $sale = $this->sales->saveDraft(null, [
                'customer_id' => $customer->id,
                'warehouse_id' => $session->warehouse_id,
                'issued_at' => $at->toDateString(),
                'payment_method' => 'PUE',
                'payment_form' => $paymentForm,
                'notes' => 'Venta de mostrador · '.$session->folio,
            ], $items, $user);

            $total = (float) $sale->total;

            if ($paymentForm === '01') {
                $received ??= $total;
                if (round($received, 2) < round($total, 2)) {
                    throw new BusinessRuleException('El efectivo recibido ($'.number_format($received, 2).') no cubre el total ($'.number_format($total, 2).').');
                }
            } else {
                $received = $total;
            }

            $sale = $this->sales->confirm($sale, $user, $at);
            $this->sales->registerPayment($sale, $total, $paymentForm, $at, $reference, $user, toTreasury: false);

            $sale->forceFill([
                'cash_session_id' => $session->id,
                'pos_received' => round($received, 2),
                'pos_change' => round($received - $total, 2),
            ])->save();

            return $sale->fresh(['items.product', 'customer', 'warehouse']);
        });
    }

    public function addMovement(CashSession $session, string $type, float $amount, string $reason, ?User $user = null): CashMovement
    {
        if (! array_key_exists($type, CashMovement::TYPES)) {
            throw new BusinessRuleException('Tipo de movimiento inválido.');
        }

        if ($amount <= 0) {
            throw new BusinessRuleException('El monto debe ser mayor a cero.');
        }

        return DB::transaction(function () use ($session, $type, $amount, $reason, $user) {
            $session = CashSession::lockForUpdate()->findOrFail($session->id);

            if (! $session->isOpen()) {
                throw new BusinessRuleException('La caja ya está cerrada.');
            }

            if ($type === 'retiro' && $amount > $this->summary($session)['expected_cash'] + 0.005) {
                throw new BusinessRuleException('No hay suficiente efectivo en caja para retirar $'.number_format($amount, 2).'.');
            }

            $movement = $session->movements()->create(['user_id' => $user?->id, 'type' => $type, 'amount' => round($amount, 2), 'reason' => $reason]);

            // Lo que se retira del mostrador va a la caja general; el cambio extra sale de ella.
            if ($vault = $this->treasury->defaultAccountFor('01')) {
                $this->treasury->record($vault, $type === 'retiro' ? 'ingreso' : 'egreso', $amount, now(), $type === 'retiro' ? 'retiro_caja' : 'fondo_caja',
                    ($type === 'retiro' ? 'Retiro de ' : 'Cambio para ').$session->folio.': '.$reason, user: $user, source: $session);
            }
            AuditLog::record($session, $type === 'retiro' ? 'retiro' : 'entrada', CashMovement::TYPES[$type].' de $'.number_format($amount, 2)." en {$session->folio}: {$reason}", $user, logName: 'caja');

            return $movement;
        });
    }

    /**
     * Al cerrar: el efectivo contado (menos el fondo que se queda en el mostrador) pasa a la caja
     * general, y lo cobrado con tarjeta o transferencia se registra en el banco.
     */
    private function depositClose(CashSession $session, ?User $user, Carbon $at): void
    {
        $cash = round((float) $session->counted_cash - (float) $session->opening_amount, 2);
        if ($cash > 0 && ($vault = $this->treasury->defaultAccountFor('01'))) {
            $this->treasury->record($vault, 'ingreso', $cash, $at, 'corte_caja', "Corte {$session->folio} · {$session->user?->name}", user: $user, source: $session);
        }

        $electronic = (float) Sale::query()->where('cash_session_id', $session->id)->confirmed()->where('payment_form', '!=', '01')->sum('total');
        if ($electronic > 0 && ($bank = $this->treasury->defaultAccountFor('04'))) {
            $this->treasury->record($bank, 'ingreso', $electronic, $at, 'venta_mostrador', "Tarjeta y transferencia · {$session->folio}", user: $user, source: $session);
        }
    }

    /**
     * Totales del turno: ventas por forma de pago, movimientos y efectivo esperado en caja.
     *
     * @return array{sales_count:int, sales_total:float, by_form:array<string, array{label:string, count:int, total:float}>, cash_sales:float, entries:float, withdrawals:float, refunds:float, opening:float, expected_cash:float, items:int}
     */
    public function summary(CashSession $session): array
    {
        $sales = Sale::query()->where('cash_session_id', $session->id)->confirmed()->with('items')->get(['id', 'payment_form', 'total']);

        $byForm = collect(self::PAYMENT_FORMS)->map(fn ($label, $form) => [
            'label' => $label,
            'count' => $sales->where('payment_form', $form)->count(),
            'total' => round((float) $sales->where('payment_form', $form)->sum('total'), 2),
        ])->all();

        $movements = $session->movements()->get(['type', 'amount']);
        $entries = round((float) $movements->where('type', 'entrada')->sum('amount'), 2);
        $withdrawals = round((float) $movements->where('type', 'retiro')->sum('amount'), 2);
        $refunds = round((float) $session->refunds()->sum('refunded_total'), 2);
        $cashSales = $byForm['01']['total'];
        $opening = (float) $session->opening_amount;

        return [
            'sales_count' => $sales->count(),
            'sales_total' => round((float) $sales->sum('total'), 2),
            'by_form' => $byForm,
            'cash_sales' => $cashSales,
            'entries' => $entries,
            'withdrawals' => $withdrawals,
            'refunds' => $refunds,
            'opening' => $opening,
            'expected_cash' => round($opening + $cashSales + $entries - $withdrawals - $refunds, 2),
            'items' => (int) $sales->sum(fn (Sale $s) => $s->items->sum('quantity')),
        ];
    }

    /**
     * Corte de caja: compara el efectivo contado contra el esperado y cierra el turno.
     *
     * @param  array<string, int|string|null>  $denominations  denominación => piezas contadas
     */
    public function close(CashSession $session, float $counted, array $denominations = [], ?string $notes = null, ?User $user = null, ?Carbon $at = null): CashSession
    {
        if ($counted < 0) {
            throw new BusinessRuleException('El efectivo contado no puede ser negativo.');
        }

        return DB::transaction(function () use ($session, $counted, $denominations, $notes, $user, $at) {
            $session = CashSession::lockForUpdate()->findOrFail($session->id);

            if (! $session->isOpen()) {
                throw new BusinessRuleException('Esta caja ya tiene corte.');
            }

            if ($user && $session->user_id !== $user->id && ! $user->can('caja.supervisar')) {
                throw new BusinessRuleException('Solo quien abrió la caja o un supervisor puede hacer el corte.');
            }

            $expected = $this->summary($session)['expected_cash'];
            $session->forceFill([
                'status' => 'cerrada',
                'closed_at' => $at ?? now(),
                'closed_by' => $user?->id,
                'expected_cash' => $expected,
                'counted_cash' => round($counted, 2),
                'difference' => round($counted - $expected, 2),
                'denominations' => array_filter(array_map('intval', $denominations)),
                'notes' => $notes,
            ])->save();

            $this->depositClose($session, $user, $at ?? now());

            $diff = (float) $session->difference;
            AuditLog::record($session, 'cerrada', "Corte de {$session->folio}: esperado \$".number_format($expected, 2).', contado $'.number_format($counted, 2)
                .($diff == 0 ? ' (cuadra)' : ($diff > 0 ? ' (sobrante $'.number_format($diff, 2).')' : ' (faltante $'.number_format(abs($diff), 2).')')), $user, at: $at, logName: 'caja');

            return $session;
        });
    }
}
