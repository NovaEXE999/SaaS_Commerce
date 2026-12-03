<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CustomerController extends Controller
{
    /**
     * Return a compact, tenant-scoped customer list for appointment lookup.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $term = trim($validated['query']);

        $customers = Customer::query()
            ->where('business_id', $request->user()->business_id)
            ->where(function ($query) use ($term) {
                $query->where('name', 'like', "%{$term}%")
                    ->orWhere('identification', 'like', "%{$term}%");
            })
            ->select('id', 'name', 'identification')
            ->orderBy('name')
            ->limit(8)
            ->get();

        return response()->json(['customers' => $customers]);
    }

    /**
     * Display a listing of the customers for the current business.
     * Available to both administrators and employees.
     */
    public function index(Request $request)
    {
        // Multi-tenant: Only get customers from this user's business
        $businessId = $request->user()->business_id;

        $customers = Customer::where('business_id', $businessId)
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->trim();
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('identification', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->withCount('appointments')
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Customers/Index', [
            'customers' => $customers,
            'filters' => $request->only('search'),
        ]);
    }

    /**
     * Store a newly created customer in storage.
     */
    public function store(StoreCustomerRequest $request)
    {
        $validated = $request->validated();

        // Automatically assign to the logged-in user's business
        $request->user()->business->customers()->create($validated);

        return redirect()->back()->with('success', 'Cliente creado exitosamente.');
    }

    /**
     * Update the specified customer in storage.
     */
    public function update(UpdateCustomerRequest $request, Customer $customer)
    {
        $validated = $request->validated();

        $customer->update($validated);

        return redirect()->back()->with('success', 'Cliente actualizado correctamente.');
    }

    /**
     * Remove the specified customer from storage.
     *
     * Customers with scheduled appointments cannot be deleted to preserve
     * the audit trail (appointments cascade on customer delete).
     */
    public function destroy(Request $request, Customer $customer)
    {
        $this->authorize('delete', $customer);

        if ($customer->appointments()->exists()) {
            return redirect()->back()->withErrors([
                'error' => 'No se puede eliminar el cliente porque tiene citas registradas.',
            ]);
        }

        $customer->delete();

        return redirect()->back()->with('success', 'Cliente eliminado exitosamente.');
    }
}
