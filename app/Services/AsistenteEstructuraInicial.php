<?php

namespace App\Services;

use App\Enums\TipoAsignatura;
use App\Enums\TipoCalificacion;
use App\Models\Establecimiento;
use App\Models\EstablecimientoModalidadJornada;
use App\Models\Sys_Area;
use App\Models\Sys_Asignatura;
use App\Models\Sys_Grado;
use App\Models\Sys_Nivel;
use App\Models\Sys_Subnivel;
use Illuminate\Support\Facades\DB;

class AsistenteEstructuraInicial
{
    public function __construct(
        private SyncEstablecimientoEstructura $estructura,
        private SyncEstablecimientoAsignaturas $asignaturas,
    ) {}

    public function sinEstructura(EstablecimientoModalidadJornada $oferta): bool
    {
        return ! $oferta->grados()->exists();
    }

    /**
     * @return list<array{
     *     id: int,
     *     nombre: string,
     *     siglas: ?string,
     *     descripcion: ?string,
     *     subniveles: list<array{
     *         id: int,
     *         nombre: string,
     *         siglas: ?string,
     *         descripcion: ?string,
     *         usa_ambitos: bool,
     *         tiene_catalogo: bool,
     *         grados: list<array{id: int, nombre: string, siglas: ?string, descripcion: ?string}>,
     *         areas: list<array{
     *             id: int,
     *             nombre: string,
     *             descripcion: ?string,
     *             asignaturas: list<array{id: int, nombre: string, codigo: ?string}>
     *         }>
     *     }>
     * }>
     */
    public function catalogo(): array
    {
        return Sys_Nivel::query()
            ->with([
                'subniveles.grados',
                'subniveles.areas' => fn ($query) => $query
                    ->where('es_tecnica', false)
                    ->orderBy('orden')
                    ->orderBy('nombre')
                    ->orderBy('id'),
                'subniveles.areas.asignaturas',
            ])
            ->orderBy('id')
            ->get()
            ->map(fn (Sys_Nivel $nivel): array => [
                'id' => (int) $nivel->id,
                'nombre' => (string) $nivel->nombre,
                'siglas' => $nivel->siglas,
                'descripcion' => $nivel->descripcion,
                'subniveles' => $nivel->subniveles->map(fn (Sys_Subnivel $subnivel): array => [
                    'id' => (int) $subnivel->id,
                    'nombre' => (string) $subnivel->nombre,
                    'siglas' => $subnivel->siglas,
                    'descripcion' => $subnivel->descripcion,
                    'usa_ambitos' => (bool) $subnivel->usa_ambitos,
                    'tiene_catalogo' => $subnivel->areas->contains(
                        fn (Sys_Area $area): bool => $area->asignaturas->isNotEmpty(),
                    ),
                    'grados' => $subnivel->grados->map(fn (Sys_Grado $grado): array => [
                        'id' => (int) $grado->id,
                        'nombre' => (string) $grado->nombre,
                        'siglas' => $grado->siglas,
                        'descripcion' => $grado->descripcion,
                    ])->values()->all(),
                    'areas' => $subnivel->areas->map(fn (Sys_Area $area): array => [
                        'id' => (int) $area->id,
                        'nombre' => (string) $area->nombre,
                        'descripcion' => $area->descripcion,
                        'asignaturas' => $area->asignaturas->map(fn (Sys_Asignatura $asignatura): array => [
                            'id' => (int) $asignatura->id,
                            'nombre' => (string) $asignatura->nombre,
                            'codigo' => $asignatura->codigo,
                        ])->values()->all(),
                    ])->values()->all(),
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $gradoIds
     * @param  array<int, string|null>  $nombresGrados
     * @param  array<int, string|null>  $nombresSubniveles
     * @param  list<array{asignatura_id: int, grado_id: int}>  $seleccion
     * @param  list<array{clave: string, nombre: string, area_id: int, tipo: string, grados: list<int>}>  $propias
     */
    public function guardar(
        Establecimiento $establecimiento,
        EstablecimientoModalidadJornada $oferta,
        array $gradoIds,
        array $nombresGrados,
        array $nombresSubniveles,
        array $seleccion,
        array $propias,
    ): void {
        $preparado = $this->preparar($seleccion, $propias);

        DB::transaction(function () use (
            $establecimiento,
            $oferta,
            $gradoIds,
            $nombresGrados,
            $nombresSubniveles,
            $preparado,
        ): void {
            $this->estructura->handle(
                $establecimiento,
                $oferta,
                $gradoIds,
                $nombresGrados,
                $nombresSubniveles,
            );

            if ($preparado['filas'] !== [] || $preparado['definiciones'] !== []) {
                $this->asignaturas->handle(
                    $establecimiento,
                    $oferta,
                    $preparado['filas'],
                    [],
                    $preparado['definiciones'],
                );
            }
        });
    }

    /**
     * @param  list<array{asignatura_id: int, grado_id: int}>  $seleccion
     * @param  list<array{clave: string, nombre: string, area_id: int, tipo: string, grados: list<int>}>  $propias
     * @return array{
     *     filas: list<array<string, mixed>>,
     *     definiciones: list<array{clave: string, id: null, nombre: string, area_id: int, tipo_asignatura: TipoAsignatura, figura_profesional_id: null, eliminar: false}>
     * }
     */
    private function preparar(array $seleccion, array $propias): array
    {
        $asignaturas = Sys_Asignatura::query()
            ->with(['area.subnivel', 'gradosCurriculares'])
            ->whereIn('id', array_column($seleccion, 'asignatura_id'))
            ->get()
            ->keyBy('id');
        $gradoIds = array_column($seleccion, 'grado_id');

        foreach ($propias as $propia) {
            array_push($gradoIds, ...$propia['grados']);
        }

        $gradoIds = array_values(array_unique($gradoIds));
        $grados = Sys_Grado::query()
            ->with('subnivel')
            ->whereIn('id', $gradoIds)
            ->get()
            ->keyBy('id');
        $filas = [];

        foreach ($seleccion as $fila) {
            $asignatura = $asignaturas->get($fila['asignatura_id']);
            $grado = $grados->get($fila['grado_id']);

            if (! $asignatura instanceof Sys_Asignatura || ! $grado instanceof Sys_Grado) {
                continue;
            }

            $gradoCurricular = $asignatura->gradosCurriculares->firstWhere('id', $grado->id);
            $tipoAsignatura = $gradoCurricular === null
                ? TipoAsignatura::TroncoComun
                : ((bool) $gradoCurricular->pivot->obligatoria
                    ? TipoAsignatura::TroncoComun
                    : TipoAsignatura::Optativa);
            $calificacion = $this->calificacion($grado);

            $filas[] = [
                'asignatura_id' => (int) $asignatura->id,
                'asignatura_propia_clave' => null,
                'figura_profesional_id' => null,
                'area_id' => (int) $asignatura->area_id,
                'grado_id' => (int) $grado->id,
                'tipo_asignatura' => $tipoAsignatura,
                'aparece_en_libreta' => true,
                'horas_catalogo' => $asignatura->horas_semanales,
                'tipo_calificacion' => $calificacion['tipo_calificacion'],
                'califica_por_destrezas' => $calificacion['califica_por_destrezas'],
                'usa_tabla_equivalencias' => false,
                'porcentaje' => null,
                'origen' => 'asignaturas.'.$asignatura->id,
            ];
        }

        $definiciones = [];

        foreach ($propias as $propia) {
            $tipo = TipoAsignatura::tryFrom($propia['tipo']);

            if (! $tipo instanceof TipoAsignatura) {
                continue;
            }

            $definiciones[] = [
                'clave' => $propia['clave'],
                'id' => null,
                'nombre' => $propia['nombre'],
                'area_id' => $propia['area_id'],
                'tipo_asignatura' => $tipo,
                'figura_profesional_id' => null,
                'eliminar' => false,
            ];

            foreach ($propia['grados'] as $gradoId) {
                $grado = $grados->get($gradoId);

                if (! $grado instanceof Sys_Grado) {
                    continue;
                }

                $calificacion = $this->calificacion($grado);

                $filas[] = [
                    'asignatura_id' => null,
                    'asignatura_propia_clave' => $propia['clave'],
                    'figura_profesional_id' => null,
                    'area_id' => $propia['area_id'],
                    'grado_id' => (int) $grado->id,
                    'tipo_asignatura' => $tipo,
                    'aparece_en_libreta' => true,
                    'horas_catalogo' => null,
                    'tipo_calificacion' => $calificacion['tipo_calificacion'],
                    'califica_por_destrezas' => $calificacion['califica_por_destrezas'],
                    'usa_tabla_equivalencias' => false,
                    'porcentaje' => null,
                    'origen' => 'propias.'.$propia['clave'],
                ];
            }
        }

        return [
            'filas' => $filas,
            'definiciones' => $definiciones,
        ];
    }

    /**
     * @return array{tipo_calificacion: TipoCalificacion, califica_por_destrezas: bool}
     */
    private function calificacion(Sys_Grado $grado): array
    {
        $tipo = $grado->subnivel?->tipo_calificacion ?? TipoCalificacion::Cuantitativa;

        return [
            'tipo_calificacion' => $tipo,
            'califica_por_destrezas' => $tipo === TipoCalificacion::Cualitativa
                && (bool) $grado->subnivel?->califica_por_destrezas,
        ];
    }
}
