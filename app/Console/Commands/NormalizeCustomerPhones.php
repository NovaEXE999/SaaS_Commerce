<?php

namespace App\Console\Commands;

use App\Models\Customer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('customers:normalize-phones {--apply : Persiste los cambios tras validar que no existan colisiones}')]
#[Description('Previsualiza o normaliza teléfonos colombianos de clientes a E.164.')]
class NormalizeCustomerPhones extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $changes = [];
        $invalid = [];
        $seen = [];
        $collisions = [];

        Customer::query()->whereNotNull('phone')->lazyById()->each(function (Customer $customer) use (&$changes, &$invalid, &$seen, &$collisions): void {
            $normalized = $this->normalize($customer->phone);

            if ($normalized === null) {
                $invalid[] = $customer->id;

                return;
            }

            $key = "{$customer->business_id}:{$normalized}";
            if (isset($seen[$key]) && $seen[$key] !== $customer->id) {
                $collisions[$key] = [$seen[$key], $customer->id];

                return;
            }

            $seen[$key] = $customer->id;

            if ($customer->phone !== $normalized) {
                $changes[$customer->id] = $normalized;
            }
        });

        $this->info('Cambios propuestos: '.count($changes));
        $this->warn('Teléfonos inválidos: '.count($invalid));
        $this->warn('Colisiones: '.count($collisions));

        if (! $this->option('apply')) {
            $this->comment('Vista previa solamente. Ejecute con --apply cuando no haya inválidos ni colisiones.');

            return self::SUCCESS;
        }

        if ($invalid !== [] || $collisions !== []) {
            $this->error('No se aplicaron cambios: resuelva teléfonos inválidos y colisiones primero.');

            return self::FAILURE;
        }

        foreach ($changes as $customerId => $phone) {
            Customer::whereKey($customerId)->update(['phone' => $phone]);
        }

        $this->info('Normalización completada: '.count($changes).' teléfonos actualizados.');

        return self::SUCCESS;
    }

    private function normalize(string $phone): ?string
    {
        $value = trim($phone);
        $digits = preg_replace('/\D+/', '', $value);

        if ($digits === null || $digits === '') {
            return null;
        }

        if (str_starts_with($value, '00')) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 10 && str_starts_with($digits, '3')) {
            $digits = '57'.$digits;
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? '+'.$digits : null;
    }
}
