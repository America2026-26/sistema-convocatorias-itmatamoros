<?php

namespace App\Notifications;

use App\Models\Postulacion;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SolicitudDevolucionPostulacion extends Notification
{
    use Queueable;

    public function __construct(private readonly Postulacion $postulacion) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'titulo' => 'Solicitud de corrección de expediente',
            'mensaje' => 'El usuario '.$this->postulacion->user->name
                .' solicita corregir el expediente #'.$this->postulacion->id
                .' de la convocatoria '.$this->postulacion->convocatoria->titulo.'.',
            'url' => route('admin.postulaciones.index'),
        ];
    }
}
