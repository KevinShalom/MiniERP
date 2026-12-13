<?php

namespace App\Services;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/** Atajo para registrar eventos de negocio (confirmar, cancelar, recibir, cobrar) en la bitácora. */
class AuditLog
{
    public static function record(Model $subject, string $event, string $description, ?User $user = null, array $properties = [], ?DateTimeInterface $at = null, ?string $logName = null): void
    {
        $logger = activity($logName ?? self::logNameFor($subject))
            ->performedOn($subject)
            ->event($event)
            ->withProperties($properties);

        if ($user ??= auth()->user()) {
            $logger->causedBy($user);
        }

        if ($at) {
            $logger->createdAt($at);
        }

        $logger->log($description);
    }

    private static function logNameFor(Model $subject): string
    {
        return match (class_basename($subject)) {
            'Sale' => 'ventas',
            'PurchaseOrder' => 'compras',
            'Payment' => 'cobranza',
            'Transfer' => 'traspasos',
            'Role', 'User' => 'usuarios',
            'SupplierPayment' => 'cuentas-por-pagar',
            'CreditNote' => 'devoluciones',
            'CashSession' => 'caja',
            default => 'sistema',
        };
    }
}
