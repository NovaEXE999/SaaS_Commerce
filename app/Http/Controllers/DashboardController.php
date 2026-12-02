<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Render the multi-tenant bento-grid dashboard with dynamic metrics and financial reports.
     */
    public function index(Request $request): Response
    {
        $business = $request->user()->business;
        $businessId = $business->id;

        // Métricas cacheadas 60s por negocio (el dashboard recalculaba todo en cada visita).
        $dashboard = Cache::remember("dashboard:{$businessId}", 60, function () use ($business, $businessId) {
            $todayStart = Carbon::today()->startOfDay();
            $todayEnd = Carbon::today()->endOfDay();
            $yesterdayStart = Carbon::yesterday()->startOfDay();
            $yesterdayEnd = Carbon::yesterday()->endOfDay();

            // 1. Métricas de Ventas de Hoy vs Ayer (whereBetween usa el índice compuesto)
            $todaySales = (float) Sale::where('business_id', $businessId)
                ->whereBetween('created_at', [$todayStart, $todayEnd])
                ->sum('total_amount');

            $yesterdaySales = (float) Sale::where('business_id', $businessId)
                ->whereBetween('created_at', [$yesterdayStart, $yesterdayEnd])
                ->sum('total_amount');

            $salesChange = 0;
            if ($yesterdaySales > 0) {
                $salesChange = round((($todaySales - $yesterdaySales) / $yesterdaySales) * 100, 1);
            } elseif ($todaySales > 0) {
                $salesChange = 100.0;
            }

            // 2. Gráfico Financiero de los últimos 7 días (ApexCharts)
            // Una sola consulta agrupada en lugar de 7 consultas individuales.
            $chartStart = Carbon::today()->subDays(6)->startOfDay();

            $chartTotals = Sale::where('business_id', $businessId)
                ->where('created_at', '>=', $chartStart)
                ->selectRaw('DATE(created_at) as sale_day, SUM(total_amount) as day_total')
                ->groupBy('sale_day')
                ->pluck('day_total', 'sale_day');

            $chartCategories = [];
            $chartData = [];

            for ($i = 6; $i >= 0; $i--) {
                $date = Carbon::today()->subDays($i);
                $key = $date->toDateString();
                $dayLabel = $date->translatedFormat('D d');
                $chartCategories[] = ucfirst($dayLabel);
                $chartData[] = (float) ($chartTotals[$key] ?? 0);
            }

            // 3. Clientes y Puntos
            $newCustomersCount = Customer::where('business_id', $businessId)
                ->where('created_at', '>=', Carbon::now()->subDays(30))
                ->count();

            $totalPoints = (int) Customer::where('business_id', $businessId)
                ->sum('points');

            // 4. Datos específicos por tipo de negocio
            $upcomingAppointments = [];
            $lowStockProducts = [];
            $lowStockCount = 0;

            if ($business->type === 'barberia') {
                /*
                 * Eloquent Collections no implementan JsonSerializable, así
                 * que al serializar el payload de Inertia se convertían en
                 * `Illuminate\Database\Eloquent\Collection` y llegaban al
                 * cliente como __PHP_Incomplete_Class sin datos. El panel
                 * mostraba "Invalid Date" y el nombre del barbero vacío.
                 *
                 * toArray() fuerza un array plano y el JSON sale con la
                 * forma que el frontend espera.
                 */
                $upcomingAppointments = Appointment::with(['customer:id,name', 'user:id,name'])
                    ->where('business_id', $businessId)
                    ->whereIn('status', ['agendada', 'adelantada'])
                    ->orderBy('start_time', 'asc')
                    ->limit(4)
                    ->get()
                    ->map(fn (Appointment $appointment) => [
                        'id' => $appointment->id,
                        'start_time' => $appointment->start_time?->toIso8601String(),
                        'status' => $appointment->status,
                        'customer' => ['name' => $appointment->customer?->name],
                        'user' => ['name' => $appointment->user?->name],
                    ])
                    ->all();
            } else {
                // Tienda / Papelería: Alertas de stock mínimo configurables
                // Productos cuyo stock está en o por debajo de su umbral min_stock configurado,
                // o bien por debajo de 5 si no tienen umbral configurado (min_stock = 0).
                $lowStockQuery = Product::where('business_id', $businessId)
                    ->where(function ($query) {
                        $query->where(function ($q) {
                            $q->where('min_stock', '>', 0)
                                ->whereColumn('stock', '<=', 'min_stock');
                        })->orWhere(function ($q) {
                            $q->where('min_stock', 0)
                                ->where('stock', '<=', 5);
                        });
                    });

                // toArray() por la misma razón que las citas: una
                // Collection cruda llega al cliente como __PHP_Incomplete_Class.
                $lowStockProducts = (clone $lowStockQuery)
                    ->select('id', 'name', 'stock', 'min_stock', 'price')
                    ->orderBy('stock', 'asc')
                    ->limit(5)
                    ->get()
                    ->toArray();

                $lowStockCount = (clone $lowStockQuery)->count();
            }

            // 5. Conteo para bandeja de auditoría (acotado a 30 días: antes crecía sin cota)
            $auditWindow = Carbon::now()->subDays(30);
            $auditPendingCount = Appointment::where('business_id', $businessId)
                ->whereIn('status', ['cancelada', 'reagendada'])
                ->whereNotNull('justification')
                ->where('updated_at', '>=', $auditWindow)
                ->count() + Sale::where('business_id', $businessId)
                ->where('payment_method', 'transferencia')
                ->whereNotNull('payment_proof_path')
                ->where('created_at', '>=', $auditWindow)
                ->count();

            return [
                'metrics' => [
                    'todaySales' => $todaySales,
                    'yesterdaySales' => $yesterdaySales,
                    'salesChange' => $salesChange,
                    'newCustomersCount' => $newCustomersCount,
                    'totalPoints' => $totalPoints,
                    'lowStockCount' => $lowStockCount,
                    'auditPendingCount' => $auditPendingCount,
                    'chart' => [
                        'categories' => $chartCategories,
                        'series' => [
                            [
                                'name' => 'Ventas (COP)',
                                'data' => $chartData,
                            ],
                        ],
                    ],
                ],
                'upcomingAppointments' => $upcomingAppointments,
                'lowStockProducts' => $lowStockProducts,
            ];
        });

        return Inertia::render('Dashboard', $dashboard);
    }
}
