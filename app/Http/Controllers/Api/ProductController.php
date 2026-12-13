<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->can('productos.ver'), 403);

        $products = Product::query()
            ->with(['category', 'stocks.warehouse'])
            ->search($request->string('search')->toString() ?: null)
            ->when($request->boolean('low_stock'), fn ($q) => $q->lowStock())
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->orderBy('name')
            ->paginate(min($request->integer('per_page', 20), 100));

        return ProductResource::collection($products);
    }

    public function show(Request $request, Product $product)
    {
        abort_unless($request->user()->can('productos.ver'), 403);

        return new ProductResource($product->load(['category', 'stocks.warehouse']));
    }
}
