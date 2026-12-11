<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BaseInforme;
use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarInformeDisenoRequest;
use App\Models\InformeDiseno;
use App\Reports\CatalogoInforme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InformeDisenoController extends Controller
{
    public function __construct(private CatalogoInforme $catalogo) {}

    public function index(Request $request): View
    {
        $establecimientoId = $this->establecimientoId($request);

        return view('admin.informes.index', [
            'informes' => InformeDiseno::query()
                ->where('establecimiento_id', $establecimientoId)
                ->orderBy('nombre')
                ->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->establecimientoId($request);

        return $this->editor($request, null);
    }

    public function store(GuardarInformeDisenoRequest $request): RedirectResponse
    {
        $base = BaseInforme::from($request->validated('base'));

        InformeDiseno::query()->create([
            'establecimiento_id' => $request->user()->establecimiento_id,
            'user_id' => $request->user()->id,
            'nombre' => $request->validated('nombre'),
            'base' => $base,
            'activo' => $request->validated('activo'),
            'bloques' => $this->catalogo->aplicar($base, $request->validated('bloques')),
        ]);

        return redirect()
            ->route('Admin.informes.index')
            ->with('status', 'informes-created');
    }

    public function edit(Request $request, InformeDiseno $informeDiseno): View
    {
        $this->pertenece($request, $informeDiseno);

        return $this->editor($request, $informeDiseno);
    }

    public function update(GuardarInformeDisenoRequest $request, InformeDiseno $informeDiseno): RedirectResponse
    {
        $this->pertenece($request, $informeDiseno);

        $informeDiseno->update([
            'nombre' => $request->validated('nombre'),
            'activo' => $request->validated('activo'),
            'bloques' => $this->catalogo->aplicar($informeDiseno->base, $request->validated('bloques')),
        ]);

        return redirect()
            ->route('Admin.informes.index')
            ->with('status', 'informes-updated');
    }

    public function destroy(Request $request, InformeDiseno $informeDiseno): RedirectResponse
    {
        $this->pertenece($request, $informeDiseno);
        $informeDiseno->delete();

        return redirect()
            ->route('Admin.informes.index')
            ->with('status', 'informes-deleted');
    }

    private function editor(Request $request, ?InformeDiseno $informe): View
    {
        $guardados = $request->old('bloques', $informe?->bloques);

        if (is_string($guardados)) {
            $decoded = json_decode($guardados, true);
            $guardados = is_array($decoded) ? $decoded : null;
        }

        $base = BaseInforme::tryFrom((string) $request->old('base', $informe?->base?->value))
            ?? BaseInforme::LibretaParcial;

        if ($informe instanceof InformeDiseno) {
            $base = $informe->base;
        }

        return view('admin.informes.editor', [
            'informe' => $informe,
            'config' => [
                'nombre' => (string) $request->old('nombre', $informe?->nombre ?? ''),
                'activo' => filter_var($request->old('activo', $informe?->activo ?? false), FILTER_VALIDATE_BOOLEAN),
                'base' => $base->value,
                'fijo' => $informe instanceof InformeDiseno,
                'bases' => collect(BaseInforme::cases())
                    ->map(fn (BaseInforme $caso): array => [
                        'value' => $caso->value,
                        'label' => $caso->label(),
                    ])
                    ->all(),
                'catalogo' => collect(BaseInforme::cases())
                    ->mapWithKeys(fn (BaseInforme $caso): array => [
                        $caso->value => $this->catalogo->presentar($caso, null),
                    ])
                    ->all(),
                'bloques' => $this->catalogo->presentar($base, is_array($guardados) ? $guardados : null),
            ],
        ]);
    }

    private function establecimientoId(Request $request): int
    {
        $establecimientoId = $request->user()?->establecimiento_id;
        abort_unless($establecimientoId !== null, 403);

        return (int) $establecimientoId;
    }

    private function pertenece(Request $request, InformeDiseno $informe): void
    {
        abort_unless(
            (int) $informe->establecimiento_id === $this->establecimientoId($request),
            404,
        );
    }
}
