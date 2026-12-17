<?php

namespace App\Http\Controllers;

use App\Auth\ActiveComportamientoContexto;
use App\Auth\ClaseDelHorario;
use App\Http\Requests\StoreComportamientoContextoRequest;
use App\Http\Requests\StoreComportamientoRequest;
use App\Models\User;
use App\Services\AsignacionesDocente;
use App\Services\RegistroComportamiento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ComportamientoController extends Controller
{
    public function __construct(
        private AsignacionesDocente $asignaciones,
        private ActiveComportamientoContexto $comportamiento,
        private RegistroComportamiento $registro,
        private ClaseDelHorario $claseHorario,
    ) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $actual = $this->claseHorario->aplicarComportamiento($user);
        $alumnos = $actual === null ? collect() : $this->asignaciones->alumnosDelAula($actual->aula);
        $seleccion = $this->claseHorario->seleccion(
            $user,
            $actual?->aula->id,
            $actual?->asignatura->id,
            $actual?->ciclo->id,
            null,
        );

        return view('docente.comportamiento', [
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

    public function store(StoreComportamientoContextoRequest $request): RedirectResponse
    {
        $contexto = $request->contexto();
        $this->comportamiento->set($contexto);
        $this->claseHorario->guardar(
            $request->user(),
            $contexto->aula->id,
            $contexto->asignatura->id,
            $contexto->ciclo->id,
            null,
        );

        return redirect()->route('Docente.comportamiento.index');
    }

    public function registrar(StoreComportamientoRequest $request): RedirectResponse
    {
        $contexto = $request->contexto();
        $this->comportamiento->set($contexto);
        $this->registro->guardar($contexto, $request->filas());

        return redirect()
            ->route('Docente.comportamiento.index')
            ->with('status', 'comportamiento-registrado');
    }
}
