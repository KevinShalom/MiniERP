<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Http\Request;

class SaleController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function index(Request $request)
    {
        $this->authorizeSales($request);

        return SaleResource::collection(
            Sale::with('customer')
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
                ->latest('issued_at')
                ->paginate(20)
        );
    }

    public function show(Request $request, Sale $sale)
    {
        $this->authorizeSales($request);

        return new SaleResource($sale->load(['customer', 'items']));
    }

    /** Crea una venta en borrador. */
    public function store(Request $request)
    {
        $this->authorizeSales($request);

        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'issued_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'numeric', 'gt:0'],
        ]);

        $sale = $this->run(fn () => $this->sales->saveDraft(null, $data, $data['items'], $request->user()));

        return (new SaleResource($sale->load(['customer', 'items'])))->response()->setStatusCode(201);
    }

    public function confirm(Request $request, Sale $sale)
    {
        $this->authorizeSales($request);

        $sale = $this->run(fn () => $this->sales->confirm($sale, $request->user()));

        return new SaleResource($sale->load(['customer', 'items']));
    }

    private function authorizeSales(Request $request): void
    {
        abort_unless($request->user()->can('ventas.gestionar'), 403, 'No tienes permiso para ventas.');
    }

    private function run(callable $action)
    {
        try {
            return $action();
        } catch (BusinessRuleException $e) {
            abort(response()->json(['message' => $e->getMessage()], 422));
        }
    }
}
