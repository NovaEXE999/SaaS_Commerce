<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, int $id): bool {
    return (int) $user->id === $id;
});

/*
 * Turnero de un negocio.
 *
 * El canal es privado para que un usuario de otro tenant no pueda escuchar
 * la agenda ajena. Se autoriza por `business_id`, no por rol: cualquier
 * empleado del negocio puede ver la pantalla de turnos.
 */
Broadcast::channel('business.{businessId}.turns', function (User $user, int $businessId): bool {
    return (int) $user->business_id === $businessId;
});
