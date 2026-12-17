<?php

namespace App\Http\Controllers;

use App\Auth\ActiveDestrezaContexto;
use App\Auth\ClaseDelHorario;
use App\Http\Requests\StoreDestrezaCalificacionRequest;
use App\Http\Requests\StoreDestrezaContextoRequest;
use App\Models\User;
use App\Services\AsignacionesDocente;
use App\Services\RegistroDestrezas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DestrezasController extends Controller
{
    public function __construct(
        private AsignacionesDocente $asignaciones,
        private ActiveDestrezaContexto $destreza,
        private RegistroDestrezas $registro,
        private ClaseDelHorario $claseHorario,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $actual = $this->claseHorario->aplicarDestreza($user);
        $alumnos = $actual === null
            ? collect()
            : $this->asignaciones->alumnosDe($actual->aula, $actual->asignatura);
        $seleccion = $this->claseHorario->seleccion(
            $user,
            $actual?->aula->id,
            $actual?->asignatura->id,
            $actual?->ciclo->id,
            null,
        );

        return view('docente.destrezas', [
            'aulas' => $this->asignaciones->aulasSelector($user),
            'contexto' => $actual,
            'registro' => $actual === null ? null : $this->registro->presentar($actual, $alumnos),
            'seleccion' => [
                'aula' => old('establecimiento_aula_id', $seleccion['aula']),
                'asignatura' => old('establecimiento_asignatura_id', $seleccion['asignatura']),
                'ciclo' => old('establecimiento_periodo_ciclo_id', $seleccion['ciclo']),
                'parcial' => old('parcial_numero', $seleccion['parcial']),
            ],
        ]);
    }

    public function store(StoreDestrezaContextoRequest $request): RedirectResponse
    {
        $contexto = $request->contexto();
        $this->destreza->set($contexto);
        $this->claseHorario->guardar(
            $request->user(),
            $contexto->aula->id,
            $contexto->asignatura->id,
            $contexto->ciclo->id,
            null,
        );

        return redirect()->route('Docente.destrezas.index');
    }

    public function registrar(StoreDestrezaCalificacionRequest $request): RedirectResponse
    {
        $contexto = $request->contexto();
        $this->destreza->set($contexto);
        $this->registro->guardar($contexto, $request->filas());

        return redirect()
            ->route('Docente.destrezas.index')
            ->with('status', 'destrezas-registradas');
    }
}
