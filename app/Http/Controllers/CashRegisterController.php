<?php

namespace App\Http\Controllers;

use App\Http\Requests\CloseCashRegisterRequest;
use App\Http\Requests\OpenCashRegisterRequest;
use App\Models\Business;
use App\Models\CashRegister;
use App\Services\CashDrawer;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CashRegisterController extends Controller
{
    public function __construct(private readonly CashDrawer $cashDrawer) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CashRegister::class);

        $business = $request->user()->business;
        $current = $this->cashDrawer->current($business);

        return Inertia::render('CashRegisters/Index', [
            'current' => $current === null ? null : [
                'id' => $current->id,
                'opening_amount' => (float) $current->opening_amount,
                'opened_at' => $current->opened_at->format('d/m/Y H:i'),
                'expected_amount' => $this->cashDrawer->expectedAmount($current),
                'opened_by' => $current->opener?->name,
            ],
            'closures' => CashRegister::with(['opener:id,name', 'closer:id,name'])
                ->where('business_id', $business->id)
                ->where('status', 'closed')
                ->latest('closed_at')
                ->limit(20)
                ->get()
                ->map(fn (CashRegister $cashRegister) => [
                    'id' => $cashRegister->id,
                    'opened_at' => $cashRegister->opened_at->format('d/m/Y H:i'),
                    'closed_at' => $cashRegister->closed_at?->format('d/m/Y H:i'),
                    'opening_amount' => (float) $cashRegister->opening_amount,
                    'expected_amount' => (float) $cashRegister->expected_amount,
                    'counted_amount' => (float) $cashRegister->counted_amount,
                    'difference_amount' => (float) $cashRegister->difference_amount,
                    'opened_by' => $cashRegister->opener?->name,
                    'closed_by' => $cashRegister->closer?->name,
                ]),
        ]);
    }

    public function open(OpenCashRegisterRequest $request)
    {
        $this->authorize('create', CashRegister::class);

        $cashRegister = DB::transaction(function () use ($request): CashRegister {
            $business = Business::whereKey($request->user()->business_id)->lockForUpdate()->firstOrFail();

            if ($this->cashDrawer->current($business) !== null) {
                abort(422, 'Ya hay una caja abierta para este negocio. Debe cerrarla antes de abrir otra.');
            }

            $cashRegister = CashRegister::create([
                'business_id' => $business->id,
                'opened_by' => $request->user()->id,
                'opening_amount' => $request->validated('opening_amount'),
                'status' => 'open',
                'opened_at' => now(),
            ]);

            AuditLogger::record(
                $business->id,
                $request->user()->id,
                'cash_register.opened',
                $cashRegister,
                null,
                ['opening_amount' => $cashRegister->opening_amount],
                $request->ip(),
            );

            return $cashRegister;
        }, 3);

        return to_route('cash-registers.index')->with('success', "Caja #{$cashRegister->id} abierta correctamente.");
    }

    public function close(CloseCashRegisterRequest $request, CashRegister $cashRegister)
    {
        $this->authorize('close', $cashRegister);

        DB::transaction(function () use ($request, $cashRegister): void {
            $cashRegister = CashRegister::where('business_id', $request->user()->business_id)
                ->lockForUpdate()
                ->findOrFail($cashRegister->id);

            if ($cashRegister->status !== 'open') {
                abort(422, 'Esta caja ya fue cerrada.');
            }

            $expectedAmount = $this->cashDrawer->expectedAmount($cashRegister);
            $countedAmount = (float) $request->validated('counted_amount');

            $cashRegister->update([
                'closed_by' => $request->user()->id,
                'expected_amount' => $expectedAmount,
                'counted_amount' => $countedAmount,
                'difference_amount' => $countedAmount - $expectedAmount,
                'status' => 'closed',
                'closed_at' => now(),
            ]);

            AuditLogger::record(
                $cashRegister->business_id,
                $request->user()->id,
                'cash_register.closed',
                $cashRegister,
                null,
                [
                    'expected_amount' => $expectedAmount,
                    'counted_amount' => $countedAmount,
                    'difference_amount' => $countedAmount - $expectedAmount,
                ],
                $request->ip(),
            );
        }, 3);

        return to_route('cash-registers.index')->with('success', 'Caja cerrada y arqueada correctamente.');
    }
}
