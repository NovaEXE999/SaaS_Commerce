<?php

namespace App\Services;

use App\Models\Business;
use App\Models\CashRegister;
use App\Models\FinancialMovement;
use Carbon\CarbonInterface;

class CashDrawer
{
    public function current(Business $business): ?CashRegister
    {
        return CashRegister::where('business_id', $business->id)
            ->where('status', 'open')
            ->latest('opened_at')
            ->first();
    }

    public function expectedAmount(CashRegister $cashRegister, ?CarbonInterface $until = null): float
    {
        $until ??= now();

        $movements = FinancialMovement::where('business_id', $cashRegister->business_id)
            ->whereBetween('created_at', [$cashRegister->opened_at, $until])
            ->where('metadata->payment_method', 'efectivo');

        $cashIncome = (float) (clone $movements)
            ->where('direction', 'income')
            ->sum('amount');
        $cashExpense = (float) (clone $movements)
            ->where('direction', 'expense')
            ->sum('amount');

        return (float) $cashRegister->opening_amount + $cashIncome - $cashExpense;
    }
}
