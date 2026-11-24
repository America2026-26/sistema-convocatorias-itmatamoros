<?php

namespace App\Notifications;

use App\Models\Postulacion;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NuevaPostulacion extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Postulacion $postulacion,
        private readonly string $titulo = 'Nueva postulación',
        private readonly ?string $mensaje = null,
    ) {}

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
            'titulo' => $this->titulo,
            'mensaje' => $this->mensaje
                ?? 'Se recibió una nueva postulación para '.$this->postulacion->convocatoria->titulo.'. Consulta el conteo de postulantes.',
            'url' => route('dictaminador.postulantes.index'),
        ];
    }
}
