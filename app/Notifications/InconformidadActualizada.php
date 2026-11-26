<?php

namespace App\Notifications;

use App\Models\Inconformidad;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class InconformidadActualizada extends Notification
{
    use Queueable;

    public function __construct(
        private readonly Inconformidad $inconformidad,
        private readonly string $titulo,
        private readonly string $mensaje,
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
            'mensaje' => $this->mensaje,
            'url' => route('admin.inconformidades.show', $this->inconformidad),
            'inconformidad_id' => $this->inconformidad->id,
        ];
    }
}
