<?php

namespace App\Http\Controllers;

use App\Enums\EstadoAsistencia;
use App\Enums\Role;
use App\Models\Alumno;
use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoMatricula;
use App\Models\EstablecimientoPeriodo;
use App\Models\User;
use App\Services\LibretaAula;
use App\Services\LibretaFamiliar;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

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
