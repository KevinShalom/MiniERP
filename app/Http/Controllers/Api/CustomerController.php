<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->can('ventas.gestionar'), 403);

        return CustomerResource::collection(
            Customer::query()
                ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->search.'%')->orWhere('rfc', 'like', '%'.$request->search.'%'))
                ->orderBy('name')
                ->paginate(20)
        );
    }
}
