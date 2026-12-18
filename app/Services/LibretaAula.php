<?php

namespace App\Services;

use App\Enums\EsquemaCiclo;
use App\Enums\ModoPonderacionCiclos;
use App\Enums\TipoCalificacion;
use App\Enums\TipoCierreEvaluacion;
use App\Models\Alumno;
use App\Models\Establecimiento;
use App\Models\EstablecimientoAsignatura;
use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoAulaDocente;
use App\Models\EstablecimientoCierreActividad;
use App\Models\EstablecimientoInsumoActividad;
use App\Models\EstablecimientoPeriodo;
use App\Models\EstablecimientoPeriodoCiclo;
use Illuminate\Support\Collection;

class LibretaAula
{
    private ?Establecimiento $establecimiento = null;

    public function __construct(
        private AsignacionesDocente $asignaciones,
        private DecimalesEstablecimiento $decimales,
    ) {}

    /**
     * @return Collection<int, EstablecimientoAula>
     */
    public function aulasDelPeriodo(EstablecimientoPeriodo $periodo): Collection
    {
        return EstablecimientoAula::query()
            ->with(['establecimientoGrado.grado'])
            ->where('establecimiento_id', $periodo->establecimiento_id)
            ->where('establecimiento_periodo_id', $periodo->id)
            ->where('establecimiento_modalidad_jornada_id', $periodo->establecimiento_modalidad_jornada_id)
            ->orderBy('establecimiento_grado_id')
            ->orderBy('paralelo')
            ->get()
            ->sortBy(fn (EstablecimientoAula $aula): string => $aula->etiqueta(), SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * @return array{
     *     ciclo_label: string,
     *     materias: list<array<string, mixed>>
     * }
     */
    public function paraAula(EstablecimientoAula $aula): array
    {
        $aula->loadMissing(['establecimiento', 'periodo.ciclos', 'establecimientoGrado.grado', 'asignaciones.malla.asignatura', 'asignaciones.malla.asignaturaPropia']);
        $this->establecimiento = $aula->establecimiento;
        $periodo = $aula->periodo;
        $ciclos = $periodo?->ciclos ?? collect();

        $actividades = EstablecimientoInsumoActividad::query()
            ->with(['detalle', 'calificaciones'])
            ->where('establecimiento_aula_id', $aula->id)
            ->orderBy('parcial_numero')
            ->orderBy('id')
            ->get()
            ->groupBy('establecimiento_asignatura_id');

        $cierres = EstablecimientoCierreActividad::query()
            ->with('calificaciones.mejora')
            ->where('establecimiento_aula_id', $aula->id)
            ->get()
            ->groupBy('establecimiento_asignatura_id');

        $materias = $aula->asignaciones
            ->map(fn (EstablecimientoAulaDocente $asignacion): ?EstablecimientoAsignatura => $asignacion->malla)
            ->filter()
            ->unique('id')
            ->sortBy(fn (EstablecimientoAsignatura $asignatura): string => $asignatura->nombre(), SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->map(fn (EstablecimientoAsignatura $asignatura): array => $this->materia(
                $aula,
                $asignatura,
                $ciclos,
                $actividades->get($asignatura->id, collect()),
                $cierres->get($asignatura->id, collect()),
            ))
            ->all();

        return [
            'ciclo_label' => $this->etiquetaCiclos($periodo?->esquema_ciclo),
            'materias' => $materias,
        ];
    }

    /**
     * @return array{
     *     ciclo_label: string,
     *     materias: list<array<string, mixed>>
     * }
     */
    public function paraAlumno(EstablecimientoAula $aula, int $alumnoId): array
    {
        $libreta = $this->paraAula($aula);
        $libreta['materias'] = array_values(array_filter(
            array_map(function (array $materia) use ($alumnoId): array {
                $materia['filas'] = array_values(array_filter(
                    $materia['filas'],
                    fn (array $fila): bool => (int) $fila['alumno_id'] === $alumnoId,
                ));

                return $materia;
            }, $libreta['materias']),
            fn (array $materia): bool => $materia['filas'] !== [],
        ));

        return $libreta;
    }

    /**
     * @param  Collection<int, EstablecimientoPeriodoCiclo>  $ciclos
     * @param  Collection<int, EstablecimientoInsumoActividad>  $actividades
     * @param  Collection<int, EstablecimientoCierreActividad>  $cierres
     * @return array<string, mixed>
     */
    private function materia(
        EstablecimientoAula $aula,
        EstablecimientoAsignatura $asignatura,
        Collection $ciclos,
        Collection $actividades,
        Collection $cierres,
    ): array {
        $alumnos = $this->asignaciones->alumnosDe($aula, $asignatura);
        $tipo = $this->asignaciones->tipoInsumoAsignado((int) $aula->id, (int) $asignatura->id);
        $cuantitativa = ($tipo?->tipo_calificacion ?? $asignatura->tipo_calificacion->value) === TipoCalificacion::Cuantitativa->value;
        $primerCiclo = $ciclos->first();
        $pesosFinales = $primerCiclo instanceof EstablecimientoPeriodoCiclo
            ? $this->asignaciones->pesosEvaluacion($aula, $asignatura, $primerCiclo)
            : ['examen_final' => 0.0, 'proyecto_final' => 0.0];

        $grupos = [];
        $columnas = [];
        $pesosPorCiclo = [];

        foreach ($ciclos as $ciclo) {
            $pesos = $this->asignaciones->pesosEvaluacion($aula, $asignatura, $ciclo);
            $pesosPorCiclo[$ciclo->id] = $pesos;
            $columnasCiclo = [];

            if ($pesos['insumos'] > 0.009) {
                $columnasCiclo[] = [
                    'clave' => 'insumos-'.$ciclo->id,
                    'etiqueta' => 'Insumos',
                    'ayuda' => '100 %',
                    'tipo' => 'insumos',
                ];
                $columnasCiclo[] = [
                    'clave' => 'insumos-pond-'.$ciclo->id,
                    'etiqueta' => 'Pond.',
                    'ayuda' => $this->porcentaje($pesos['insumos']),
                ];
            }

            if ($pesos['examen'] > 0.009) {
                $columnasCiclo[] = [
                    'clave' => 'examen-'.$ciclo->id,
                    'etiqueta' => 'Examen',
                    'ayuda' => $this->porcentaje($pesos['examen']),
                ];
            }

            if ($pesos['proyecto'] > 0.009) {
                $columnasCiclo[] = [
                    'clave' => 'proyecto-'.$ciclo->id,
                    'etiqueta' => 'Proyecto',
                    'ayuda' => $this->porcentaje($pesos['proyecto']),
                ];
            }

            $columnasCiclo[] = [
                'clave' => 'promedio-ciclo-'.$ciclo->id,
                'etiqueta' => 'Prom.',
                'ayuda' => $this->porcentaje($pesos['periodo']),
            ];

            $grupos[] = [
                'clave' => 'ciclo-'.$ciclo->id,
                'etiqueta' => $ciclo->nombre,
                'columnas' => count($columnasCiclo),
            ];
            array_push($columnas, ...$columnasCiclo);
        }

        $columnasFinales = [];

        if ($pesosFinales['examen_final'] > 0.009) {
            $columnasFinales[] = [
                'clave' => 'examen-final',
                'etiqueta' => 'Examen final',
                'ayuda' => $this->porcentaje($pesosFinales['examen_final']),
            ];
        }

        if ($pesosFinales['proyecto_final'] > 0.009) {
            $columnasFinales[] = [
                'clave' => 'proyecto-final',
                'etiqueta' => 'Proyecto final',
                'ayuda' => $this->porcentaje($pesosFinales['proyecto_final']),
            ];
        }

        if ($columnasFinales !== []) {
            $grupos[] = [
                'clave' => 'finales',
                'etiqueta' => 'Finales',
                'columnas' => count($columnasFinales),
            ];
            array_push($columnas, ...$columnasFinales);
        }

        $grupos[] = [
            'clave' => 'promedio',
            'etiqueta' => 'Periodo',
            'columnas' => 1,
        ];
        $columnas[] = [
            'clave' => 'promedio',
            'etiqueta' => 'Promedio',
            'ayuda' => '',
        ];

        $filas = $alumnos->map(function (Alumno $alumno) use ($aula, $asignatura, $ciclos, $actividades, $cierres, $cuantitativa, $pesosPorCiclo, $pesosFinales, $columnas): array {
            $celdas = [];
            $anclas = [];
            $promediosCiclo = [];
            $nombreAlumno = trim(($alumno->persona->apellidos ?? '').' '.($alumno->persona->nombres ?? ''));

            foreach ($ciclos as $ciclo) {
                $pesos = $pesosPorCiclo[$ciclo->id];
                $delCiclo = $actividades->where('establecimiento_periodo_ciclo_id', $ciclo->id)->values();

                $insumosCien = $cuantitativa
                    ? $this->promedioInsumosAlCien($delCiclo, (int) $alumno->id)
                    : null;
                $insumosPond = $this->aplicar(
                    $insumosCien === null ? null : $insumosCien * ($pesos['insumos'] / 100),
                );

                if ($pesos['insumos'] > 0.009) {
                    $clave = 'insumos-'.$ciclo->id;
                    $celdas[$clave] = $this->textoNota($insumosCien);
                    $celdas['insumos-pond-'.$ciclo->id] = $this->textoNota($insumosPond);
                    $detalle = $this->detalleInsumos($delCiclo, (int) $alumno->id);

                    if ($detalle !== []) {
                        $anclas[$clave] = [
                            'id' => 'insumos-'.$asignatura->id.'-'.$ciclo->id.'-'.$alumno->id,
                            'encabezado' => 'Insumos',
                            'titulo' => $nombreAlumno.' · '.$asignatura->nombre().' · '.$ciclo->nombre,
                            'grupos' => $detalle,
                            'actividades' => [],
                        ];
                    }
                }

                $examen = $this->cierreDe($cierres, TipoCierreEvaluacion::Examen, (int) $alumno->id, (int) $ciclo->id);
                $proyecto = $this->cierreDe($cierres, TipoCierreEvaluacion::Proyecto, (int) $alumno->id, (int) $ciclo->id);
                $tituloCiclo = $nombreAlumno.' · '.$asignatura->nombre().' · '.$ciclo->nombre;

                if ($pesos['examen'] > 0.009) {
                    $clave = 'examen-'.$ciclo->id;
                    $celdas[$clave] = $this->textoNota($examen);
                    $anclas[$clave] = $this->anclaCierre(
                        'examen-'.$asignatura->id.'-'.$ciclo->id.'-'.$alumno->id,
                        'Examen',
                        $tituloCiclo,
                        $cierres,
                        TipoCierreEvaluacion::Examen,
                        (int) $alumno->id,
                        (int) $ciclo->id,
                    );
                }

                if ($pesos['proyecto'] > 0.009) {
                    $clave = 'proyecto-'.$ciclo->id;
                    $celdas[$clave] = $this->textoNota($proyecto);
                    $anclas[$clave] = $this->anclaCierre(
                        'proyecto-'.$asignatura->id.'-'.$ciclo->id.'-'.$alumno->id,
                        'Proyecto',
                        $tituloCiclo,
                        $cierres,
                        TipoCierreEvaluacion::Proyecto,
                        (int) $alumno->id,
                        (int) $ciclo->id,
                    );
                }

                $promedioCiclo = $cuantitativa
                    ? $this->promedioCiclo($insumosCien, $examen, $proyecto, $pesos)
                    : null;
                $celdas['promedio-ciclo-'.$ciclo->id] = $this->textoNota($promedioCiclo);
                $promediosCiclo[] = [
                    'valor' => $promedioCiclo,
                    'peso' => $pesos['periodo'],
                ];
            }

            $examenFinal = $this->cierreDe($cierres, TipoCierreEvaluacion::ExamenFinal, (int) $alumno->id);
            $proyectoFinal = $this->cierreDe($cierres, TipoCierreEvaluacion::ProyectoFinal, (int) $alumno->id);

            $tituloPeriodo = $nombreAlumno.' · '.$asignatura->nombre();

            if ($pesosFinales['examen_final'] > 0.009) {
                $celdas['examen-final'] = $this->textoNota($examenFinal);
                $anclas['examen-final'] = $this->anclaCierre(
                    'examen-final-'.$asignatura->id.'-'.$alumno->id,
                    'Examen final',
                    $tituloPeriodo,
                    $cierres,
                    TipoCierreEvaluacion::ExamenFinal,
                    (int) $alumno->id,
                );
            }

            if ($pesosFinales['proyecto_final'] > 0.009) {
                $celdas['proyecto-final'] = $this->textoNota($proyectoFinal);
                $anclas['proyecto-final'] = $this->anclaCierre(
                    'proyecto-final-'.$asignatura->id.'-'.$alumno->id,
                    'Proyecto final',
                    $tituloPeriodo,
                    $cierres,
                    TipoCierreEvaluacion::ProyectoFinal,
                    (int) $alumno->id,
                );
            }

            $celdas['promedio'] = $cuantitativa
                ? $this->textoNota($this->promedioPeriodo(
                    $aula,
                    $promediosCiclo,
                    $examenFinal,
                    $proyectoFinal,
                    $pesosFinales,
                ))
                : '—';

            foreach ($columnas as $columna) {
                $celdas[$columna['clave']] ??= '—';
            }

            return [
                'alumno_id' => (int) $alumno->id,
                'alumno' => $nombreAlumno,
                'celdas' => $celdas,
                'anclas' => $anclas,
            ];
        })->all();

        return [
            'id' => (int) $asignatura->id,
            'nombre' => $asignatura->nombre(),
            'cuantitativa' => $cuantitativa,
            'grupos' => $grupos,
            'columnas' => $columnas,
            'filas' => $filas,
        ];
    }

    public function conEstablecimiento(?Establecimiento $establecimiento): self
    {
        $this->establecimiento = $establecimiento;

        return $this;
    }

    /**
     * @param  array{insumos: float, examen: float, proyecto: float, periodo?: float, examen_final?: float, proyecto_final?: float}  $pesos
     */
    public function promedioCiclo(
        ?float $insumos,
        ?float $examen,
        ?float $proyecto,
        array $pesos,
    ): ?float {
        $suma = 0.0;
        $tieneNota = false;

        foreach ([
            'insumos' => $insumos,
            'examen' => $examen,
            'proyecto' => $proyecto,
        ] as $clave => $valor) {
            if (($pesos[$clave] ?? 0) <= 0.009 || $valor === null) {
                continue;
            }

            $suma += $valor * ($pesos[$clave] / 100);
            $tieneNota = true;
        }

        if (! $tieneNota) {
            return null;
        }

        return $this->aplicar($suma);
    }

    /**
     * @param  list<array{valor: ?float, peso: float}>  $promediosCiclo
     * @param  array{insumos: float, examen: float, proyecto: float, periodo: float, examen_final: float, proyecto_final: float}  $pesosFinales
     */
    public function promedioPeriodo(
        EstablecimientoAula $aula,
        array $promediosCiclo,
        ?float $examenFinal,
        ?float $proyectoFinal,
        array $pesosFinales,
    ): ?float {
        $aula->loadMissing('periodo');
        $modo = $aula->periodo?->modo_ponderacion_ciclos ?? ModoPonderacionCiclos::Individual;
        $partes = [];

        if ($modo === ModoPonderacionCiclos::Promedio) {
            $valores = array_values(array_filter(
                array_map(fn (array $ciclo): ?float => $ciclo['valor'], $promediosCiclo),
                fn (?float $valor): bool => $valor !== null,
            ));

            if ($valores !== []) {
                $partes[] = [
                    'valor' => array_sum($valores) / count($valores),
                    'peso' => (float) ($aula->periodo?->porcentaje_promedio_ciclos ?? 0),
                ];
            }
        } else {
            foreach ($promediosCiclo as $ciclo) {
                if ($ciclo['valor'] !== null && $ciclo['peso'] > 0.009) {
                    $partes[] = ['valor' => $ciclo['valor'], 'peso' => $ciclo['peso']];
                }
            }
        }

        if ($pesosFinales['examen_final'] > 0.009 && $examenFinal !== null) {
            $partes[] = ['valor' => $examenFinal, 'peso' => $pesosFinales['examen_final']];
        }

        if ($pesosFinales['proyecto_final'] > 0.009 && $proyectoFinal !== null) {
            $partes[] = ['valor' => $proyectoFinal, 'peso' => $pesosFinales['proyecto_final']];
        }

        return $this->ponderar($partes);
    }

    /**
     * @param  Collection<int, EstablecimientoInsumoActividad>  $actividades
     * @return list<array{nombre: string, porcentaje: string, promedio: string, actividades: list<array{id: int, nombre: string, parcial: string, nota: string, observacion: string}>}>
     */
    private function detalleInsumos(Collection $actividades, int $alumnoId): array
    {
        return $actividades
            ->groupBy('tipo_insumo_detalle_id')
            ->map(function (Collection $grupo) use ($alumnoId): array {
                /** @var EstablecimientoInsumoActividad $primera */
                $primera = $grupo->first();
                $detalle = $primera->detalle;
                $notas = $this->notasIngresadas($grupo, $alumnoId);
                $promedio = $notas->isEmpty()
                    ? null
                    : $notas->sum() / $notas->count();

                return [
                    'nombre' => $detalle?->nombre ?? 'Insumo',
                    'porcentaje' => $detalle?->porcentaje === null ? '' : $this->porcentaje((float) $detalle->porcentaje),
                    'promedio' => $this->textoNota($promedio),
                    'actividades' => $grupo
                        ->map(fn (EstablecimientoInsumoActividad $actividad): array => [
                            'id' => (int) $actividad->id,
                            'nombre' => $actividad->nombre,
                            'parcial' => $actividad->parcial_numero > 0 ? $this->etiquetaParcial((int) $actividad->parcial_numero) : '',
                            'nota' => $this->notaDe($actividad->calificaciones, $alumnoId),
                            'observacion' => $this->observacionDe($actividad->calificaciones, $alumnoId),
                        ])
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, EstablecimientoInsumoActividad>  $actividades
     */
    public function promedioInsumosAlCien(Collection $actividades, int $alumnoId): ?float
    {
        ['partes' => $partes, 'simples' => $simples] = $this->partesInsumos($actividades, $alumnoId);

        if ($partes !== []) {
            return $this->ponderar($partes);
        }

        if ($simples === []) {
            return null;
        }

        return $this->aplicar(array_sum($simples) / count($simples));
    }

    /**
     * @param  Collection<int, EstablecimientoInsumoActividad>  $actividades
     * @return array{partes: list<array{valor: float, peso: float}>, simples: list<float>}
     */
    private function partesInsumos(Collection $actividades, int $alumnoId): array
    {
        $partes = [];
        $simples = [];

        foreach ($actividades->groupBy('tipo_insumo_detalle_id') as $grupo) {
            $notas = $this->notasIngresadas($grupo, $alumnoId);

            if ($notas->isEmpty()) {
                continue;
            }

            $promedio = $notas->sum() / $notas->count();
            $simples[] = $promedio;
            /** @var EstablecimientoInsumoActividad $primera */
            $primera = $grupo->first();
            $peso = (float) ($primera->detalle?->porcentaje ?? 0);

            if ($peso > 0.009) {
                $partes[] = ['valor' => $promedio, 'peso' => $peso];
            }
        }

        return compact('partes', 'simples');
    }

    /**
     * @param  list<array{valor: float, peso: float}>  $partes
     */
    private function ponderar(array $partes): ?float
    {
        $peso = array_sum(array_column($partes, 'peso'));

        if ($partes === [] || $peso <= 0.009) {
            return null;
        }

        $suma = 0.0;

        foreach ($partes as $parte) {
            $suma += $parte['valor'] * $parte['peso'];
        }

        return $this->aplicar($suma / $peso);
    }

    /**
     * @param  Collection<int, EstablecimientoCierreActividad>  $cierres
     */
    public function cierreDe(
        Collection $cierres,
        TipoCierreEvaluacion $tipo,
        int $alumnoId,
        ?int $cicloId = null,
    ): ?float {
        $actividad = $cierres->first(function (EstablecimientoCierreActividad $cierre) use ($tipo, $cicloId): bool {
            if ($cierre->tipo !== $tipo) {
                return false;
            }

            if ($tipo->esFinal() || $cicloId === null) {
                return true;
            }

            return (int) $cierre->establecimiento_periodo_ciclo_id === $cicloId;
        });

        if ($actividad === null) {
            return null;
        }

        return $this->notaNumerica($actividad->calificaciones, $alumnoId);
    }

    /**
     * @param  Collection<int, EstablecimientoInsumoActividad>  $actividades
     * @return Collection<int, float>
     */
    private function notasIngresadas(Collection $actividades, int $alumnoId): Collection
    {
        return $actividades
            ->map(fn (EstablecimientoInsumoActividad $actividad): ?float => $this->notaNumerica($actividad->calificaciones, $alumnoId))
            ->filter(fn (?float $nota): bool => $nota !== null)
            ->values();
    }

    public function notaDe(Collection $calificaciones, int $alumnoId): string
    {
        $calificacion = $calificaciones->first(
            fn (object $fila): bool => (int) $fila->alumno_id === $alumnoId,
        );

        if ($calificacion === null) {
            return '—';
        }

        $notaFinal = method_exists($calificacion, 'mejora')
            ? $calificacion->mejora?->nota_final
            : null;
        $texto = trim((string) ($notaFinal ?? $calificacion->nota));

        return $texto === '' ? '—' : $texto;
    }

    /**
     * @param  Collection<int, EstablecimientoCierreActividad>  $cierres
     * @return array{id: string, encabezado: string, titulo: string, grupos: array{}, actividades: list<array{id: int, nombre: string, nota: string, observacion: string}>}
     */
    private function anclaCierre(
        string $id,
        string $encabezado,
        string $titulo,
        Collection $cierres,
        TipoCierreEvaluacion $tipo,
        int $alumnoId,
        ?int $cicloId = null,
    ): array {
        $actividades = $cierres
            ->filter(function (EstablecimientoCierreActividad $cierre) use ($tipo, $cicloId): bool {
                if ($cierre->tipo !== $tipo) {
                    return false;
                }

                if ($tipo->esFinal() || $cicloId === null) {
                    return true;
                }

                return (int) $cierre->establecimiento_periodo_ciclo_id === $cicloId;
            })
            ->map(fn (EstablecimientoCierreActividad $cierre): array => [
                'id' => (int) $cierre->id,
                'nombre' => $cierre->nombre,
                'nota' => $this->notaDe($cierre->calificaciones, $alumnoId),
                'observacion' => $this->observacionDe($cierre->calificaciones, $alumnoId),
            ])
            ->values()
            ->all();

        return [
            'id' => $id,
            'encabezado' => $encabezado,
            'titulo' => $titulo,
            'grupos' => [],
            'actividades' => $actividades,
        ];
    }

    /**
     * @param  Collection<int, object>  $calificaciones
     */
    private function observacionDe(Collection $calificaciones, int $alumnoId): string
    {
        $calificacion = $calificaciones->first(
            fn (object $fila): bool => (int) $fila->alumno_id === $alumnoId,
        );
        $texto = trim((string) ($calificacion?->observacion ?? ''));

        return $texto;
    }

    private function notaNumerica(Collection $calificaciones, int $alumnoId): ?float
    {
        $texto = $this->notaDe($calificaciones, $alumnoId);

        if ($texto === '—' || ! is_numeric($texto)) {
            return null;
        }

        return (float) $texto;
    }

    public function textoNota(?float $nota): string
    {
        if ($nota === null) {
            return '—';
        }

        return $this->decimales->formatear($nota, $this->establecimiento);
    }

    private function aplicar(?float $valor): ?float
    {
        if ($valor === null) {
            return null;
        }

        return $this->decimales->aplicar($valor, $this->establecimiento);
    }

    private function etiquetaParcial(int $numero): string
    {
        return match ($numero) {
            1 => '1er parcial',
            2 => '2do parcial',
            3 => '3er parcial',
            default => $numero.'º parcial',
        };
    }

    private function porcentaje(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 2, '.', ''), '0'), '.').' %';
    }

    private function etiquetaCiclos(?EsquemaCiclo $esquema): string
    {
        return match ($esquema) {
            EsquemaCiclo::Quimestres => 'Quimestres',
            EsquemaCiclo::Trimestres => 'Trimestres',
            default => 'Ciclos',
        };
    }
}
