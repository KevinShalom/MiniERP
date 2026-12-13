<?php

namespace App\Http\Controllers;

use App\Models\CashSession;
use App\Models\Sale;
use App\Services\CashRegisterService;
use Illuminate\Http\Request;

/** Tickets de 80 mm para impresora térmica: venta de mostrador y corte de caja. */
class PosPrintController extends Controller
{
    public function ticket(Request $request, Sale $sale)
    {
        $user = $request->user();
        abort_unless($sale->isPosSale(), 404);
        abort_unless(
            ($user->can('pos.usar') && $sale->cashSession?->user_id === $user->id) || $user->can('caja.supervisar') || $user->can('ventas.ver'),
            403
        );
        abort_unless($user->canUseWarehouse($sale->warehouse_id), 403);

        return view('pos.ticket', [
            'sale' => $sale->load(['items.product', 'customer', 'warehouse', 'cashSession.user']),
            'emisor' => config('minierp.emisor'),
            'autoprint' => $request->boolean('print'),
        ]);
    }

    public function close(Request $request, CashSession $session, CashRegisterService $register)
    {
        $user = $request->user();
        abort_unless(($user->can('caja.supervisar') && $user->canUseWarehouse($session->warehouse_id)) || $session->user_id === $user->id, 403);
        abort_if($session->isOpen(), 404);

        return view('pos.close-ticket', [
            'session' => $session->load(['user', 'warehouse', 'closer', 'movements']),
            'summary' => $register->summary($session),
            'emisor' => config('minierp.emisor'),
            'autoprint' => $request->boolean('print'),
        ]);
    }
}
