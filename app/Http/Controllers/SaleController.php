<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\PointRedemption;
use App\Models\Product;
use App\Models\Sale;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SaleController extends Controller
{
    /**
     * Historial de ventas para el negocio.
     */
    public function index(Request $request)
    {
        $businessId = $request->user()->business_id;

        $sales = Sale::with(['user:id,name', 'customer:id,name', 'items.product:id,name'])
            ->where('business_id', $businessId)
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Sales/Index', [
            'sales' => $sales,
        ]);
    }

    /**
     * Muestra la interfaz del Punto de Venta (POS)
     */
    public function create(Request $request)
    {
        $businessId = $request->user()->business_id;

        // Catálogo acotado: solo columnas que usa la caja, con búsqueda opcional.
        $products = Product::where('business_id', $businessId)
            ->where('stock', '>', 0)
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = $request->string('search')->trim();
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->select('id', 'name', 'price', 'stock')
            ->orderBy('name')
            ->limit(200)
            ->get();

        // Clientes para asignarles puntos (solo columnas del POS, acotado).
        $customers = Customer::where('business_id', $businessId)
            ->select('id', 'name', 'points', 'identification')
            ->orderBy('name')
            ->limit(200)
            ->get();

        return Inertia::render('Sales/Create', [
            'products' => $products,
            'customers' => $customers,
            'filters' => $request->only('search'),
        ]);
    }

    /**
     * Procesa la venta, reduce stock, aplica canje de puntos y asigna puntos nuevos.
     *
     * Reglas de puntos:
     * - Cada punto canjeado equivale a $1.000 COP de descuento sobre el total.
     * - El descuento no puede dejar el total en negativo (se topa al total).
     * - Tras el canje, el cliente acumula 1 punto por cada $5.000 COP del total final.
     */
    public function store(Request $request)
    {
        $businessId = $request->user()->business_id;

        // Normalizar: Inertia envía claves con null/centinelas, y Laravel ejecuta
        // las reglas sobre valores null cuando la clave está PRESENTE (solo se
        // saltan si la clave está ausente o la regla es nullable). Por eso se
        // eliminan del request en lugar de asignar null.
        $customerId = $request->input('customer_id');
        if (in_array($customerId, [null, '', 'none', 'null'], true)) {
            $request->request->remove('customer_id');
        }

        if (! $request->hasFile('payment_proof')) {
            $request->request->remove('payment_proof');
            $request->files->remove('payment_proof');
        }

        $validated = $request->validate([
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('business_id', $businessId)],
            'payment_method' => 'required|in:efectivo,transferencia,tarjeta',
            'payment_proof' => 'required_if:payment_method,transferencia|image|max:5120', // max 5MB
            'products' => 'required|array|min:1',
            'products.*.id' => ['required', Rule::exists('products', 'id')->where('business_id', $businessId)],
            'products.*.quantity' => 'required|integer|min:1',
            'points_to_redeem' => 'nullable|integer|min:0',
        ]);

        $totalAmount = 0;
        $itemsData = [];

        DB::beginTransaction();

        try {
            // 1. Verificar stock y calcular el total (una sola query con lock).
            $requestedItems = collect($validated['products']);
            $productIds = $requestedItems->pluck('id')->unique()->values();

            $lockedProducts = Product::where('business_id', $businessId)
                ->whereIn('id', $productIds)
                ->lockForUpdate() // Evita inconsistencias de stock si hay compras simultáneas
                ->get()
                ->keyBy('id');

            foreach ($requestedItems as $item) {
                $product = $lockedProducts->get($item['id']);

                if (! $product) {
                    throw new \Exception('Producto no encontrado en tu negocio.');
                }

                if ($product->stock < $item['quantity']) {
                    throw new \Exception("Stock insuficiente para el producto: {$product->name}");
                }

                // Reducir stock
                $product->stock -= $item['quantity'];
                $product->save();

                $subtotal = $product->price * $item['quantity'];
                $totalAmount += $subtotal;

                $itemsData[] = [
                    'product_id' => $product->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $product->price,
                    'subtotal' => $subtotal,
                ];
            }

            // 2. Canje de puntos (opcional, solo si hay cliente seleccionado)
            $pointsRedeemed = (int) ($validated['points_to_redeem'] ?? 0);
            $discountAmount = 0;
            $customer = null;

            if ($pointsRedeemed > 0) {
                if (empty($validated['customer_id'])) {
                    throw ValidationException::withMessages([
                        'points_to_redeem' => 'Seleccione un cliente para canjear puntos.',
                    ]);
                }

                $customer = Customer::where('business_id', $businessId)
                    ->lockForUpdate()
                    ->findOrFail($validated['customer_id']);

                if ($customer->points < $pointsRedeemed) {
                    throw ValidationException::withMessages([
                        'points_to_redeem' => "El cliente solo tiene {$customer->points} puntos disponibles.",
                    ]);
                }

                // 1 punto = $1.000 COP, topado al total de la venta
                $discountAmount = min($pointsRedeemed * 1000, $totalAmount);
                $totalAmount -= $discountAmount;
            } elseif (! empty($validated['customer_id'])) {
                $customer = Customer::where('business_id', $businessId)->find($validated['customer_id']);
            }

            // 3. Subir comprobante de pago si es transferencia
            $proofPath = null;
            if ($request->hasFile('payment_proof')) {
                $proofPath = $request->file('payment_proof')->store('payment_proofs', 'public');
            }

            // 4. Registrar la venta y sus ítems detallados
            $sale = Sale::create([
                'business_id' => $businessId,
                'user_id' => $request->user()->id,
                'customer_id' => $customer?->id,
                'total_amount' => $totalAmount,
                'payment_method' => $validated['payment_method'],
                'payment_proof_path' => $proofPath,
            ]);

            $sale->items()->createMany($itemsData);

            // 5. Registrar el canje vinculado a la venta y descontar puntos
            if ($pointsRedeemed > 0 && $customer) {
                PointRedemption::create([
                    'business_id' => $businessId,
                    'customer_id' => $customer->id,
                    'sale_id' => $sale->id,
                    'points_redeemed' => $pointsRedeemed,
                    'discount_amount' => $discountAmount,
                    'description' => "Canje aplicado en venta #{$sale->id}",
                ]);

                $customer->decrement('points', $pointsRedeemed);
                $customer->refresh();
            }

            // 6. Lógica de Puntos: 1 punto por cada 5.000 COP del total final
            if ($customer) {
                $pointsEarned = (int) floor($totalAmount / 5000);
                if ($pointsEarned > 0) {
                    $customer->increment('points', $pointsEarned);
                }
            }

            DB::commit();

            AuditLogger::record(
                $businessId,
                $request->user()->id,
                'sale.created',
                $sale,
                null,
                [
                    'total_amount' => $totalAmount,
                    'payment_method' => $validated['payment_method'],
                    'customer_id' => $customer?->id,
                    'items' => count($itemsData),
                ],
                $request->ip(),
            );

            // El dashboard está cacheado 60s: invalidar para que la venta se refleje de inmediato.
            Cache::forget("dashboard:{$businessId}");

            // Retornamos con mensaje de éxito (podemos redirigir al dashboard o limpiar la caja)
            return redirect()->route('dashboard')->with('success', 'Venta registrada exitosamente.');

        } catch (\Exception $e) {
            DB::rollBack();

            if ($e instanceof ValidationException) {
                throw $e;
            }

            Log::error('Error al registrar venta en POS', [
                'business_id' => $businessId,
                'error' => $e->getMessage(),
            ]);

            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
