<?php

namespace App\Http\Controllers;

use App\Http\Requests\GenerarActaJuntaRequest;
use App\Models\NavigationItem;
use App\Models\User;
use App\Services\ActaJuntaCurso;
use App\Services\AsignacionesDocente;
use App\Services\LibretaExcel;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class JuntaCursoController extends Controller
{
    public function __construct(
        private AsignacionesDocente $asignaciones,
        private ActaJuntaCurso $acta,
        private LibretaExcel $excel,
    ) {}

    public function index(GenerarActaJuntaRequest $request): View|BinaryFileResponse
    {
        $user = $request->user();
        $acta = null;

        if (! $user instanceof User) {
            abort(403);
        }

        if ($request->quiereGenerar()) {
            $acta = $this->acta->generar(
                $request->aula(),
                $request->ciclo(),
                $request->fecha(),
                $request->acuerdos(),
                $user,
            );

            if ($request->string('formato')->toString() === 'excel') {
                return $this->excel->descargarHojas('acta-junta-de-curso', $this->acta->hojas($acta));
            }
        }

        return view('docente.juntas.index', [
            'aulas' => $this->asignaciones->aulasSelector($user),
            'acta' => $acta,
            'seleccion' => [
                'aula' => $request->input('establecimiento_aula_id'),
                'ciclo' => $request->input('establecimiento_periodo_ciclo_id'),
                'fecha' => $request->input('fecha', now()->toDateString()),
                'acuerdos' => $request->input('acuerdos', ''),
            ],
            'backUrl' => NavigationItem::hubBackUrlForRoute('Docente.juntas.index'),
        ]);
    }
}
