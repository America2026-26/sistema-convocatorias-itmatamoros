<?php

use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\CatalogoExcelController;
use App\Http\Controllers\Admin\ConvocatoriaController as AdminConvocatoriaController;
use App\Http\Controllers\Admin\ConvocatoriaPlantillaController;
use App\Http\Controllers\Admin\InconformidadController as AdminInconformidadController;
use App\Http\Controllers\Admin\PostulacionController as AdminPostulacionController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\UserReviewController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CalendarioController;
use App\Http\Controllers\CalendarioEventoController;
use App\Http\Controllers\ConvocatoriaPublicController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Dictaminador\ConvocatoriaController as DictaminadorConvocatoriaController;
use App\Http\Controllers\Dictaminador\InconformidadController as DictaminadorInconformidadController;
use App\Http\Controllers\Dictaminador\PostulanteController;
use App\Http\Controllers\Dictaminador\SegundoFiltroController;
use App\Http\Controllers\ExpedienteController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PostulacionController;
use App\Http\Controllers\PostulacionDocumentoController;
use App\Http\Controllers\PostulacionInconformidadController;
use App\Http\Controllers\PostulacionInconformidadDocumentoController;
use App\Http\Controllers\ProfileController;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

Route::redirect('/', '/login')->middleware('guest')->name('root');

Route::get('/convocatorias', function (Request $request) {
    $applicantId = $request->user()?->role === User::ROLE_USER
        ? $request->user()->id
        : null;

    $filters = $request->validate([
        'tipo_concurso' => ['nullable', Rule::in(['Abierta', 'Cerrada'])],
        'tipo_personal' => ['nullable', Rule::in(['Docente', 'No docente'])],
        'plaza' => ['nullable', 'string', Rule::in(array_keys(Convocatoria::TEACHING_POSITIONS))],
    ]);

    $highlightedPlaza = $filters['plaza'] ?? null;
    $relatedConvocatoriaIds = $highlightedPlaza === null
        ? null
        : Postulacion::query()
            ->whereIn('estatus', [
                Postulacion::STATUS_PENDING,
                Postulacion::STATUS_APPROVED,
            ])
            ->whereHas('user', fn ($query) => $query
                ->where('role', User::ROLE_USER)
                ->where('tipo_usuario', 'aspirante_docente')
                ->where('plaza_jornada', $highlightedPlaza)
                ->whereNull('users.deleted_at'))
            ->whereHas('convocatoria', fn ($query) => $query->where('tipo_personal', 'Docente'))
            ->pluck('convocatoria_id')
            ->unique()
            ->values();

    $preferredPersonnelType = $filters['tipo_personal']
        ?? match ($request->user()?->tipo_usuario) {
            'aspirante_docente' => 'Docente',
            'aspirante_no_docente' => 'No docente',
            default => null,
        };

    $convocatorias = Convocatoria::query()
        ->with(['postulaciones' => fn ($query) => $query
            ->where('user_id', $applicantId)
            ->select('id', 'convocatoria_id', 'estatus')])
        ->where('estatus', 'Activa')
        ->whereDate('fecha_inicio', '<=', today())
        ->whereDate('fecha_fin', '>=', today())
        ->when(
            $highlightedPlaza !== null,
            fn ($query) => $query->where(function ($query) use ($highlightedPlaza, $relatedConvocatoriaIds): void {
                $query->whereJsonContains('detalles_especificos->plazas_seleccionadas', $highlightedPlaza)
                    ->orWhereIn('id', $relatedConvocatoriaIds);
            }),
        )
        ->when(
            isset($filters['tipo_concurso']),
            fn ($query) => $query->where('tipo_concurso', $filters['tipo_concurso']),
        )
        ->when(
            isset($filters['tipo_personal']),
            fn ($query) => $query->where('tipo_personal', $filters['tipo_personal']),
        )
        ->when(
            $preferredPersonnelType !== null,
            fn ($query) => $query->orderByRaw(
                'CASE WHEN tipo_personal = ? THEN 0 ELSE 1 END',
                [$preferredPersonnelType],
            ),
        )
        ->orderBy('fecha_fin')
        ->orderByDesc('id')
        ->paginate(10)
        ->withQueryString();

    return view('welcome', [
        'convocatorias' => $convocatorias,
        'filters' => [
            'tipo_concurso' => $filters['tipo_concurso'] ?? '',
            'tipo_personal' => $filters['tipo_personal'] ?? '',
        ],
        'highlightedPlaza' => $highlightedPlaza,
    ]);
})->name('home');
Route::get('/convocatorias/{convocatoria}', [ConvocatoriaPublicController::class, 'show'])
    ->name('convocatorias.show');
Route::get('/convocatorias/{convocatoria}/pdf/vista-previa', [ConvocatoriaPublicController::class, 'previewPdf'])
    ->name('convocatorias.pdf.preview');
Route::get('/convocatorias/{convocatoria}/pdf', [ConvocatoriaPublicController::class, 'downloadPdf'])
    ->name('convocatorias.pdf');

Route::get('/login', [AuthenticatedSessionController::class, 'create'])
    ->middleware('guest')
    ->name('login');

Route::get('/registro', [RegisteredUserController::class, 'create'])
    ->middleware('guest')
    ->name('register');

Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware(['guest', 'throttle:5,1'])
    ->name('login.store');

Route::post('/registro', [RegisteredUserController::class, 'store'])
    ->middleware('guest')
    ->name('register.store');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'show'])->name('dashboard');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/notificaciones', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notificaciones/{notificationId}', [NotificationController::class, 'show'])
        ->name('notifications.show');
    Route::post('/notificaciones/leer-todas', [NotificationController::class, 'markAllRead'])
        ->name('notifications.read-all');
    Route::get('/mi-perfil', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('/mi-perfil/foto', [ProfileController::class, 'photo'])->name('profile.photo');
    Route::post('/mi-perfil/foto', [ProfileController::class, 'updatePhoto'])->name('profile.photo.update');
    Route::delete('/mi-perfil/foto', [ProfileController::class, 'destroyPhoto'])->name('profile.photo.destroy');
    Route::get('/configuracion', [ProfileController::class, 'settings'])->name('profile.settings');

    Route::middleware('role:'.User::ROLE_USER)->group(function () {
        Route::get('/mis-postulaciones', [PostulacionController::class, 'index'])
            ->name('postulaciones.index');
        Route::get('/mis-postulaciones/{postulacion}', [PostulacionController::class, 'show'])
            ->name('postulaciones.show');
        Route::post('/mis-postulaciones/{postulacion}/solicitar-devolucion', [PostulacionController::class, 'requestEditing'])
            ->name('postulaciones.request-editing');
        Route::get('/mis-postulaciones/{postulacion}/editar', [PostulacionController::class, 'edit'])
            ->name('postulaciones.edit');
        Route::patch('/mis-postulaciones/{postulacion}', [PostulacionController::class, 'update'])
            ->name('postulaciones.update');
        Route::get('/mis-postulaciones/{postulacion}/documento', [PostulacionController::class, 'document'])
            ->name('postulaciones.documento');
        Route::get('/mis-postulaciones/{postulacion}/resultado', [PostulacionController::class, 'resultDocument'])
            ->name('postulaciones.resultado');
        Route::get('/mis-postulaciones/{postulacion}/resultado-definitivo', [PostulacionController::class, 'definitiveResultDocument'])
            ->name('postulaciones.resultado-definitivo');
        Route::post('/mis-postulaciones/{postulacion}/inconformidad', [PostulacionInconformidadController::class, 'store'])
            ->name('postulaciones.inconformidades.store');
        Route::get('/mis-postulaciones/{postulacion}/inconformidad/documento', [PostulacionInconformidadDocumentoController::class, 'show'])
            ->name('postulaciones.inconformidades.documento');
        Route::get('/mis-inconformidades/{inconformidad}/dictamen-preliminar', [PostulacionInconformidadDocumentoController::class, 'preliminaryResult'])
            ->name('postulaciones.inconformidades.preliminary-result');
        Route::get('/mis-inconformidades/{inconformidad}/resolucion', [PostulacionInconformidadDocumentoController::class, 'resolution'])
            ->name('postulaciones.inconformidades.resolution');
        Route::get('/mis-postulaciones/{postulacion}/documentos/{documento}', [PostulacionDocumentoController::class, 'show'])
            ->name('postulaciones.documento-requerido');
        Route::get('/convocatorias/{convocatoria}/postular', [PostulacionController::class, 'create'])
            ->name('postulaciones.create');
        Route::post('/convocatorias/{convocatoria}/postular', [PostulacionController::class, 'store'])
            ->name('postulaciones.store');
    });

    Route::prefix('admin')->name('admin.')->middleware('role:'.implode(',', User::ADMINISTRATIVE_ROLES))->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'show'])->name('dashboard');
        Route::get('/plantillas-convocatoria', [ConvocatoriaPlantillaController::class, 'index'])
            ->name('convocatoria-plantillas.index');
        Route::post('/plantillas-convocatoria', [ConvocatoriaPlantillaController::class, 'store'])
            ->name('convocatoria-plantillas.store');
        Route::delete('/plantillas-convocatoria/{plantilla}', [ConvocatoriaPlantillaController::class, 'destroy'])
            ->name('convocatoria-plantillas.destroy');
        Route::get('/plantillas-convocatoria/guia.pdf', [ConvocatoriaPlantillaController::class, 'downloadGuide'])
            ->name('convocatoria-plantillas.guide');
        Route::get('/plantillas-convocatoria/{plantilla}/docx', [ConvocatoriaPlantillaController::class, 'downloadDocx'])
            ->name('convocatoria-plantillas.docx');
        Route::get('/plantillas-convocatoria/{plantilla}/abrir', [ConvocatoriaPlantillaController::class, 'openInWord'])
            ->name('convocatoria-plantillas.open-word');
        Route::get('/plantillas-convocatoria/{plantilla}/pdf', [ConvocatoriaPlantillaController::class, 'downloadPdf'])
            ->name('convocatoria-plantillas.pdf');
        Route::get('/informacion-complementaria', [CatalogoExcelController::class, 'index'])
            ->name('catalogos-excel.index');
        Route::post('/informacion-complementaria', [CatalogoExcelController::class, 'store'])
            ->name('catalogos-excel.store');
        Route::delete('/informacion-complementaria/{archivo}', [CatalogoExcelController::class, 'destroy'])
            ->name('catalogos-excel.destroy');
        Route::get('/informacion-complementaria/guia.pdf', [CatalogoExcelController::class, 'downloadGuide'])
            ->name('catalogos-excel.guide');
        Route::get('/informacion-complementaria/plazas/sugerencias', [CatalogoExcelController::class, 'suggestions'])
            ->name('catalogos-excel.plazas.suggestions');
        Route::get('/informacion-complementaria/plazas/diagonales/sugerencias', [CatalogoExcelController::class, 'diagonalSuggestions'])
            ->name('catalogos-excel.plazas.diagonal.suggestions');
        Route::get('/informacion-complementaria/plazas/diagonal/{diagonal}', [CatalogoExcelController::class, 'lookupByDiagonal'])
            ->name('catalogos-excel.plazas.diagonal.lookup');
        Route::get('/informacion-complementaria/plazas/{clave}', [CatalogoExcelController::class, 'lookup'])
            ->name('catalogos-excel.plazas.lookup');
        Route::get('/informacion-complementaria/{archivo}/xlsx', [CatalogoExcelController::class, 'downloadXlsx'])
            ->name('catalogos-excel.xlsx');
        Route::get('/informacion-complementaria/{archivo}/abrir', [CatalogoExcelController::class, 'openInExcel'])
            ->name('catalogos-excel.open-excel');
        Route::get('/informacion-complementaria/{archivo}/vista', [CatalogoExcelController::class, 'preview'])
            ->name('catalogos-excel.preview');
        Route::post('/informacion-complementaria/{archivo}/editar', [CatalogoExcelController::class, 'updateSpreadsheet'])
            ->name('catalogos-excel.update');
        Route::get('/informacion-complementaria/{archivo}/pdf', [CatalogoExcelController::class, 'downloadPdf'])
            ->name('catalogos-excel.pdf');
        Route::get('/informacion-complementaria/{archivo}/descargar', [CatalogoExcelController::class, 'download'])
            ->name('catalogos-excel.download');
        Route::get('/convocatorias/sugerencia-numero', [AdminConvocatoriaController::class, 'numberSuggestion'])
            ->name('convocatorias.number-suggestion');
        Route::get('/convocatorias/{convocatoria}/pdf/vista-previa', [AdminConvocatoriaController::class, 'previewPdf'])
            ->name('convocatorias.preview-pdf');
        Route::resource('convocatorias', AdminConvocatoriaController::class)
            ->except('show');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/revision', [UserReviewController::class, 'index'])
            ->name('users.reviews.index');
        Route::patch('/users/{user}/revision', [UserReviewController::class, 'update'])
            ->name('users.reviews.update');
        Route::resource('users', AdminUserController::class)
            ->except(['index', 'show'])
            ->middleware('role:'.User::ROLE_ADMIN);
        Route::get('/reportes/anual.pdf', [AdminReportController::class, 'annual'])
            ->name('reports.annual');
        Route::get('/reportes/semestral.pdf', [AdminReportController::class, 'semester'])
            ->name('reports.semester');
        Route::get('/expedientes', [AdminPostulacionController::class, 'index'])
            ->name('postulaciones.index');
        Route::get('/inconformidades', [AdminInconformidadController::class, 'index'])
            ->name('inconformidades.index');
        Route::get('/inconformidades/{inconformidad}', [AdminInconformidadController::class, 'show'])
            ->name('inconformidades.show');
        Route::get('/inconformidades/{inconformidad}/dictamen-preliminar', [AdminInconformidadController::class, 'preliminaryResult'])
            ->name('inconformidades.preliminary-result');
        Route::get('/inconformidades/{inconformidad}/resolucion', [AdminInconformidadController::class, 'resolution'])
            ->name('inconformidades.resolution');
        Route::post('/expedientes/{postulacion}/devolver', [AdminPostulacionController::class, 'returnForEditing'])
            ->name('postulaciones.return-for-editing');
        Route::patch('/expedientes/{postulacion}/aprobar-administrativamente', [AdminPostulacionController::class, 'approveForDictaminador'])
            ->name('postulaciones.approve-administratively');
        Route::patch('/expedientes/{postulacion}/rechazar-administrativamente', [AdminPostulacionController::class, 'rejectForDictaminador'])
            ->name('postulaciones.reject-administratively');
        Route::get('/expedientes/{postulacion}/documentos/{documento}', [PostulacionDocumentoController::class, 'showForAdministrativeStaff'])
            ->name('postulaciones.documento-requerido');
        Route::get('/expedientes/{postulacion}/versiones/{version}/documentos/{clave}', [PostulacionDocumentoController::class, 'showVersionForAdministrativeStaff'])
            ->name('postulaciones.version-documento');
        Route::get('/expedientes/{postulacion}/inconformidad-documento', [PostulacionInconformidadDocumentoController::class, 'show'])
            ->name('postulaciones.inconformidades.documento');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });

    Route::prefix('dictaminador')->name('dictaminador.')
        ->middleware('role:'.User::ROLE_REVIEWER)
        ->group(function () {
            Route::get('/dashboard', [DashboardController::class, 'show'])->name('dashboard');
            Route::get('/convocatorias', [DictaminadorConvocatoriaController::class, 'index'])
                ->name('convocatorias.index');
            Route::get('/postulantes', [PostulanteController::class, 'index'])
                ->name('postulantes.index');
            Route::get('/convocatorias/{convocatoria}/primer-filtro', [PostulanteController::class, 'firstFilter'])
                ->name('postulantes.first-filter');
            Route::get('/postulantes/{postulacion}', [PostulanteController::class, 'show'])
                ->name('postulantes.show');
            Route::patch('/postulantes/{postulacion}/dictamen', [PostulanteController::class, 'review'])
                ->name('postulantes.review');
            Route::get('/postulantes/{postulacion}/documento', [PostulanteController::class, 'document'])
                ->name('postulantes.document');
            Route::get('/postulantes/{postulacion}/documentos/{documento}', [PostulacionDocumentoController::class, 'show'])
                ->name('postulantes.required-document');
            Route::get('/segundo-filtro', [SegundoFiltroController::class, 'index'])
                ->name('segundo-filtro.index');
            Route::get('/segundo-filtro/convocatorias/{convocatoria}', [SegundoFiltroController::class, 'show'])
                ->name('segundo-filtro.show');
            Route::get('/segundo-filtro/postulaciones/{postulacion}', [SegundoFiltroController::class, 'showPostulacion'])
                ->name('segundo-filtro.postulacion');
            Route::patch('/segundo-filtro/postulaciones/{postulacion}', [SegundoFiltroController::class, 'storeResult'])
                ->name('segundo-filtro.result');
            Route::patch('/segundo-filtro/postulaciones/{postulacion}/dictamen-definitivo', [SegundoFiltroController::class, 'storeDefinitiveResult'])
                ->name('segundo-filtro.definitive-result');
            Route::get('/segundo-filtro/postulaciones/{postulacion}/dictamen-preliminar', [SegundoFiltroController::class, 'preliminaryResultDocument'])
                ->name('segundo-filtro.preliminary-result');
            Route::get('/inconformidades', [DictaminadorInconformidadController::class, 'index'])
                ->name('inconformidades.index');
            Route::get('/inconformidades/{inconformidad}', [DictaminadorInconformidadController::class, 'show'])
                ->name('inconformidades.show');
            Route::patch('/inconformidades/{inconformidad}', [DictaminadorInconformidadController::class, 'resolve'])
                ->name('inconformidades.resolve');
            Route::get('/inconformidades/postulaciones/{postulacion}/documento', [PostulacionInconformidadDocumentoController::class, 'show'])
                ->name('inconformidades.documento');
            Route::get('/inconformidades/{inconformidad}/dictamen-preliminar', [PostulacionInconformidadDocumentoController::class, 'preliminaryResult'])
                ->name('inconformidades.preliminary-result');
            Route::get('/inconformidades/{inconformidad}/resolucion', [PostulacionInconformidadDocumentoController::class, 'resolution'])
                ->name('inconformidades.resolution');
        });

    Route::middleware(['auth'])->group(function () {
        Route::get('/mi-expediente/estado', [ExpedienteController::class, 'estado'])->name('expediente.estado');
        Route::get('/calendario-institucional', [CalendarioController::class, 'index'])->name('calendario.institucional');

        Route::middleware('role:'.implode(',', User::ADMINISTRATIVE_ROLES))->group(function () {
            Route::post('/calendario-institucional/eventos', [CalendarioEventoController::class, 'store'])
                ->name('calendario.eventos.store');
            Route::patch('/calendario-institucional/eventos/{evento}', [CalendarioEventoController::class, 'update'])
                ->name('calendario.eventos.update');
            Route::delete('/calendario-institucional/eventos/{evento}', [CalendarioEventoController::class, 'destroy'])
                ->name('calendario.eventos.destroy');
        });
    });
});
