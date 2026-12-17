<?php

namespace App\Http\Controllers\Secretaria;

use App\Auth\ActiveOferta;
use App\Auth\ActivePeriodo;
use App\Http\Controllers\Controller;
use App\Models\EstablecimientoAula;
use App\Services\InformeAprendizaje;
use App\Services\LibretaAula;
use App\Services\LibretaExcel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CertificadoPromocionController extends Controller
{
    public function __construct(
        private ActiveOferta $activeOferta,
        private ActivePeriodo $activePeriodo,
        private LibretaAula $libreta,
        private InformeAprendizaje $informe,
        private LibretaExcel $excel,
    ) {}

    public function index(Request $request): View|RedirectResponse|BinaryFileResponse
    {
        $user = $request->user();

        if ($user !== null && $this->activeOferta->needsSelection($user)) {
            return redirect()->guest(route('oferta.select'));
        }

        $periodo = $this->activePeriodo->get($user);
        $aulas = $periodo === null ? collect() : $this->libreta->aulasDelPeriodo($periodo);
        $aula = null;
        $informe = null;

        if ($request->filled('establecimiento_aula_id')) {
            $aula = $aulas->first(
                fn (EstablecimientoAula $disponible): bool => (int) $disponible->id === $request->integer('establecimiento_aula_id'),
            );
            abort_if(! $aula instanceof EstablecimientoAula, 404);
            $informe = $this->informe->generarCertificado($aula);
        }

        if ($aula instanceof EstablecimientoAula && $request->string('formato')->toString() === 'excel' && is_array($informe)) {
            return $this->excel->descargar($informe);
        }

        return view('secretaria.certificado-promocion', [
            'periodo' => $periodo,
            'aulas' => $aulas,
            'aula' => $aula,
            'informe' => $informe,
        ]);
    }
}
