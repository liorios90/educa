<?php

namespace App\Reports;

use App\Auth\ActivePeriodo;
use App\Enums\BaseInforme;
use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoPeriodoCiclo;
use App\Models\InformeDiseno;
use App\Services\InformeAprendizaje;
use App\Services\LibretaAula;
use Illuminate\Http\Request;

class ConsultaInforme
{
    public function __construct(
        private ActivePeriodo $periodoActivo,
        private LibretaAula $libreta,
        private InformeAprendizaje $aprendizaje,
        private CatalogoInforme $catalogo,
        private HojaInforme $hoja,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $request, InformeDiseno $diseno): array
    {
        $periodo = $this->periodoActivo->get($request->user());
        $periodo?->loadMissing('ciclos');
        $aulas = $periodo === null ? collect() : $this->libreta->aulasDelPeriodo($periodo);
        $ciclos = $periodo?->ciclos ?? collect();
        $aula = null;
        $ciclo = null;
        $parcialNumero = $request->filled('parcial_numero') ? $request->integer('parcial_numero') : null;

        if ($request->filled('establecimiento_aula_id')) {
            $aula = $aulas->first(
                fn (EstablecimientoAula $disponible): bool => (int) $disponible->id === $request->integer('establecimiento_aula_id'),
            );
            abort_if(! $aula instanceof EstablecimientoAula, 404);
        }

        if ($this->pideCiclo($diseno->base) && $request->filled('establecimiento_periodo_ciclo_id')) {
            $ciclo = $ciclos->first(
                fn (EstablecimientoPeriodoCiclo $disponible): bool => (int) $disponible->id === $request->integer('establecimiento_periodo_ciclo_id'),
            );
            abort_if(! $ciclo instanceof EstablecimientoPeriodoCiclo, 404);
        }

        if ($diseno->base === BaseInforme::LibretaParcial && $parcialNumero !== null) {
            abort_if(
                $parcialNumero < 1 || $parcialNumero > (int) ($periodo?->numero_parciales ?? 0),
                404,
            );
        }

        $informe = null;

        if ($aula instanceof EstablecimientoAula && $this->listo($diseno->base, $ciclo, $parcialNumero)) {
            $informe = match ($diseno->base) {
                BaseInforme::LibretaParcial => $this->aprendizaje->generar($aula, $ciclo, $parcialNumero),
                BaseInforme::LibretaQuimestral => $this->aprendizaje->generar($aula, $ciclo, null),
                BaseInforme::CertificadoPromocion => $this->aprendizaje->generarCertificado($aula),
                BaseInforme::LibretaFinal => $this->aprendizaje->generarFinal($aula),
            };
        }

        $bloques = $this->catalogo->presentar($diseno->base, $diseno->bloques);
        $hojas = [];

        foreach ($informe['estudiantes'] ?? [] as $estudiante) {
            $hojas[] = $this->hoja->bloques($bloques, $informe, $estudiante);
        }

        $numeroParciales = (int) ($periodo?->numero_parciales ?? 0);

        return [
            'diseno' => $diseno,
            'periodo' => $periodo,
            'aulas' => $aulas,
            'ciclos' => $ciclos,
            'aula' => $aula,
            'ciclo' => $ciclo,
            'parcialNumero' => $parcialNumero,
            'parciales' => $numeroParciales < 1 ? [] : range(1, $numeroParciales),
            'etiquetaCiclo' => $periodo?->esquema_ciclo?->nombrePorDefecto() ?: 'Ciclo',
            'pideCiclo' => $this->pideCiclo($diseno->base),
            'pideParcial' => $diseno->base === BaseInforme::LibretaParcial,
            'generado' => is_array($informe),
            'sinEstudiantes' => is_array($informe) && ($informe['estudiantes'] ?? []) === [],
            'hojas' => $hojas,
        ];
    }

    private function pideCiclo(BaseInforme $base): bool
    {
        return in_array($base, [BaseInforme::LibretaParcial, BaseInforme::LibretaQuimestral], true);
    }

    private function listo(BaseInforme $base, mixed $ciclo, ?int $parcialNumero): bool
    {
        return match ($base) {
            BaseInforme::LibretaParcial => $ciclo instanceof EstablecimientoPeriodoCiclo && $parcialNumero !== null,
            BaseInforme::LibretaQuimestral => $ciclo instanceof EstablecimientoPeriodoCiclo,
            BaseInforme::CertificadoPromocion, BaseInforme::LibretaFinal => true,
        };
    }
}
