<?php

namespace App\Reports;

class HojaInforme
{
    /**
     * @param  list<array<string, mixed>>  $bloques
     * @param  array<string, mixed>  $informe
     * @param  array<string, mixed>  $estudiante
     * @return list<array<string, mixed>>
     */
    public function bloques(array $bloques, array $informe, array $estudiante): array
    {
        $hoja = [];

        foreach ($bloques as $bloque) {
            if (($bloque['visible'] ?? false) !== true) {
                continue;
            }

            if ($bloque['clave'] === 'escala' && $this->ocultaEscala($informe)) {
                continue;
            }

            $pieza = ($bloque['disposicion'] ?? '') === 'tabla'
                ? $this->tabla($bloque, $informe, $estudiante)
                : $this->lineas($bloque, $informe, $estudiante);

            if ($pieza !== null) {
                $hoja[] = $pieza;
            }
        }

        return $hoja;
    }

    /**
     * @param  array<string, mixed>  $informe
     */
    private function ocultaEscala(array $informe): bool
    {
        return ($informe['por_destrezas'] ?? false) === true
            && ($informe['equivale_nota_nacional'] ?? false) !== true;
    }

    /**
     * @param  array<string, mixed>  $bloque
     * @param  array<string, mixed>  $informe
     * @param  array<string, mixed>  $estudiante
     * @return array<string, mixed>|null
     */
    private function lineas(array $bloque, array $informe, array $estudiante): ?array
    {
        $lineas = [];

        foreach ($bloque['campos'] as $campo) {
            if (($campo['visible'] ?? false) !== true) {
                continue;
            }

            $linea = $this->linea($campo, $informe, $estudiante);

            if ($linea !== null) {
                $lineas[] = $linea;
            }
        }

        if ($lineas === []) {
            return null;
        }

        return [
            'clave' => $bloque['clave'],
            'titulo' => $bloque['titulo'],
            'muestra_titulo' => $bloque['muestra_titulo'],
            'disposicion' => $bloque['disposicion'],
            'columnas' => $bloque['columnas'],
            'lineas' => $lineas,
            'tabla' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $campo
     * @param  array<string, mixed>  $informe
     * @param  array<string, mixed>  $estudiante
     * @return array{modo: string, titulo: string, valor: string, firma: bool}|null
     */
    private function linea(array $campo, array $informe, array $estudiante): ?array
    {
        $clave = (string) $campo['clave'];
        $titulo = (string) $campo['titulo'];

        if ($clave === 'logo') {
            $logo = $informe['logo'] ?? null;

            return is_string($logo) && $logo !== ''
                ? ['modo' => 'logo', 'titulo' => '', 'valor' => $logo, 'firma' => false]
                : null;
        }

        if ($clave === 'parrafo') {
            return ['modo' => 'texto', 'titulo' => $this->certificacion($informe, $estudiante), 'valor' => '', 'firma' => false];
        }

        if ($clave === 'promocion') {
            $texto = trim((string) ($estudiante['promocion'] ?? ''));

            return $texto === '' ? null : ['modo' => 'texto', 'titulo' => $texto, 'valor' => '', 'firma' => false];
        }

        if (($campo['firma'] ?? false) === true || in_array($clave, ['ministerio', 'republica', 'titulo'], true)) {
            return ['modo' => 'texto', 'titulo' => $titulo, 'valor' => '', 'firma' => ($campo['firma'] ?? false) === true];
        }

        if ($clave === 'establecimiento') {
            $nombre = trim((string) ($informe['establecimiento'] ?? ''));

            return $nombre === '' ? null : ['modo' => 'texto', 'titulo' => $nombre, 'valor' => '', 'firma' => false];
        }

        if ($clave === 'bandas') {
            $texto = collect($informe['escala'] ?? [])
                ->map(fn (array $banda): string => $banda['rango'].' · '.$banda['etiqueta'])
                ->join(' · ');

            return $texto === '' ? null : ['modo' => 'texto', 'titulo' => $texto, 'valor' => '', 'firma' => false];
        }

        if ($clave === 'base_legal') {
            $texto = trim((string) ($informe['base_legal'] ?? ''));

            return $texto === '' ? null : ['modo' => 'texto', 'titulo' => $texto, 'valor' => '', 'firma' => false];
        }

        $valor = match ($clave) {
            'amie' => (string) ($informe['amie'] ?? ''),
            'periodo' => (string) ($informe['periodo'] ?? ''),
            'ciclo' => (string) ($informe['ciclo'] ?? ''),
            'parcial' => (string) ($informe['parcial'] ?? ''),
            'aula' => (string) ($informe['aula'] ?? ''),
            'nombre' => (string) ($estudiante['nombre'] ?? ''),
            'identificacion' => (string) ($estudiante['identificacion'] ?? ''),
            'promedio' => (string) ($estudiante['promedio'] ?? ''),
            'cualitativa' => (string) ($estudiante['promedio_cualitativa'] ?? ''),
            'faltas' => (string) ($estudiante['asistencia']['faltas'] ?? 0),
            'justificadas' => (string) ($estudiante['asistencia']['justificadas'] ?? 0),
            'atrasos' => (string) ($estudiante['asistencia']['atrasos'] ?? 0),
            'comportamiento' => (string) ($estudiante['comportamiento'] ?? ''),
            'direccion' => (string) ($informe['direccion'] ?? ''),
            'fecha' => (string) ($informe['fecha'] ?? ''),
            default => $campo['modo'] === 'texto' ? $titulo : '',
        };

        if (trim($valor) === '' || $valor === '—') {
            return $campo['modo'] === 'texto'
                ? ['modo' => 'texto', 'titulo' => $titulo, 'valor' => '', 'firma' => false]
                : null;
        }

        if ($campo['modo'] === 'texto') {
            return ['modo' => 'texto', 'titulo' => $valor, 'valor' => '', 'firma' => false];
        }

        return ['modo' => 'etiqueta', 'titulo' => $titulo, 'valor' => $valor, 'firma' => false];
    }

    /**
     * @param  array<string, mixed>  $informe
     * @param  array<string, mixed>  $estudiante
     */
    private function certificacion(array $informe, array $estudiante): string
    {
        $texto = 'El rectorado de esta institución educativa certifica que el/la estudiante '.$estudiante['nombre'];

        if (($estudiante['identificacion'] ?? '') !== '') {
            $texto .= ', con identificación '.$estudiante['identificacion'];
        }

        return $texto.', cursó el '.($informe['grado'] ?? '').', paralelo '.($informe['paralelo'] ?? '').', durante el periodo lectivo '.($informe['periodo'] ?? '').'.';
    }

    /**
     * @param  array<string, mixed>  $bloque
     * @param  array<string, mixed>  $informe
     * @param  array<string, mixed>  $estudiante
     * @return array<string, mixed>|null
     */
    private function tabla(array $bloque, array $informe, array $estudiante): ?array
    {
        $columnas = $this->columnas($bloque, $informe, $estudiante);

        if ($columnas === []) {
            return null;
        }

        $filas = $bloque['clave'] === 'destrezas'
            ? $this->filasDestrezas($columnas, $estudiante)
            : $this->filasCalificaciones($columnas, $estudiante);

        if ($bloque['clave'] === 'destrezas' && $filas === []) {
            return null;
        }

        return [
            'clave' => $bloque['clave'],
            'titulo' => $bloque['titulo'],
            'muestra_titulo' => $bloque['muestra_titulo'],
            'disposicion' => 'tabla',
            'columnas' => 1,
            'lineas' => [],
            'tabla' => [
                'columnas' => $columnas,
                'filas' => $filas,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $bloque
     * @param  array<string, mixed>  $informe
     * @param  array<string, mixed>  $estudiante
     * @return list<array{clave: string, titulo: string}>
     */
    private function columnas(array $bloque, array $informe, array $estudiante): array
    {
        $columnas = [];
        $ciclosInsertados = false;
        $periodos = $estudiante['destrezas'][0]['periodos'] ?? [];

        foreach ($bloque['campos'] as $campo) {
            if (($campo['visible'] ?? false) !== true) {
                continue;
            }

            $clave = (string) $campo['clave'];

            if (in_array($clave, ['quimestre_1', 'quimestre_2'], true)) {
                if ($ciclosInsertados) {
                    continue;
                }

                $ciclosInsertados = true;
                $nombres = $informe['ciclos'] ?? [];

                if ($nombres === []) {
                    $columnas[] = ['clave' => $clave, 'titulo' => (string) $campo['titulo']];
                } else {
                    foreach ($nombres as $indice => $nombre) {
                        $columnas[] = ['clave' => 'ciclo_'.$indice, 'titulo' => (string) $nombre];
                    }
                }

                continue;
            }

            if ($clave === 'periodo' && $periodos !== []) {
                foreach ($periodos as $indice => $periodo) {
                    $columnas[] = ['clave' => 'periodo_'.$indice, 'titulo' => (string) $periodo['nombre']];
                }

                continue;
            }

            if ($clave === 'examen_final' && array_key_exists('muestra_examen_final', $informe) && $informe['muestra_examen_final'] !== true) {
                continue;
            }

            if ($clave === 'proyecto_final' && array_key_exists('muestra_proyecto_final', $informe) && $informe['muestra_proyecto_final'] !== true) {
                continue;
            }

            $columnas[] = ['clave' => $clave, 'titulo' => (string) $campo['titulo']];
        }

        return $columnas;
    }

    /**
     * @param  list<array{clave: string, titulo: string}>  $columnas
     * @param  array<string, mixed>  $estudiante
     * @return list<list<string>>
     */
    private function filasCalificaciones(array $columnas, array $estudiante): array
    {
        $filas = [];

        foreach ($estudiante['asignaturas'] ?? [] as $asignatura) {
            $filas[] = array_map(
                fn (array $columna): string => $this->celdaAsignatura($columna['clave'], $asignatura),
                $columnas,
            );
        }

        return $filas;
    }

    /**
     * @param  list<array{clave: string, titulo: string}>  $columnas
     * @param  array<string, mixed>  $estudiante
     * @return list<list<string>>
     */
    private function filasDestrezas(array $columnas, array $estudiante): array
    {
        $filas = [];

        foreach ($estudiante['destrezas'] ?? [] as $destreza) {
            $filas[] = array_map(
                fn (array $columna): string => $this->celdaDestreza($columna['clave'], $destreza),
                $columnas,
            );
        }

        return $filas;
    }

    /**
     * @param  array<string, mixed>  $fila
     */
    private function celdaAsignatura(string $clave, array $fila): string
    {
        if (str_starts_with($clave, 'ciclo_')) {
            $indice = (int) substr($clave, 6);

            return (string) ($fila['ciclos'][$indice]['nota'] ?? '—');
        }

        return match ($clave) {
            'asignatura' => (string) ($fila['nombre'] ?? '—'),
            'calificacion', 'promedio' => (string) ($fila['nota'] ?? '—'),
            'cualitativa' => (string) ($fila['cualitativa'] ?? '—'),
            'examen_final' => (string) ($fila['examen_final'] ?? '—'),
            'proyecto_final' => (string) ($fila['proyecto_final'] ?? '—'),
            default => '—',
        };
    }

    /**
     * @param  array<string, mixed>  $fila
     */
    private function celdaDestreza(string $clave, array $fila): string
    {
        if (str_starts_with($clave, 'periodo_')) {
            $indice = (int) substr($clave, 8);

            return (string) ($fila['periodos'][$indice]['nota'] ?? '—');
        }

        return match ($clave) {
            'ambito' => (string) ($fila['asignatura'] ?? '—'),
            'destreza' => trim(((string) ($fila['codigo'] ?? '')).'. '.((string) ($fila['descripcion'] ?? ''))),
            'resultado' => (string) ($fila['nota'] ?? '—'),
            default => '—',
        };
    }
}
