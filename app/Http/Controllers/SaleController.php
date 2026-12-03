<?php

namespace App\Http\Controllers;

use App\Actions\RefundSale;
use App\Http\Requests\RefundSaleRequest;
use App\Models\Customer;
use App\Models\FinancialMovement;
use App\Models\PointRedemption;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Service;
use App\Models\User;
use App\Services\CashDrawer;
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

        $sales = Sale::with(['user:id,name', 'customer:id,name', 'items.product:id,name', 'serviceItems.service:id,name'])
            ->where('business_id', $businessId)
            ->withCount([
                'financialMovements as refunds_count' => fn ($query) => $query->where('type', 'refund'),
            ])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Sales/Index', [
            'sales' => $sales,
            'canRefund' => $request->user()->role === 'admin',
        ]);
    }

    /**
     * Muestra la interfaz del Punto de Venta (POS)
     */
    public function create(Request $request, CashDrawer $cashDrawer)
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

        $services = Service::where('business_id', $businessId)
            ->select('id', 'name', 'price', 'duration_minutes')
            ->orderBy('name')
            ->get();

        $providers = User::where('business_id', $businessId)
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $cashRegister = $cashDrawer->current($request->user()->business);

        return Inertia::render('Sales/Create', [
            'products' => $products,
            'customers' => $customers,
            'services' => $services,
            'providers' => $providers,
            'filters' => $request->only('search'),
            'cashRegister' => $cashRegister === null ? null : [
                'id' => $cashRegister->id,
                'expected_amount' => $cashDrawer->expectedAmount($cashRegister),
            ],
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
    public function store(Request $request, CashDrawer $cashDrawer)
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
            'cash_received' => 'nullable|numeric|min:0',
            'payment_proof' => 'required_if:payment_method,transferencia|image|max:5120', // max 5MB
            'products' => 'nullable|array',
            'products.*.id' => ['required', Rule::exists('products', 'id')->where('business_id', $businessId)],
            'products.*.quantity' => 'required|integer|min:1',
            'services' => 'nullable|array',
            'services.*.id' => ['required', Rule::exists('services', 'id')->where('business_id', $businessId)],
            'services.*.provider_id' => ['nullable', Rule::exists('users', 'id')->where('business_id', $businessId)],
            'services.*.quantity' => 'required|integer|min:1|max:20',
            'points_to_redeem' => 'nullable|integer|min:0',
        ]);

        if (empty($validated['products']) && empty($validated['services'])) {
            throw ValidationException::withMessages([
                'products' => 'Agrega al menos un producto o servicio al cobro.',
            ]);
        }

        $totalAmount = 0;
        $itemsData = [];
        $serviceItemsData = [];

        DB::beginTransaction();

        try {
            // 1. Verificar stock y calcular el total (una sola query con lock).
            $requestedItems = collect($validated['products'] ?? []);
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

            $requestedServices = collect($validated['services'] ?? []);
            $serviceIds = $requestedServices->pluck('id')->unique()->values();
            $services = Service::where('business_id', $businessId)
                ->whereIn('id', $serviceIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($requestedServices as $item) {
                $service = $services->get($item['id']);

                if ($service === null) {
                    throw new \Exception('Servicio no encontrado en tu negocio.');
                }

                $quantity = (int) $item['quantity'];
                $subtotal = $service->price * $quantity;
                $totalAmount += $subtotal;

                $serviceItemsData[] = [
                    'service_id' => $service->id,
                    'provider_id' => $item['provider_id'] ?? null,
                    'quantity' => $quantity,
                    'unit_price' => $service->price,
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

            $cashReceived = null;
            $changeDue = null;

            if ($validated['payment_method'] === 'efectivo') {
                $cashReceived = array_key_exists('cash_received', $validated)
                    ? (float) $validated['cash_received']
                    : $totalAmount;

                if ($cashReceived < $totalAmount) {
                    throw ValidationException::withMessages([
                        'cash_received' => 'El efectivo recibido no alcanza para cubrir el total de la venta.',
                    ]);
                }

                $changeDue = $cashReceived - $totalAmount;

                $cashRegister = $cashDrawer->current($request->user()->business);
                if ($cashRegister !== null && $cashDrawer->expectedAmount($cashRegister) < $changeDue) {
                    throw ValidationException::withMessages([
                        'cash_received' => 'La caja no tiene suficiente efectivo registrado para entregar este cambio.',
                    ]);
                }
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

            FinancialMovement::create([
                'business_id' => $sale->business_id,
                'actor_id' => $request->user()->id,
                'type' => $serviceItemsData === [] ? 'product_sale' : 'quick_sale',
                'direction' => 'income',
                'amount' => $sale->total_amount,
                'description' => $serviceItemsData === []
                    ? "Ingreso por venta #{$sale->id}"
                    : "Ingreso por cobro rápido #{$sale->id}",
                'reference_type' => $sale->getMorphClass(),
                'reference_id' => $sale->id,
                'metadata' => array_filter([
                    'payment_method' => $sale->payment_method,
                    'cash_received' => $cashReceived,
                    'change_due' => $changeDue,
                ], fn ($value) => $value !== null),
                'transacted_at' => $sale->created_at,
            ]);

            $sale->items()->createMany($itemsData);
            $sale->serviceItems()->createMany($serviceItemsData);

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
                    'products' => count($itemsData),
                    'services' => count($serviceItemsData),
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

    /**
     * Registra una devolución total sin modificar la venta original.
     */
    public function refund(RefundSaleRequest $request, Sale $sale, RefundSale $refundSale)
    {
        $this->authorize('refund', $sale);

        $refundSale->execute(
            $sale->id,
            $request->user()->business_id,
            $request->user()->id,
            $request->validated('reason'),
            $request->ip(),
        );

        return back()->with('success', 'Devolución registrada y stock repuesto correctamente.');
    }
}
