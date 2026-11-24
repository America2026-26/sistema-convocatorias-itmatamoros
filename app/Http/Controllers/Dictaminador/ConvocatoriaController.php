<?php

namespace App\Http\Controllers\Dictaminador;

use App\Http\Controllers\Controller;
use App\Models\Convocatoria;
use Illuminate\View\View;

class ConvocatoriaController extends Controller
{
    public function index(): View
    {
        return view('dictaminador.convocatorias.index', [
            'convocatorias' => Convocatoria::query()
                ->visibleToReviewer()
                ->withCount([
                    'postulaciones',
                    'postulaciones as pendientes_count' => fn ($query) => $query
                        ->where('estatus', 'pendiente'),
                ])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(15),
        ]);
    }
    /**
     * @return array<string, mixed>
     */
}
