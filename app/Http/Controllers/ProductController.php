<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProductController extends Controller
{
    /**
     * Display a listing of the products for the current business.
     */
    public function index(Request $request)
    {
        // Multi-tenant: Only get products from this user's business
        $businessId = $request->user()->business_id;

        $products = Product::where('business_id', $businessId)
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->trim();
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Products/Index', [
            'products' => $products,
            'filters' => $request->only('search'),
        ]);
    }

    /**
     * Store a newly created product in storage.
     */
    public function store(StoreProductRequest $request)
    {
        $validated = $request->validated();

        // Automatically assign to the logged-in user's business
        $request->user()->business->products()->create($validated);

        return redirect()->back()->with('success', 'Producto creado exitosamente.');
    }

    /**
     * Update the specified product in storage.
     */
    public function update(UpdateProductRequest $request, Product $product)
    {
        $validated = $request->validated();

        $product->update($validated);

        return redirect()->back()->with('success', 'Producto actualizado correctamente.');
    }

    /**
     * Remove the specified product from storage (Soft Delete).
     */
    public function destroy(Request $request, Product $product)
    {
        $this->authorize('delete', $product);

        $product->delete(); // This triggers a Soft Delete because of the trait in the Model

        AuditLogger::record(
            $request->user()->business_id,
            $request->user()->id,
            'product.disabled',
            $product,
            ['name' => $product->name, 'stock' => $product->stock],
            null,
            $request->ip(),
        );

        return redirect()->back()->with('success', 'Producto inhabilitado exitosamente.');
    }
}
