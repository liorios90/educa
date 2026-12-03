<?php

namespace App\Http\Controllers;

use App\Enums\EstadoAsistencia;
use App\Enums\Role;
use App\Models\Alumno;
use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoMatricula;
use App\Models\EstablecimientoPeriodo;
use App\Models\EstablecimientoTarea;
use App\Models\User;
use App\Services\LibretaAula;
use App\Services\LibretaFamiliar;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LibretaFamiliarController extends Controller
{
    public function __construct(
        private LibretaFamiliar $familiar,
        private LibretaAula $libreta,
    ) {}

    public function index(Request $request): View
    {
        $contexto = $this->contexto($request);
        $aula = $contexto['aula'];
        $alumno = $contexto['alumno'];

        return view('notas.index', [
            ...$this->datosComunes($contexto),
            'libreta' => ($aula !== null && $alumno !== null)
                ? $this->libreta->paraAlumno($aula, (int) $alumno->id)
                : null,
        ]);
    }

    public function comportamiento(Request $request): View
    {
        $contexto = $this->contexto($request);

        return view('notas.comportamiento', [
            ...$this->datosComunes($contexto),
            'registros' => $contexto['aula'] !== null && $contexto['alumno'] !== null
                ? $this->familiar->comportamientoDe($contexto['alumno'], $contexto['aula'])
                : collect(),
        ]);
    }

    public function asistencia(Request $request): View
    {
        $contexto = $this->contexto($request);
        $filtro = $this->filtroAsistencia($request);
        $asistencia = $contexto['aula'] !== null && $contexto['alumno'] !== null
            ? $this->familiar->asistenciaDe($contexto['alumno'], $contexto['aula'])
            : ['resumen' => ['presentes' => 0, 'faltas' => 0, 'justificadas' => 0, 'atrasos' => 0], 'filas' => []];

        if ($filtro !== null) {
            $asistencia['filas'] = array_values(array_filter(
                $asistencia['filas'],
                fn (array $fila): bool => $fila['clave'] === $filtro->value,
            ));
        }

        return view('notas.asistencia', [
            ...$this->datosComunes($contexto),
            'asistencia' => $asistencia,
            'filtro' => $filtro?->value,
        ]);
    }

    public function tarea(Request $request, EstablecimientoTarea $tarea): View
    {
        $contexto = $this->tareaVisible($request, $tarea);
        $tarea->load(['asignatura.asignatura', 'asignatura.asignaturaPropia', 'ciclo']);

        return view('notas.tarea', [
            ...$this->datosComunes($contexto),
            'tarea' => $tarea,
        ]);
    }

    public function archivoTarea(Request $request, EstablecimientoTarea $tarea): StreamedResponse
    {
        $this->tareaVisible($request, $tarea);
        abort_if($tarea->contenido_path === null || ! Storage::disk('local')->exists($tarea->contenido_path), 404);

        return Storage::disk('local')->download(
            $tarea->contenido_path,
            $tarea->contenido_nombre ?: 'contenido',
        );
    }

    /**
     * @return array{
     *     user: User,
     *     alumnos: Collection<int, Alumno>,
     *     alumno: ?Alumno,
     *     aula: ?EstablecimientoAula,
     *     periodo: ?EstablecimientoPeriodo,
     *     matricula: ?EstablecimientoMatricula
     * }
     */
    private function contexto(Request $request): array
    {
        $user = $request->user();

        abort_if($user === null, 403);

        $alumnos = $this->familiar->alumnosDe($user);
        $alumno = $this->familiar->seleccionar($request, $alumnos);
        $matricula = $alumno === null ? null : $this->familiar->matriculaActiva($alumno, $user);

        return [
            'user' => $user,
            'alumnos' => $alumnos,
            'alumno' => $alumno,
            'aula' => $matricula?->aula,
            'periodo' => $matricula?->periodo ?? $matricula?->aula?->periodo,
            'matricula' => $matricula,
        ];
    }

    /**
     * @return array{
     *     user: User,
     *     alumnos: Collection<int, Alumno>,
     *     alumno: ?Alumno,
     *     aula: ?EstablecimientoAula,
     *     periodo: ?EstablecimientoPeriodo,
     *     matricula: ?EstablecimientoMatricula
     * }
     */
    private function tareaVisible(Request $request, EstablecimientoTarea $tarea): array
    {
        $contexto = $this->contexto($request);
        $alumno = $contexto['alumno'];

        abort_if($alumno === null, 404);
        abort_unless((int) $tarea->establecimiento_id === (int) $contexto['user']->establecimiento_id, 404);
        abort_unless($this->familiar->venceEstaSemana($tarea), 404);
        abort_unless($tarea->destinatarios()->where('alumno_id', $alumno->id)->exists(), 404);

        return $contexto;
    }

    private function filtroAsistencia(Request $request): ?EstadoAsistencia
    {
        $valor = $request->query('estado');
        $filtro = is_string($valor) ? EstadoAsistencia::tryFrom($valor) : null;

        if (! in_array($filtro, [EstadoAsistencia::Falta, EstadoAsistencia::Justificada, EstadoAsistencia::Atraso], true)) {
            return null;
        }

        return $filtro;
    }

    /**
     * @param  array{
     *     user: User,
     *     alumnos: Collection<int, Alumno>,
     *     alumno: ?Alumno,
     *     aula: ?EstablecimientoAula,
     *     periodo: ?EstablecimientoPeriodo,
     *     matricula: ?EstablecimientoMatricula
     * }  $contexto
     * @return array{
     *     alumnos: Collection<int, Alumno>,
     *     alumno: ?Alumno,
     *     aula: ?EstablecimientoAula,
     *     periodo: ?EstablecimientoPeriodo,
     *     puedeElegirAlumno: bool
     * }
     */
    private function datosComunes(array $contexto): array
    {
        return [
            'alumnos' => $contexto['alumnos'],
            'alumno' => $contexto['alumno'],
            'aula' => $contexto['aula'],
            'periodo' => $contexto['periodo'],
            'puedeElegirAlumno' => $contexto['user']->hasRole(Role::Padre) && $contexto['alumnos']->count() > 1,
        ];
    }
}
