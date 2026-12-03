<?php

namespace App\Actions;

use App\Models\FinancialMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RefundSale
{
    /**
     * Crea una devolución total inmutable y repone inventario cuando aplica.
     */
    public function execute(int $saleId, int $businessId, int $actorId, string $reason, ?string $ip): Sale
    {
        $sale = DB::transaction(function () use ($saleId, $businessId, $actorId, $reason, $ip): Sale {
            $sale = Sale::where('business_id', $businessId)
                ->lockForUpdate()
                ->findOrFail($saleId);

            $alreadyRefunded = FinancialMovement::where('business_id', $businessId)
                ->where('type', 'refund')
                ->where('reference_type', $sale->getMorphClass())
                ->where('reference_id', $sale->id)
                ->lockForUpdate()
                ->exists();

            if ($alreadyRefunded) {
                throw ValidationException::withMessages([
                    'sale' => 'Esta venta ya tiene una devolución registrada.',
                ]);
            }

            $items = $sale->items()
                ->lockForUpdate()
                ->get(['id', 'sale_id', 'product_id', 'quantity']);

            if ($items->isNotEmpty()) {
                $products = Product::withTrashed()
                    ->where('business_id', $businessId)
                    ->whereIn('id', $items->pluck('product_id'))
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($items as $item) {
                    $product = $products->get($item->product_id);

                    if ($product === null) {
                        throw ValidationException::withMessages([
                            'sale' => 'No se puede devolver una venta con productos que ya no pertenecen al negocio.',
                        ]);
                    }

                    $product->increment('stock', $item->quantity);
                }
            }

            FinancialMovement::create([
                'business_id' => $sale->business_id,
                'actor_id' => $actorId,
                'type' => 'refund',
                'direction' => 'expense',
                'amount' => $sale->total_amount,
                'description' => "Devolución de venta #{$sale->id}",
                'reference_type' => $sale->getMorphClass(),
                'reference_id' => $sale->id,
                'metadata' => [
                    'reason' => $reason,
                    'payment_method' => $sale->payment_method,
                    'appointment_id' => $sale->appointment_id,
                ],
                'transacted_at' => now(),
            ]);

            AuditLogger::record(
                $sale->business_id,
                $actorId,
                'sale.refunded',
                $sale,
                null,
                [
                    'total_amount' => $sale->total_amount,
                    'reason' => $reason,
                    'restocked_items' => $items->count(),
                ],
                $ip,
            );

            return $sale;
        }, 3);

        Cache::forget("dashboard:{$sale->business_id}");

        return $sale;
    }
}
