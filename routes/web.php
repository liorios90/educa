<?php

use App\Http\Controllers\AsistenciaDiariaController;
use App\Http\Controllers\CalificarCierresController;
use App\Http\Controllers\CalificarInsumosController;
use App\Http\Controllers\ComportamientoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DestrezasController;
use App\Http\Controllers\DiagnosticoEstudianteController;
use App\Http\Controllers\EnrollmentSubmissionController;
use App\Http\Controllers\HorarioDocenteController;
use App\Http\Controllers\JuntaCursoController;
use App\Http\Controllers\LibretaFamiliarController;
use App\Http\Controllers\MejoraCalificacionController;
use App\Http\Controllers\NavigationHubController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportRunController;
use App\Http\Controllers\SecretariaController;
use App\Http\Controllers\TareaAlumnoController;
use App\Http\Controllers\TareaDocenteController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::view('/privacidad', 'privacy')->name('privacy');
Route::view('/terminos', 'terms')->name('terms');
Route::view('/cookies', 'cookies')->name('cookies');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/notificaciones', [NotificacionController::class, 'index'])->name('notificaciones.index');
    Route::get('/notificaciones/crear', [NotificacionController::class, 'create'])->name('notificaciones.create');
    Route::post('/notificaciones', [NotificacionController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('notificaciones.store');
    Route::get('/notificaciones/{notificacion}', [NotificacionController::class, 'show'])->name('notificaciones.show');
    Route::get('/notificaciones/{notificacion}/archivos/{archivo}', [NotificacionController::class, 'archivo'])
        ->scopeBindings()
        ->name('notificaciones.archivos.show');
    Route::post('/notificaciones/{notificacion}/responder', [NotificacionController::class, 'responder'])
        ->middleware('throttle:20,1')
        ->name('notificaciones.responder');

    Route::middleware('role:Docente')
        ->prefix('docente')
        ->name('Docente.')
        ->group(function () {
            Route::get('/horarios', HorarioDocenteController::class)->name('horarios');
            Route::get('/calificar', [CalificarInsumosController::class, 'index'])->name('calificar.index');
            Route::post('/calificar', [CalificarInsumosController::class, 'store'])->name('calificar.store');
            Route::get('/calificar/editar', [CalificarInsumosController::class, 'editar'])->name('calificar.editar');
            Route::get('/mejoras-calificaciones', [MejoraCalificacionController::class, 'index'])->name('mejora-calificaciones.index');
            Route::post('/mejoras-calificaciones', [MejoraCalificacionController::class, 'store'])->name('mejora-calificaciones.store');
            Route::get('/asistencia', [AsistenciaDiariaController::class, 'index'])->name('asistencia.index');
            Route::post('/asistencia', [AsistenciaDiariaController::class, 'store'])->name('asistencia.store');
            Route::post('/asistencia/registro', [AsistenciaDiariaController::class, 'registrar'])->name('asistencia.registrar');
            Route::get('/asistencia/{asistencia}/documento', [AsistenciaDiariaController::class, 'documento'])->name('asistencia.documento');
            Route::delete('/asistencia/{asistencia}/documento', [AsistenciaDiariaController::class, 'eliminarDocumento'])->name('asistencia.documento.destroy');
            Route::get('/destrezas', [DestrezasController::class, 'index'])->name('destrezas.index');
            Route::post('/destrezas', [DestrezasController::class, 'store'])->name('destrezas.store');
            Route::post('/destrezas/registro', [DestrezasController::class, 'registrar'])->name('destrezas.registrar');
            Route::get('/comportamiento', [ComportamientoController::class, 'index'])->name('comportamiento.index');
            Route::post('/comportamiento', [ComportamientoController::class, 'store'])->name('comportamiento.store');
            Route::post('/comportamiento/registro', [ComportamientoController::class, 'registrar'])->name('comportamiento.registrar');
            Route::post('/calificar/actividades', [CalificarInsumosController::class, 'storeActividad'])->name('calificar.actividades.store');
            Route::post('/calificar/destrezas', [CalificarInsumosController::class, 'registrarDestrezas'])->name('calificar.destrezas.store');
            Route::put('/calificar/actividades/{actividad}', [CalificarInsumosController::class, 'updateActividad'])->name('calificar.actividades.update');
            foreach (['examenes', 'proyectos', 'examenes-finales', 'proyectos-finales'] as $tipoCierre) {
                Route::prefix($tipoCierre)
                    ->name($tipoCierre.'.')
                    ->group(function () use ($tipoCierre): void {
                        Route::get('/', [CalificarCierresController::class, 'index'])->defaults('tipo', $tipoCierre)->name('index');
                        Route::post('/', [CalificarCierresController::class, 'store'])->defaults('tipo', $tipoCierre)->name('store');
                        Route::post('/actividades', [CalificarCierresController::class, 'storeActividad'])->defaults('tipo', $tipoCierre)->name('actividades.store');
                    });
            }
            Route::get('/asistente', [SecretariaController::class, 'asistente'])->name('asistente');
            Route::post('/asistente', [SecretariaController::class, 'store'])->name('asistente.store');
            Route::get('/diagnostico', [DiagnosticoEstudianteController::class, 'index'])->name('diagnostico.index');
            Route::post('/diagnostico', [DiagnosticoEstudianteController::class, 'seleccionar'])->name('diagnostico.seleccionar');
            Route::get('/diagnostico/grafico', [DiagnosticoEstudianteController::class, 'grafico'])->name('diagnostico.grafico');
            Route::post('/diagnostico/estudiantes', [DiagnosticoEstudianteController::class, 'store'])->name('diagnostico.store');
            Route::post('/diagnostico/grupo', [DiagnosticoEstudianteController::class, 'grupo'])->name('diagnostico.grupo');
            Route::get('/juntas', [JuntaCursoController::class, 'index'])->name('juntas.index');
            Route::get('/tareas', [TareaDocenteController::class, 'index'])->name('tareas.index');
            Route::post('/tareas/contexto', [TareaDocenteController::class, 'storeContexto'])->name('tareas.contexto');
            Route::get('/tareas/crear', [TareaDocenteController::class, 'create'])->name('tareas.create');
            Route::post('/tareas', [TareaDocenteController::class, 'store'])->name('tareas.store');
            Route::get('/tareas/{tarea}', [TareaDocenteController::class, 'show'])->name('tareas.show');
            Route::get('/tareas/{tarea}/entregas', [TareaDocenteController::class, 'entregas'])->name('tareas.entregas');
            Route::get('/tareas/{tarea}/editar', [TareaDocenteController::class, 'edit'])->name('tareas.edit');
            Route::put('/tareas/{tarea}', [TareaDocenteController::class, 'update'])->name('tareas.update');
            Route::delete('/tareas/{tarea}', [TareaDocenteController::class, 'destroy'])->name('tareas.destroy');
            Route::post('/tareas/{tarea}/calificar', [TareaDocenteController::class, 'calificar'])->name('tareas.calificar');
            Route::get('/tareas/{tarea}/archivo', [TareaDocenteController::class, 'archivo'])->name('tareas.archivo');
            Route::get('/tareas/{tarea}/archivos/{archivo}', [TareaDocenteController::class, 'archivoEntrega'])->name('tareas.archivo-entrega');
        });

    Route::get('/menu/{navigationItem}', [NavigationHubController::class, 'show'])->name('navigation.hub');
    Route::get('/reportes', [ReportRunController::class, 'index'])->name('reports.index');
    Route::get('/reportes/informes/{informeDiseno}', [ReportRunController::class, 'informe'])
        ->whereNumber('informeDiseno')
        ->name('reports.informes.show');
    Route::get('/reportes/{reportDefinition}/pdf', [ReportRunController::class, 'pdf'])
        ->middleware('throttle:20,1')
        ->name('reports.pdf');
    Route::get('/reportes/{reportDefinition}', [ReportRunController::class, 'show'])->name('reports.show');

    Route::middleware('role:Admin')->group(function () {
        // Route::get('/admin/usuarios', [UserController::class, 'index'])->name('admin.users');
        // Route::get('/admin/usuarios/crear', [UserController::class, 'create'])->name('admin.users.create');
        // Route::post('/admin/usuarios', [UserController::class, 'store'])->name('admin.users.store');
        // Route::get('/admin/usuarios/{user}/editar', [UserController::class, 'edit'])->name('admin.users.edit');
        // Route::patch('/admin/usuarios/{user}', [UserController::class, 'update'])->name('admin.users.update');
        // Route::delete('/admin/usuarios/{user}', [UserController::class, 'destroy'])->name('admin.users.destroy');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/apariencia', [ProfileController::class, 'updateApariencia'])->name('profile.apariencia');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', 'verified', 'role:Padre|Alumno'])->group(function () {
    Route::get('/notas', [LibretaFamiliarController::class, 'index'])->name('notas.index');
    Route::get('/notas/comportamiento', [LibretaFamiliarController::class, 'comportamiento'])->name('notas.comportamiento');
    Route::get('/notas/asistencia', [LibretaFamiliarController::class, 'asistencia'])->name('notas.asistencia');
});

Route::middleware(['auth', 'verified', 'role:Padre'])->group(function () {
    Route::get('/notas/tareas/{tarea}', [LibretaFamiliarController::class, 'tarea'])->name('notas.tareas.show');
    Route::get('/notas/tareas/{tarea}/archivo', [LibretaFamiliarController::class, 'archivoTarea'])->name('notas.tareas.archivo');
});

Route::middleware(['auth', 'verified', 'role:Alumno'])
    ->prefix('mis-tareas')
    ->name('alumno.tareas.')
    ->group(function () {
        Route::get('/', [TareaAlumnoController::class, 'index'])->name('index');
        Route::get('/{tarea}', [TareaAlumnoController::class, 'show'])->name('show');
        Route::post('/{tarea}/entregar', [TareaAlumnoController::class, 'entregar'])->name('entregar');
        Route::get('/{tarea}/archivo', [TareaAlumnoController::class, 'archivo'])->name('archivo');
        Route::get('/{tarea}/archivos/{archivo}', [TareaAlumnoController::class, 'archivoEntrega'])->name('archivo-entrega');
    });

Route::middleware(['auth', 'verified', 'role:Padre'])
    ->prefix('matriculas')
    ->name('matriculas.')
    ->group(function () {
        Route::get('/', [EnrollmentSubmissionController::class, 'index'])->name('index');
        Route::get('/crear', [EnrollmentSubmissionController::class, 'create'])->name('create');
        Route::get('/{enrollmentSubmission}/editar', [EnrollmentSubmissionController::class, 'edit'])->name('edit');
        Route::put('/{enrollmentSubmission}', [EnrollmentSubmissionController::class, 'update'])->name('update');
        Route::post('/', [EnrollmentSubmissionController::class, 'store'])->name('store');
    });

require __DIR__.'/admin.php';
require __DIR__.'/secretaria.php';
require __DIR__.'/sistemas.php';
require __DIR__.'/auth.php';
