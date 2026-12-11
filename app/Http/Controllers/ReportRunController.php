<?php

namespace App\Http\Controllers;

use App\Auth\ActiveOferta;
use App\Auth\ActiveRole;
use App\Enums\Role;
use App\Models\InformeDiseno;
use App\Models\ReportDefinition;
use App\Models\User;
use App\Reports\ConsultaInforme;
use App\Reports\ReportRunner;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ReportRunController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $activeRole = $user !== null ? app(ActiveRole::class)->get($user) : null;

        $reports = ReportDefinition::query()
            ->with('roles')
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(fn (ReportDefinition $report): bool => $user !== null && $report->isVisibleTo($user, $activeRole))
            ->values();

        return view('reports.index', [
            'reports' => $reports,
            'informes' => $this->informesDeSecretaria($user, $activeRole),
        ]);
    }

    public function informe(Request $request, InformeDiseno $informeDiseno, ConsultaInforme $consulta, ActiveOferta $oferta): View|RedirectResponse
    {
        $this->authorizeInforme($request, $informeDiseno);

        $user = $request->user();

        if ($user !== null && $oferta->needsSelection($user)) {
            return redirect()->guest(route('oferta.select'));
        }

        return view('reports.informe', $consulta->datos($request, $informeDiseno));
    }

    public function show(Request $request, ReportDefinition $reportDefinition, ReportRunner $runner): View
    {
        $this->authorizeRun($request, $reportDefinition);

        $reportDefinition->load('fields');

        return view('reports.show', [
            'report' => $reportDefinition,
            'rows' => $runner->paginate($reportDefinition),
        ]);
    }

    public function pdf(Request $request, ReportDefinition $reportDefinition, ReportRunner $runner): Response
    {
        $this->authorizeRun($request, $reportDefinition);

        $reportDefinition->load('fields');

        $filename = Str::slug($reportDefinition->name);
        $filename = ($filename !== '' ? $filename : 'reporte').'.pdf';

        return Pdf::loadView('reports.pdf', [
            'report' => $reportDefinition,
            'rows' => $runner->rows($reportDefinition),
        ])->download($filename);
    }

    /**
     * @return Collection<int, InformeDiseno>
     */
    private function informesDeSecretaria(?User $user, ?Role $activeRole): Collection
    {
        if ($user === null || $activeRole !== Role::Secretaria || $user->establecimiento_id === null) {
            return collect();
        }

        return InformeDiseno::query()
            ->where('establecimiento_id', $user->establecimiento_id)
            ->where('activo', true)
            ->orderBy('nombre')
            ->get();
    }

    private function authorizeInforme(Request $request, InformeDiseno $informe): void
    {
        $user = $request->user();
        $activeRole = app(ActiveRole::class)->get($user);

        abort_unless(
            $user !== null
            && $informe->activo
            && $activeRole === Role::Secretaria
            && (int) $user->establecimiento_id === (int) $informe->establecimiento_id,
            404,
        );
    }

    /**
     * A report designer previews any report, including one that is hidden or
     * published to other roles.
     */
    private function authorizeRun(Request $request, ReportDefinition $reportDefinition): void
    {
        $user = $request->user();

        $activeRole = app(ActiveRole::class)->get($user);

        abort_unless(
            $user !== null && ($reportDefinition->isVisibleTo($user, $activeRole) || $activeRole === Role::Sistemas),
            404,
        );
    }
}
