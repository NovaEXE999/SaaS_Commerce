<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditController extends Controller
{
    /**
     * Display the Global Audit tray for administrators.
     */
    public function index(Request $request): Response
    {
        // Solo admins tienen acceso a la bandeja de auditoría
        if ($request->user()->role !== 'admin') {
            abort(403, 'Acceso restringido para administradores.');
        }

        $businessId = $request->user()->business_id;

        // 1. Citas canceladas o reagendadas con justificación (acotado: la bandeja no pagina aún)
        $appointmentAudits = Appointment::with(['customer:id,name', 'user:id,name'])
            ->where('business_id', $businessId)
            ->whereIn('status', ['cancelada', 'reagendada'])
            ->orderBy('updated_at', 'desc')
            ->limit(50)
            ->get();

        // 2. Ventas con comprobante de pago por transferencia (acotado)
        $transferSales = Sale::with('user:id,name')
            ->where('business_id', $businessId)
            ->where('payment_method', 'transferencia')
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        // 3. Productos inhabilitados (Soft Deletes, acotado)
        $deletedProducts = Product::onlyTrashed()
            ->where('business_id', $businessId)
            ->select('id', 'business_id', 'name', 'price', 'stock', 'deleted_at')
            ->orderBy('deleted_at', 'desc')
            ->limit(50)
            ->get();

        // 4. Empleados inhabilitados (Soft Deletes, acotado)
        $disabledEmployees = User::onlyTrashed()
            ->where('business_id', $businessId)
            ->select('id', 'name', 'email', 'role', 'deleted_at')
            ->orderBy('deleted_at', 'desc')
            ->limit(50)
            ->get();

        // 5. Bitácora inmutable (paginada): quién hizo qué, con valores antes/después.
        $auditTrail = AuditLog::with('actor:id,name')
            ->where('business_id', $businessId)
            ->latest()
            ->paginate(15, ['*'], 'audit_page')
            ->withQueryString();

        return Inertia::render('Audit/Index', [
            'appointmentAudits' => $appointmentAudits,
            'transferSales' => $transferSales,
            'deletedProducts' => $deletedProducts,
            'disabledEmployees' => $disabledEmployees,
            'auditTrail' => $auditTrail,
        ]);
    }
}
