<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

class ReviewerNotificationPrivacy
{
    public static function redactFor(User $user, DatabaseNotification $notification): void
    {
        if (! $user->isDictaminador() || $notification->type !== NuevaPostulacion::class) {
            return;
        }

        $data = $notification->data;
        $data['mensaje'] = 'Hay una actualización en las postulaciones. Consulta el conteo por convocatoria.';
        unset($data['postulacion_id']);

        $notification->setAttribute('data', $data);
    }
}
