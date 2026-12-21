<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Caja y bancos: registra cada entrada y salida de dinero en su cuenta.
 *
 * Los cobros, pagos a proveedores, reembolsos y cortes de caja llaman aquí solos;
 * los gastos, otros ingresos y transferencias se capturan a mano.
 */
class TreasuryService
{
    /** Cuenta que recibe por defecto según la forma de pago: efectivo a caja general, lo demás al banco. */
    public function defaultAccountFor(string $paymentForm): ?BankAccount
    {
        $type = $paymentForm === '01' ? 'caja' : 'banco';

        return BankAccount::active()->where('type', $type)->orderByDesc('is_default')->orderBy('id')->first();
    }

    public function record(BankAccount $account, string $type, float $amount, Carbon $date, string $category, string $concept, ?string $reference = null, ?User $user = null, ?Model $source = null, ?string $transferId = null): BankTransaction
    {
        if (! in_array($type, ['ingreso', 'egreso'], true)) {
            throw new BusinessRuleException('El movimiento debe ser ingreso o egreso.');
        }

        if (round($amount, 2) <= 0) {
            throw new BusinessRuleException('El monto debe ser mayor a cero.');
        }

        if (! array_key_exists($category, BankTransaction::CATEGORIES)) {
            throw new BusinessRuleException('Categoría no válida.');
        }

        $expected = BankTransaction::CATEGORIES[$category][1];
        if ($expected !== null && $expected !== $type) {
            throw new BusinessRuleException('"'.BankTransaction::CATEGORIES[$category][0].'" solo puede ser un '.$expected.'.');
        }

        $tx = new BankTransaction([
            'bank_account_id' => $account->id,
            'type' => $type,
            'amount' => round($amount, 2),
            'date' => $date->toDateString(),
            'category' => $category,
            'concept' => Str::limit($concept, 157),
            'reference' => $reference,
            'transfer_id' => $transferId,
            'user_id' => $user?->id,
        ]);

        if ($source) {
            $tx->source()->associate($source);
        }

        $tx->save();

        return $tx;
    }

    /** Gasto u otro ingreso capturado a mano. Un egreso no puede dejar la cuenta en negativo. */
    public function manual(BankAccount $account, string $type, float $amount, Carbon $date, string $category, string $concept, ?string $reference = null, ?User $user = null): BankTransaction
    {
        if (! in_array($category, BankTransaction::MANUAL, true)) {
            throw new BusinessRuleException('Esa categoría la registra el sistema automáticamente.');
        }

        return DB::transaction(function () use ($account, $type, $amount, $date, $category, $concept, $reference, $user) {
            $account = BankAccount::lockForUpdate()->findOrFail($account->id);

            if ($type === 'egreso' && $amount > $account->balance() + 0.005) {
                throw new BusinessRuleException("Saldo insuficiente en {$account->label()}: hay $".number_format($account->balance(), 2).'.');
            }

            $tx = $this->record($account, $type, $amount, $date, $category, $concept, $reference, $user);
            AuditLog::record($tx, $type === 'ingreso' ? 'entrada' : 'retiro', BankTransaction::CATEGORIES[$category][0].' de $'.number_format($amount, 2)." en {$account->label()}: {$concept}", $user, at: $date, logName: 'bancos');

            return $tx;
        });
    }

    /** Mueve dinero entre dos cuentas propias (p. ej. depositar la caja general al banco). */
    public function transfer(BankAccount $from, BankAccount $to, float $amount, Carbon $date, ?string $concept = null, ?User $user = null): string
    {
        if ($from->is($to)) {
            throw new BusinessRuleException('Elige dos cuentas distintas.');
        }

        return DB::transaction(function () use ($from, $to, $amount, $date, $concept, $user) {
            $from = BankAccount::lockForUpdate()->findOrFail($from->id);

            if ($amount > $from->balance() + 0.005) {
                throw new BusinessRuleException("Saldo insuficiente en {$from->label()}: hay $".number_format($from->balance(), 2).'.');
            }

            $id = (string) Str::uuid();
            $concept ??= "Traspaso de {$from->name} a {$to->name}";
            $this->record($from, 'egreso', $amount, $date, 'transferencia', $concept, user: $user, transferId: $id);
            $this->record($to, 'ingreso', $amount, $date, 'transferencia', $concept, user: $user, transferId: $id);
            AuditLog::record($from, 'enviado', 'Transferencia de $'.number_format($amount, 2)." de {$from->label()} a {$to->label()}", $user, at: $date, logName: 'bancos');

            return $id;
        });
    }

    public function reconcile(BankTransaction $tx, bool $reconciled = true): void
    {
        $tx->forceFill(['reconciled_at' => $reconciled ? now() : null])->save();
    }

    /**
     * Flujo de efectivo por mes, sin contar transferencias entre cuentas propias.
     *
     * @return Collection<int, array{month:string, label:string, income:float, expense:float, net:float}>
     */
    public function cashFlow(Carbon $from, Carbon $to, ?int $accountId = null): Collection
    {
        $rows = BankTransaction::query()
            ->whereBetween('date', [$from->copy()->startOfDay()->toDateTimeString(), $to->copy()->endOfDay()->toDateTimeString()])
            ->where('category', '!=', 'transferencia')
            ->when($accountId, fn ($q) => $q->where('bank_account_id', $accountId))
            ->get(['date', 'type', 'amount']);

        $months = collect();
        for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonth()) {
            $key = $m->format('Y-m');
            $group = $rows->filter(fn ($r) => $r->date->format('Y-m') === $key);
            $income = round((float) $group->where('type', 'ingreso')->sum('amount'), 2);
            $expense = round((float) $group->where('type', 'egreso')->sum('amount'), 2);
            $months->push(['month' => $key, 'label' => ucfirst($m->translatedFormat('M Y')), 'income' => $income, 'expense' => $expense, 'net' => round($income - $expense, 2)]);
        }

        return $months;
    }
}
