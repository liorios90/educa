<?php

namespace App\Http\Controllers\Admin;

use App\Auth\ActiveOferta;
use App\Auth\ActivePeriodo;
use App\Enums\UsoEquivalencia;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpsertEquivalenciaDetalleRequest;
use App\Models\Equivalencia;
use App\Models\EquivalenciaDetalle;
use App\Models\EstablecimientoAsignatura;
use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoComportamiento;
use App\Models\EstablecimientoPeriodo;
use App\Services\EscalaComportamiento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EquivalenciaController extends Controller
{
    public function __construct(private ActiveOferta $activeOferta, private ActivePeriodo $activePeriodo) {}

    public function index(Request $request): View
    {
        $periodo = $this->activePeriodo->get($request->user());

        $equivalencias = $periodo === null
            ? collect()
            : Equivalencia::query()
                ->where('establecimiento_periodo_id', $periodo->id)
                ->orderBy('nombre')
                ->get();

        return view('admin.tablas-equivalencias.index', [
            'periodo' => $periodo,
            'equivalencias' => $equivalencias,
            'tieneComportamiento' => $equivalencias->contains(
                fn (Equivalencia $equivalencia): bool => $equivalencia->esComportamiento(),
            ),
        ]);
    }

    public function create(): View
    {
        $this->periodoActivo();

        return view('admin.tablas-equivalencias.form', ['equivalencia' => new Equivalencia(['activo' => true])]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $periodo = $this->periodoActivo();

        $equivalencia = Equivalencia::query()->create([
            ...$this->validatedAttributes($request, $periodo),
            'establecimiento_periodo_id' => $periodo->id,
        ]);

        if ($request->expectsJson()) {
            return response()->json($this->tablaParaSelector($equivalencia));
        }

        return redirect()->route('Admin.tablas-equivalencias.index')->with('status', 'equivalencia-created');
    }

    public function storeComportamiento(EscalaComportamiento $escala): RedirectResponse
    {
        $periodo = $this->periodoActivo();
        $existente = Equivalencia::query()
            ->where('establecimiento_periodo_id', $periodo->id)
            ->where('uso', UsoEquivalencia::Comportamiento)
            ->first();

        if ($existente instanceof Equivalencia) {
            return redirect()->route('Admin.tablas-equivalencias.detalles.index', $existente);
        }

        $equivalencia = $escala->crearReglamento($periodo);

        return redirect()
            ->route('Admin.tablas-equivalencias.detalles.index', $equivalencia)
            ->with('status', 'equivalencia-created');
    }

    public function edit(Equivalencia $equivalencia): View
    {
        $this->asegurarDelPeriodo($equivalencia);

        return view('admin.tablas-equivalencias.form', compact('equivalencia'));
    }

    public function update(Request $request, Equivalencia $equivalencia): RedirectResponse
    {
        $this->asegurarDelPeriodo($equivalencia);
        $equivalencia->update($this->validatedAttributes($request, $this->periodoActivo(), $equivalencia));

        return redirect()->route('Admin.tablas-equivalencias.index')->with('status', 'equivalencia-updated');
    }

    public function destroy(Equivalencia $equivalencia): RedirectResponse
    {
        $this->asegurarDelPeriodo($equivalencia);

        if ($this->tieneCalificaciones($equivalencia)) {
            return back()->withErrors([
                'equivalencia' => 'Esta tabla ya calificó estudiantes. Desactívala en lugar de eliminarla.',
            ]);
        }

        $equivalencia->delete();

        return redirect()->route('Admin.tablas-equivalencias.index')->with('status', 'equivalencia-deleted');
    }

    public function detalles(Equivalencia $equivalencia): View
    {
        $this->asegurarDelPeriodo($equivalencia);
        $equivalencia->load(['detalles' => fn ($query) => $equivalencia->esComportamiento()
            ? $query->orderByRaw('jerarquia is null')->orderByDesc('jerarquia')->orderBy('id')
            : $query->orderBy('id')]);

        return view('admin.tablas-equivalencias.detalles', compact('equivalencia'));
    }

    public function storeDetalle(UpsertEquivalenciaDetalleRequest $request, Equivalencia $equivalencia): RedirectResponse|JsonResponse
    {
        $this->asegurarDelPeriodo($equivalencia);
        $detalle = $equivalencia->detalles()->create($request->detalle());

        if ($request->expectsJson()) {
            return response()->json($this->detalleParaSelector($detalle));
        }

        return redirect()->route('Admin.tablas-equivalencias.detalles.index', $equivalencia)->with('status', 'equivalencia-detalle-created');
    }

    public function updateDetalle(UpsertEquivalenciaDetalleRequest $request, Equivalencia $equivalencia, EquivalenciaDetalle $detalle): RedirectResponse
    {
        $this->asegurarDelPeriodo($equivalencia);
        $detalle->update($request->detalle());

        return redirect()->route('Admin.tablas-equivalencias.detalles.index', $equivalencia)->with('status', 'equivalencia-detalle-updated');
    }

    public function destroyDetalle(Equivalencia $equivalencia, EquivalenciaDetalle $detalle): RedirectResponse
    {
        $this->asegurarDelPeriodo($equivalencia);

        if (EstablecimientoComportamiento::query()->where('equivalencia_detalle_id', $detalle->id)->exists()) {
            return back()->withErrors([
                'detalle' => 'Esta calificación ya fue usada en un aula. Desactívala en lugar de eliminarla.',
            ]);
        }

        $detalle->delete();

        return redirect()->route('Admin.tablas-equivalencias.detalles.index', $equivalencia)->with('status', 'equivalencia-detalle-deleted');
    }

    public function asignaturas(Request $request, Equivalencia $equivalencia): View|RedirectResponse
    {
        $this->asegurarDelPeriodo($equivalencia);
        abort_if($equivalencia->esComportamiento(), 404);
        $user = $request->user();
        abort_if($user?->establecimiento_id === null, 403);
        if ($this->activeOferta->needsSelection($user)) {
            return redirect()->guest(route('oferta.select'));
        }
        $oferta = $this->activeOferta->get($user);
        $periodo = $this->activePeriodo->get($user);
        $filas = collect();
        if ($oferta !== null && $periodo !== null) {
            $aulas = $this->aulas($user->establecimiento_id, $oferta->id, $periodo->id);
            $asignaturas = EstablecimientoAsignatura::query()->with(['asignatura', 'asignaturaPropia'])
                ->where('establecimiento_id', $user->establecimiento_id)->where('establecimiento_modalidad_jornada_id', $oferta->id)
                ->where('tipo_calificacion', 'cuantitativa')->get()->groupBy('grado_id');
            $actuales = DB::table('establecimiento_aula_asignatura_equivalencias')->whereIn('establecimiento_aula_id', $aulas->pluck('id'))
                ->get()->keyBy(fn (object $row): string => $row->establecimiento_aula_id.':'.$row->establecimiento_asignatura_id);
            $filas = $aulas->flatMap(fn (EstablecimientoAula $aula) => $asignaturas->get($aula->establecimientoGrado?->grado_id, collect())->map(function (EstablecimientoAsignatura $asignatura) use ($aula, $actuales, $equivalencia): array {
                $key = $aula->id.':'.$asignatura->id;
                $actual = $actuales->get($key);

                return ['key' => $key, 'asignatura' => $asignatura->asignaturaPropia?->nombre ?? $asignatura->asignatura?->nombre ?? 'Asignatura', 'grado' => $aula->establecimientoGrado?->grado?->nombre ?? 'Grado', 'grado_id' => $aula->establecimiento_grado_id, 'subnivel_id' => $aula->establecimientoGrado?->subnivel_id, 'subnivel' => $aula->establecimientoGrado?->subnivel?->nombre ?? '', 'nivel_id' => $aula->establecimientoGrado?->subnivel?->nivel_id, 'nivel' => $aula->establecimientoGrado?->subnivel?->nivel?->nombre ?? '', 'aula' => $aula->paralelo, 'actual' => $actual, 'pertenece' => (int) ($actual?->equivalencia_id ?? 0) === (int) $equivalencia->id];
            }))->unique(fn (array $fila): string => $fila['grado_id'].':'.substr($fila['key'], 0, strpos($fila['key'], ':')).':'.substr($fila['key'], strpos($fila['key'], ':') + 1))->values();
        }

        $tablasDestino = Equivalencia::query()
            ->where('establecimiento_periodo_id', $equivalencia->establecimiento_periodo_id)
            ->where('uso', UsoEquivalencia::Asignatura)
            ->where('activo', true)
            ->whereKeyNot($equivalencia->id)
            ->orderBy('nombre')
            ->get(['id', 'nombre']);

        return view('admin.tablas-equivalencias.asignaturas', ['equivalencia' => $equivalencia, 'filas' => $filas, 'tablasDestino' => $tablasDestino]);
    }

    public function actualizarAsignaturas(Request $request, Equivalencia $equivalencia): RedirectResponse
    {
        $this->asegurarDelPeriodo($equivalencia);
        abort_if($equivalencia->esComportamiento(), 404);
        $user = $request->user();
        abort_if($user?->establecimiento_id === null, 403);
        if ($this->activeOferta->needsSelection($user)) {
            return redirect()->guest(route('oferta.select'));
        }
        $oferta = $this->activeOferta->get($user);
        $periodo = $this->activePeriodo->get($user);
        abort_if($oferta === null || $periodo === null, 403);
        $aulas = $this->aulas($user->establecimiento_id, $oferta->id, $periodo->id);
        $establecimientoGradoId = (int) $request->validate(['establecimiento_grado_id' => ['required', 'integer']])['establecimiento_grado_id'];
        $aulas = $aulas->where('establecimiento_grado_id', $establecimientoGradoId)->values();
        abort_if($aulas->isEmpty(), 422, 'El grado seleccionado no pertenece al periodo activo.');
        if ($request->filled('mover')) {
            $data = $request->validate([
                'mover' => ['required', 'string', 'regex:/^\d+:\d+$/'],
                'destinos' => ['required', 'array'],
                'destinos.*' => ['required', 'integer'],
                'nivel_id' => ['required', 'integer'],
                'subnivel_id' => ['required', 'integer'],
            ]);
            [$aulaId, $asignaturaId] = array_map('intval', explode(':', $data['mover']));
            abort_unless($aulas->contains('id', $aulaId), 422, 'El aula seleccionada no pertenece al grado activo.');
            abort_unless(EstablecimientoAsignatura::query()
                ->whereKey($asignaturaId)
                ->where('establecimiento_id', $user->establecimiento_id)
                ->where('establecimiento_modalidad_jornada_id', $oferta->id)
                ->where('tipo_calificacion', 'cuantitativa')
                ->where('grado_id', $aulas->first()->establecimientoGrado?->grado_id)
                ->exists(), 422, 'La asignatura no corresponde al aula seleccionada.');
            $destinoId = (int) ($data['destinos'][$data['mover']] ?? 0);
            $destino = Equivalencia::query()
                ->whereKey($destinoId)
                ->where('establecimiento_periodo_id', $equivalencia->establecimiento_periodo_id)
                ->where('uso', UsoEquivalencia::Asignatura)
                ->where('activo', true)
                ->firstOrFail();
            $actualizado = DB::table('establecimiento_aula_asignatura_equivalencias')
                ->where('establecimiento_aula_id', $aulaId)
                ->where('establecimiento_asignatura_id', $asignaturaId)
                ->where('equivalencia_id', $equivalencia->id)
                ->update(['equivalencia_id' => $destino->id, 'updated_at' => now()]);
            abort_unless($actualizado === 1, 422, 'La asignatura ya no pertenece a esta tabla de equivalencias.');

            return redirect()->route('Admin.tablas-equivalencias.asignaturas.index', [
                'equivalencia' => $equivalencia,
                'nivel_id' => $data['nivel_id'],
                'subnivel_id' => $data['subnivel_id'],
                'grado' => $establecimientoGradoId,
            ])->with('status', 'equivalencia-asignatura-moved');
        }
        $asignaturas = EstablecimientoAsignatura::query()->where('establecimiento_id', $user->establecimiento_id)
            ->where('establecimiento_modalidad_jornada_id', $oferta->id)->where('tipo_calificacion', 'cuantitativa')->get()->keyBy('id');
        $permitidas = $aulas->flatMap(fn (EstablecimientoAula $aula) => $asignaturas
            ->filter(fn (EstablecimientoAsignatura $asignatura): bool => (int) $asignatura->grado_id === (int) $aula->establecimientoGrado?->grado_id)
            ->keys()->map(fn ($id): string => $aula->id.':'.$id));
        $seleccionadas = collect($request->validate(['asignaciones' => ['sometimes', 'array'], 'asignaciones.*' => ['string', 'regex:/^\d+:\d+$/', 'distinct']])['asignaciones'] ?? []);
        if ($seleccionadas->diff($permitidas)->isNotEmpty()) {
            abort(422, 'Selecciona únicamente asignaturas cuantitativas del periodo activo.');
        }
        $clavesOcupadasPorOtraEquivalencia = DB::table('establecimiento_aula_asignatura_equivalencias')
            ->whereIn('establecimiento_aula_id', $aulas->pluck('id'))
            ->where('equivalencia_id', '!=', $equivalencia->id)
            ->get()
            ->map(fn (object $row): string => $row->establecimiento_aula_id.':'.$row->establecimiento_asignatura_id);
        if ($seleccionadas->intersect($clavesOcupadasPorOtraEquivalencia)->isNotEmpty()) {
            abort(422, 'Una asignatura seleccionada ya pertenece a otra tabla de equivalencias.');
        }
        DB::transaction(function () use ($aulas, $equivalencia, $seleccionadas): void {
            $claves = $seleccionadas->flip();
            $actuales = DB::table('establecimiento_aula_asignatura_equivalencias')->whereIn('establecimiento_aula_id', $aulas->pluck('id'))->get();
            $quitar = $actuales->filter(fn (object $row): bool => (int) $row->equivalencia_id === (int) $equivalencia->id && ! $claves->has($row->establecimiento_aula_id.':'.$row->establecimiento_asignatura_id))->pluck('id');
            if ($quitar->isNotEmpty()) {
                DB::table('establecimiento_aula_asignatura_equivalencias')->whereIn('id', $quitar)->delete();
            }
            $rows = $seleccionadas->map(function (string $key) use ($equivalencia): array {
                [$aulaId, $asignaturaId] = array_map('intval', explode(':', $key));

                return ['establecimiento_aula_id' => $aulaId, 'establecimiento_asignatura_id' => $asignaturaId, 'equivalencia_id' => $equivalencia->id, 'created_at' => now(), 'updated_at' => now()];
            })->all();
            if ($rows !== []) {
                DB::table('establecimiento_aula_asignatura_equivalencias')->upsert($rows, ['establecimiento_aula_id', 'establecimiento_asignatura_id'], ['equivalencia_id', 'updated_at']);
            }
        });

        return redirect()->route('Admin.tablas-equivalencias.asignaturas.index', $equivalencia)->with('status', 'equivalencia-asignaturas-updated');
    }

    private function periodoActivo(): EstablecimientoPeriodo
    {
        $periodo = $this->activePeriodo->get(request()->user());
        abort_if($periodo === null, 404);

        return $periodo;
    }

    private function asegurarDelPeriodo(Equivalencia $equivalencia): void
    {
        abort_unless((int) $equivalencia->establecimiento_periodo_id === (int) $this->periodoActivo()->id, 404);
    }

    /** @return Collection<int, EstablecimientoAula> */
    private function aulas(int $establecimientoId, int $ofertaId, int $periodoId): Collection
    {
        return EstablecimientoAula::query()->with(['establecimientoGrado.grado', 'establecimientoGrado.subnivel.nivel'])->where('establecimiento_id', $establecimientoId)
            ->where('establecimiento_modalidad_jornada_id', $ofertaId)->where('establecimiento_periodo_id', $periodoId)
            ->orderBy('establecimiento_grado_id')->orderBy('paralelo')->get();
    }

    /**
     * @return array{nombre: string, descripcion: ?string, uso: UsoEquivalencia, activo: bool}
     */
    private function validatedAttributes(Request $request, EstablecimientoPeriodo $periodo, ?Equivalencia $actual = null): array
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string'],
            'uso' => ['required', Rule::enum(UsoEquivalencia::class)],
            'activo' => ['required', 'boolean'],
        ]);
        $uso = UsoEquivalencia::from($data['uso']);

        if ($uso === UsoEquivalencia::Comportamiento) {
            $existe = Equivalencia::query()
                ->where('establecimiento_periodo_id', $periodo->id)
                ->where('uso', UsoEquivalencia::Comportamiento)
                ->when($actual !== null, fn ($query) => $query->whereKeyNot($actual->id))
                ->exists();

            if ($existe) {
                throw ValidationException::withMessages([
                    'uso' => 'Este periodo ya tiene una tabla de comportamiento.',
                ]);
            }
        }

        if ($actual?->esComportamiento() && $uso !== UsoEquivalencia::Comportamiento && $this->tieneCalificaciones($actual)) {
            throw ValidationException::withMessages([
                'uso' => 'Esta tabla ya calificó estudiantes. Conserva el uso de comportamiento.',
            ]);
        }

        return [
            'nombre' => $data['nombre'],
            'descripcion' => $data['descripcion'] ?? null,
            'uso' => $uso,
            'activo' => (bool) $data['activo'],
        ];
    }

    /**
     * @return array{id: int, nombre: string, descripcion: string|null, uso: string, activo: bool, visible: bool, detalles: list<empty>}
     */
    private function tablaParaSelector(Equivalencia $equivalencia): array
    {
        return [
            'id' => $equivalencia->id,
            'nombre' => $equivalencia->nombre,
            'descripcion' => $equivalencia->descripcion,
            'uso' => $equivalencia->uso->value,
            'activo' => $equivalencia->activo,
            'visible' => $equivalencia->uso === UsoEquivalencia::Asignatura && $equivalencia->activo,
            'detalles' => [],
        ];
    }

    /**
     * @return array{id: int, nombre: string, valor: string|null, minimo: string|null, maximo: string|null}
     */
    private function detalleParaSelector(EquivalenciaDetalle $detalle): array
    {
        return [
            'id' => $detalle->id,
            'nombre' => $detalle->nombre,
            'valor' => $detalle->valor,
            'minimo' => $detalle->minimo === null ? null : (string) $detalle->minimo,
            'maximo' => $detalle->maximo === null ? null : (string) $detalle->maximo,
        ];
    }

    private function tieneCalificaciones(Equivalencia $equivalencia): bool
    {
        return EstablecimientoComportamiento::query()
            ->whereIn('equivalencia_detalle_id', $equivalencia->detalles()->select('id'))
            ->exists();
    }
}
