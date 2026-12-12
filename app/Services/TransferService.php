<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\TransferStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Traspaso entre almacenes: borrador -> en tránsito (sale del origen) -> recibido (entra al destino).
 * Mientras está en tránsito la mercancía no cuenta en ningún almacén.
 */
class TransferService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * @param  array{from_warehouse_id:int|string, to_warehouse_id:int|string, notes?:string|null}  $data
     * @param  array<int, array<string, mixed>>  $items
     */
    public function saveDraft(?Transfer $transfer, array $data, array $items, ?User $user = null): Transfer
    {
        if ($transfer && $transfer->status !== TransferStatus::Borrador) {
            throw new BusinessRuleException('Solo se pueden editar traspasos en borrador.');
        }

        if ((int) $data['from_warehouse_id'] === (int) $data['to_warehouse_id']) {
            throw new BusinessRuleException('El almacén de origen y el de destino deben ser distintos.');
        }

        $items = array_values(array_filter($items, fn ($i) => ! empty($i['product_id'])));

        if ($items === []) {
            throw new BusinessRuleException('El traspaso debe tener al menos un producto.');
        }

        return DB::transaction(function () use ($transfer, $data, $items, $user) {
            $transfer ??= new Transfer(['user_id' => $user?->id, 'status' => TransferStatus::Borrador]);
            $transfer->fill([
                'from_warehouse_id' => Warehouse::findOrFail($data['from_warehouse_id'])->id,
                'to_warehouse_id' => Warehouse::findOrFail($data['to_warehouse_id'])->id,
                'notes' => $data['notes'] ?? null,
            ]);
            $transfer->save();
            $transfer->items()->delete();

            foreach ($items as $row) {
                $product = Product::findOrFail($row['product_id']);
                $quantity = (int) $row['quantity'];

                if ($quantity <= 0) {
                    throw new BusinessRuleException("La cantidad de {$product->sku} debe ser mayor a cero.");
                }

                $transfer->items()->create(['product_id' => $product->id, 'quantity' => $quantity]);
            }

            return $transfer->refresh();
        });
    }

    public function send(Transfer $transfer, ?User $user = null, ?Carbon $at = null): Transfer
    {
        return DB::transaction(function () use ($transfer, $user, $at) {
            $transfer = Transfer::lockForUpdate()->with(['items.product', 'fromWarehouse', 'toWarehouse'])->findOrFail($transfer->id);

            if ($transfer->status !== TransferStatus::Borrador) {
                throw new BusinessRuleException('El traspaso ya fue enviado o cancelado.');
            }

            $transfer->folio = 'TR-'.str_pad((string) $transfer->id, 6, '0', STR_PAD_LEFT);

            foreach ($transfer->items as $item) {
                $this->inventory->move($item->product, MovementType::TraspasoSalida, -$item->quantity,
                    notes: "Traspaso {$transfer->folio} a {$transfer->toWarehouse->name}",
                    user: $user, at: $at, warehouse: $transfer->fromWarehouse, transfer: $transfer);
            }

            $transfer->status = TransferStatus::EnTransito;
            $transfer->sent_at = $at ?? now();
            $transfer->save();

            AuditLog::record($transfer, 'enviado', "Traspaso {$transfer->folio} enviado de {$transfer->fromWarehouse->name} a {$transfer->toWarehouse->name}", $user, at: $at);

            return $transfer;
        });
    }

    public function receive(Transfer $transfer, ?User $user = null, ?Carbon $at = null): Transfer
    {
        return DB::transaction(function () use ($transfer, $user, $at) {
            $transfer = Transfer::lockForUpdate()->with(['items.product', 'fromWarehouse', 'toWarehouse'])->findOrFail($transfer->id);

            if ($transfer->status !== TransferStatus::EnTransito) {
                throw new BusinessRuleException('Solo se reciben traspasos en tránsito.');
            }

            foreach ($transfer->items as $item) {
                $this->inventory->move($item->product, MovementType::TraspasoEntrada, $item->quantity,
                    notes: "Traspaso {$transfer->folio} desde {$transfer->fromWarehouse->name}",
                    user: $user, at: $at, warehouse: $transfer->toWarehouse, transfer: $transfer);
            }

            $transfer->status = TransferStatus::Recibido;
            $transfer->received_at = $at ?? now();
            $transfer->save();

            AuditLog::record($transfer, 'recibido', "Traspaso {$transfer->folio} recibido en {$transfer->toWarehouse->name}", $user, at: $at);

            return $transfer;
        });
    }

    /** Un traspaso en tránsito que se cancela regresa la mercancía al almacén de origen. */
    public function cancel(Transfer $transfer, ?User $user = null): Transfer
    {
        return DB::transaction(function () use ($transfer, $user) {
            $transfer = Transfer::lockForUpdate()->with(['items.product', 'fromWarehouse'])->findOrFail($transfer->id);

            if (in_array($transfer->status, [TransferStatus::Recibido, TransferStatus::Cancelado], true)) {
                throw new BusinessRuleException('El traspaso ya está '.mb_strtolower($transfer->status->label()).'.');
            }

            if ($transfer->status === TransferStatus::EnTransito) {
                foreach ($transfer->items as $item) {
                    $this->inventory->move($item->product, MovementType::TraspasoEntrada, $item->quantity,
                        notes: "Cancelación del traspaso {$transfer->folio}",
                        user: $user, warehouse: $transfer->fromWarehouse, transfer: $transfer);
                }
            }

            $transfer->status = TransferStatus::Cancelado;
            $transfer->cancelled_at = now();
            $transfer->save();

            AuditLog::record($transfer, 'cancelado', 'Traspaso '.$transfer->displayFolio().' cancelado', $user);

            return $transfer;
        });
    }
}
