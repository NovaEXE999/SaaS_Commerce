<?php

/*
 * Datos ficticios para la verificación manual en el navegador.
 *
 * Crea un tenant de barbería y uno de tienda, cada uno con catálogo,
 * clientes, ventas, citas y empleados. Es idempotente por nombre, así que
 * se puede volver a ejecutar sin duplicar nada.
 *
 * Uso: php artisan tinker --execute="require 'database/seeders/SmokeData.php';"
 */

use App\Models\Appointment;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

function seedBusiness(string $name, string $type, array $settings = []): Business
{
    return Business::firstOrCreate(
        ['name' => $name],
        ['type' => $type, 'settings' => $settings ?: null],
    );
}

function seedUser(Business $business, string $name, string $email, string $role): User
{
    return User::firstOrCreate(
        ['email' => $email],
        [
            'business_id' => $business->id,
            'name' => $name,
            'password' => Hash::make('demo1234'),
            'role' => $role,
            'email_verified_at' => now(),
        ],
    );
}

function seedCustomer(Business $business, string $name, string $phone, int $points = 0): Customer
{
    return Customer::firstOrCreate(
        ['business_id' => $business->id, 'phone' => $phone],
        ['name' => $name, 'points' => $points],
    );
}

// ===========================================================================
// BARBERÍA
// ===========================================================================

$barberia = seedBusiness('Barbería Demo', 'barberia', [
    'timezone' => 'America/Bogota',
    'hours' => [
        '1' => ['open' => '09:00', 'close' => '19:00'],
        '2' => ['open' => '09:00', 'close' => '19:00'],
        '3' => ['open' => '09:00', 'close' => '19:00'],
        '4' => ['open' => '09:00', 'close' => '19:00'],
        '5' => ['open' => '09:00', 'close' => '20:00'],
        '6' => ['open' => '10:00', 'close' => '18:00'],
        '7' => [],
    ],
]);

$adminBarberia = seedUser($barberia, 'Duña Demo', 'duena@demo.test', 'admin');
$mateo = seedUser($barberia, 'Mateo Ríos', 'mateo@demo.test', 'empleado');
$julian = seedUser($barberia, 'Julián Vega', 'julian@demo.test', 'empleado');
$laura = seedUser($barberia, 'Laura Gómez', 'laura@demo.test', 'empleado');

$servicios = [
    ['Corte clásico y degradado', 25000, 40, 'Corte personalizado con tijera o máquina, lavado y acabado premium.'],
    ['Perfilado y ritual de barba', 18000, 30, 'Toalla caliente, aceites esenciales, perfilada navaja libre y bálsamo hidratante.'],
    ['Combo completo imperial', 38000, 60, 'Corte de cabello completo, cuidado de barba y exfoliación facial relajante.'],
    ['Corte infantil', 15000, 25, 'Corte para niños menores de 10 años.'],
];

foreach ($servicios as [$nombre, $precio, $duracion, $descripcion]) {
    Service::firstOrCreate(
        ['business_id' => $barberia->id, 'name' => $nombre],
        ['description' => $descripcion, 'price' => $precio, 'duration_minutes' => $duracion],
    );
}

$cortes = [
    'Camilo Parsons' => '3001112233',
    'Andrés Morales' => '3002223344',
    'Nicolás Rojas' => '3003334455',
    'Santiago Pérez' => '3004445566',
];

$citas = [];

foreach ($cortes as $nombre => $telefono) {
    $cliente = seedCustomer($barberia, $nombre, $telefono, random_int(3, 25));
    $citas[] = $cliente;
}

// Citas repartidas entre pasado, hoy y próximos días para que el dashboard
// y el turnero tengan de dónde sacar.
$estados = ['completada', 'agendada', 'adelantada', 'cancelada'];
$barberos = [$mateo, $julian, $laura];

foreach ($citas as $index => $cliente) {
    $servicio = Service::where('business_id', $barberia->id)->get()[$index % 4];
    $estado = $estados[$index % 4];

    $inicio = match ($index) {
        0 => now()->subHours(3),
        1 => now()->addHours(2),
        2 => now()->addDays(1)->setTime(14, 0),
        default => now()->addDays(2)->setTime(10, 30),
    };

    $yaExiste = Appointment::where('business_id', $barberia->id)
        ->where('customer_id', $cliente->id)
        ->exists();

    if ($yaExiste) {
        continue;
    }

    $cita = Appointment::create([
        'business_id' => $barberia->id,
        'customer_id' => $cliente->id,
        'user_id' => $barberos[$index % 3]->id,
        'service_id' => $servicio->id,
        'price' => $servicio->price,
        'start_time' => $inicio,
        'status' => $estado,
        'justification' => $estado === 'cancelada' ? 'El cliente no puede asistir.' : null,
        'client_approved' => $estado === 'adelantada',
    ]);

    // Las citas completadas deben tener su venta para que coincidan con el
    // dashboard y con la bitácora.
    if ($estado === 'completada' && ! Sale::where('appointment_id', $cita->id)->exists()) {
        Sale::create([
            'business_id' => $barberia->id,
            'user_id' => $cita->user_id,
            'appointment_id' => $cita->id,
            'customer_id' => $cliente->id,
            'total_amount' => $servicio->price,
            'payment_method' => ['efectivo', 'tarjeta', 'transferencia'][$index % 3],
        ]);
    }
}

// ===========================================================================
// TIENDA
// ===========================================================================

$tienda = seedBusiness('Minimarket Demo', 'tienda');

$adminTienda = seedUser($tienda, 'Dueño Demo', 'dueno@demo.test', 'admin');

$catalogo = [
    ['Arroz Diana 500g', 3200, 40, 10],
    ['Aceite vegetal 1L', 7800, 25, 8],
    ['Leche entera 1L', 3600, 30, 6],
    ['Azúcar refinada 1kg', 4200, 20, 12],
    ['Pan tajado', 5400, 15, 3],
    ['Jabón en polvo 3kg', 12800, 12, 9],
    ['Pasta spaghetti 500g', 2900, 35, 15],
    ['Café molido 250g', 9500, 18, 5],
];

foreach ($catalogo as [$nombre, $precio, $stock, $minimo]) {
    Product::firstOrCreate(
        ['business_id' => $tienda->id, 'name' => $nombre],
        [
            'description' => 'Producto de demostración para la tienda.',
            'price' => $precio,
            'stock' => $stock,
            'min_stock' => $minimo,
        ],
    );
}

// Un producto deliberadamente por debajo del umbral, para que la alerta de
// stock crítico tenga algo que mostrar.
Product::firstOrCreate(
    ['business_id' => $tienda->id, 'name' => 'Atún en lata (crítico)'],
    ['description' => 'Producto con stock por debajo del mínimo.', 'price' => 4100, 'stock' => 2, 'min_stock' => 12],
);

$compradores = [
    'Rosa Hernández' => '3011111111',
    'Luis Stephenson' => '3022222222',
    'Sofía Ramírez' => '3033333333',
];

foreach ($compradores as $nombre => $telefono) {
    seedCustomer($tienda, $nombre, $telefono, random_int(5, 40));
}

/*
 * Ventas de los últimos 7 días para que la gráfica del panel tenga una
 * curva y no una línea plana.
 *
 * created_at se fija a mano porque Carbon::setTestNow no aplica dentro de
 * Eloquent::create de forma fiable para el atributo, y el dashboard agrupa
 * por DATE(created_at).
 */
$productosTienda = Product::where('business_id', $tienda->id)->get();

foreach (range(6, 0) as $diasAtras) {
    $marcaDelDia = now()->subDays($diasAtras)->setTime(random_int(9, 17), random_int(0, 59));

    $yaHayVentaEseDia = Sale::where('business_id', $tienda->id)
        ->whereDate('created_at', $marcaDelDia->toDateString())
        ->exists();

    if ($yaHayVentaEseDia) {
        continue;
    }

    foreach (range(1, random_int(2, 4)) as $ignored) {
        $producto = $productosTienda->random();
        $cantidad = random_int(1, 3);
        $total = $producto->price * $cantidad;

        $venta = new Sale([
            'business_id' => $tienda->id,
            'user_id' => $adminTienda->id,
            'total_amount' => $total,
            'payment_method' => ['efectivo', 'tarjeta', 'transferencia'][random_int(0, 2)],
        ]);

        $venta->created_at = $marcaDelDia;
        $venta->updated_at = $marcaDelDia;
        $venta->save();

        $venta->items()->create([
            'product_id' => $producto->id,
            'quantity' => $cantidad,
            'unit_price' => $producto->price,
            'subtotal' => $total,
        ]);
    }
}

// ===========================================================================

echo "\n Datos de demostración listos\n";
echo '--------------------------'."\n";
printf("Barbería Demo (id %d)\n", $barberia->id);
printf("  admin:  duena@demo.test / demo1234\n");
printf("  barberos: %s\n", collect($barberos)->pluck('name')->implode(', '));
printf("  servicios: %d | clientes: %d | citas: %d\n",
    Service::where('business_id', $barberia->id)->count(),
    Customer::where('business_id', $barberia->id)->count(),
    Appointment::where('business_id', $barberia->id)->count());
echo "\n";
printf("Minimarket Demo (id %d)\n", $tienda->id);
printf("  admin:  dueno@demo.test / demo1234\n");
printf("  productos: %d | clientes: %d | ventas: %d\n",
    Product::where('business_id', $tienda->id)->count(),
    Customer::where('business_id', $tienda->id)->count(),
    Sale::where('business_id', $tienda->id)->count());
echo "\n";
