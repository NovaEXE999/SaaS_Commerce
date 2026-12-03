<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreExpenseRequest;
use App\Models\FinancialMovement;
use App\Services\BookingAvailability;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FinancialMovementController extends Controller
{
    public function __construct(private readonly BookingAvailability $availability) {}

    /**
     * Lista el libro mayor del negocio y sus saldos registrados.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', FinancialMovement::class);

        $business = $request->user()->business;
        $timezone = $this->availability->timezoneFor($business);
        $movementsQuery = FinancialMovement::query()
            ->where('business_id', $business->id);

        $ingresos = (float) (clone $movementsQuery)
            ->where('direction', 'income')
            ->sum('amount');
        $egresos = (float) (clone $movementsQuery)
            ->where('direction', 'expense')
            ->sum('amount');

        $movements = $movementsQuery
            ->with('actor:id,name')
            ->orderByDesc('transacted_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (FinancialMovement $movement) => [
                'id' => $movement->id,
                'type' => $movement->type,
                'direction' => $movement->direction,
                'amount' => (float) $movement->amount,
                'description' => $movement->description,
                'category' => $movement->metadata['category'] ?? null,
                'payment_method' => $movement->metadata['payment_method'] ?? null,
                'date' => $movement->transacted_at->setTimezone($timezone)->format('d/m/Y'),
                'actor' => $movement->actor?->name ?? 'Sistema',
            ]);

        return Inertia::render('FinancialMovements/Index', [
            'movements' => $movements,
            'summary' => [
                'income' => $ingresos,
                'expense' => $egresos,
                'balance' => $ingresos - $egresos,
            ],
        ]);
    }

    /**
     * Registra un egreso sin permitir alterar ingresos que proceden de ventas.
     */
    public function store(StoreExpenseRequest $request)
    {
        $this->authorize('create', FinancialMovement::class);

        $validated = $request->validated();
        $business = $request->user()->business;
        $timezone = $this->availability->timezoneFor($business);

        DB::transaction(function () use ($request, $validated, $business, $timezone): void {
            $movement = FinancialMovement::create([
                'business_id' => $business->id,
                'actor_id' => $request->user()->id,
                'type' => 'expense',
                'direction' => 'expense',
                'amount' => $validated['amount'],
                'description' => $validated['description'],
                'metadata' => [
                    'category' => $validated['category'],
                    'payment_method' => $validated['payment_method'] ?? null,
                ],
                'transacted_at' => CarbonImmutable::parse($validated['transacted_on'], $timezone)->startOfDay(),
            ]);

            AuditLogger::record(
                $business->id,
                $request->user()->id,
                'financial.expense_recorded',
                $movement,
                null,
                [
                    'amount' => $movement->amount,
                    'category' => $validated['category'],
                    'transacted_on' => $validated['transacted_on'],
                ],
                $request->ip(),
            );
        }, 3);

        return to_route('financial-movements.index')->with('success', 'Egreso registrado correctamente.');
    }
}
