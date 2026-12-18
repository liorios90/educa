<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class LibretaExcel
{
    /**
     * @param  array<string, mixed>  $informe
     */
    public function descargar(array $informe): BinaryFileResponse
    {
        $nombre = Str::slug((string) ($informe['titulo'] ?? 'libreta'));
        $nombre = ($nombre !== '' ? $nombre : 'libreta').'.xlsx';
        $ruta = $this->escribir($this->hojas($informe));

        return $this->respuesta($ruta, $nombre);
    }

    /**
     * @param  list<array{nombre: string, filas: list<list<string>>}>  $hojas
     */
    public function descargarHojas(string $nombre, array $hojas): BinaryFileResponse
    {
        $archivo = Str::slug($nombre);
        $archivo = ($archivo !== '' ? $archivo : 'reporte').'.xlsx';

        return $this->respuesta($this->escribir($hojas), $archivo);
    }

    private function respuesta(string $ruta, string $nombre): BinaryFileResponse
    {
        return response()
            ->download($ruta, $nombre, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string, mixed>  $informe
     * @return list<array{nombre: string, filas: list<list<string>>}>
     */
    private function hojas(array $informe): array
    {
        $hojas = [[
            'nombre' => 'Calificaciones',
            'filas' => ($informe['tipo'] ?? '') === 'certificado'
                ? $this->certificado($informe)
                : $this->calificaciones($informe),
        ]];
        $destrezas = $this->destrezas($informe);

        if (count($destrezas) > 1) {
            $hojas[] = [
                'nombre' => 'Destrezas',
                'filas' => $destrezas,
            ];
        }

        return $hojas;
    }

    /**
     * @param  array<string, mixed>  $informe
     * @return list<list<string>>
     */
    private function calificaciones(array $informe): array
    {
        $esFinal = ($informe['tipo'] ?? '') === 'final';
        $ciclos = array_values(array_map(strval(...), $informe['ciclos'] ?? []));
        $muestraExamen = (bool) ($informe['muestra_examen_final'] ?? false);
        $muestraProyecto = (bool) ($informe['muestra_proyecto_final'] ?? false);
        $encabezado = [
            'Informe',
            'Periodo',
            'Aula',
            'Ciclo',
            'Parcial',
            'Estudiante',
            'Identificación',
            'Asignatura',
        ];

        if ($esFinal) {
            array_push($encabezado, ...$ciclos);

            if ($muestraExamen) {
                $encabezado[] = 'Examen final';
            }

            if ($muestraProyecto) {
                $encabezado[] = 'Proyecto final';
            }

            $encabezado[] = 'Promedio anual';
        } else {
            $encabezado[] = 'Calificación';
        }

        array_push(
            $encabezado,
            'Equivalencia cualitativa',
            'Promedio general',
            'Equivalencia del promedio',
            'Faltas injustificadas',
            'Faltas justificadas',
            'Atrasos',
            'Comportamiento',
        );

        $filas = [$encabezado];
        $estudiantes = is_array($informe['estudiantes'] ?? null) ? $informe['estudiantes'] : [];

        foreach ($estudiantes as $estudiante) {
            if (! is_array($estudiante)) {
                continue;
            }

            $asignaturas = is_array($estudiante['asignaturas'] ?? null) ? $estudiante['asignaturas'] : [];

            foreach ($asignaturas as $asignatura) {
                if (! is_array($asignatura)) {
                    continue;
                }

                $fila = [
                    (string) ($informe['titulo'] ?? ''),
                    (string) ($informe['periodo'] ?? ''),
                    (string) ($informe['aula'] ?? ''),
                    (string) ($informe['ciclo'] ?? ''),
                    (string) ($informe['parcial'] ?? ''),
                    (string) ($estudiante['nombre'] ?? ''),
                    (string) ($estudiante['identificacion'] ?? ''),
                    (string) ($asignatura['nombre'] ?? ''),
                ];

                if ($esFinal) {
                    $notasCiclo = collect(is_array($asignatura['ciclos'] ?? null) ? $asignatura['ciclos'] : [])
                        ->filter(fn (mixed $ciclo): bool => is_array($ciclo))
                        ->mapWithKeys(fn (array $ciclo): array => [(string) ($ciclo['nombre'] ?? '') => (string) ($ciclo['nota'] ?? '')]);

                    foreach ($ciclos as $ciclo) {
                        $fila[] = (string) ($notasCiclo[$ciclo] ?? '—');
                    }

                    if ($muestraExamen) {
                        $fila[] = (string) ($asignatura['examen_final'] ?? '—');
                    }

                    if ($muestraProyecto) {
                        $fila[] = (string) ($asignatura['proyecto_final'] ?? '—');
                    }
                }

                $asistencia = is_array($estudiante['asistencia'] ?? null) ? $estudiante['asistencia'] : [];

                array_push(
                    $fila,
                    (string) ($asignatura['nota'] ?? ''),
                    (string) ($asignatura['cualitativa'] ?? ''),
                    (string) ($estudiante['promedio'] ?? ''),
                    (string) ($estudiante['promedio_cualitativa'] ?? ''),
                    (string) ($asistencia['faltas'] ?? 0),
                    (string) ($asistencia['justificadas'] ?? 0),
                    (string) ($asistencia['atrasos'] ?? 0),
                    (string) ($estudiante['comportamiento'] ?? ''),
                );
                $filas[] = $fila;
            }
        }

        return $filas;
    }

    /**
     * @param  array<string, mixed>  $informe
     * @return list<list<string>>
     */
    private function certificado(array $informe): array
    {
        $filas = [[
            'Informe',
            'Periodo',
            'Aula',
            'Grado',
            'Paralelo',
            'Estudiante',
            'Identificación',
            'Asignatura',
            'Promedio anual',
            'Equivalencia cualitativa',
            'Promedio general',
            'Equivalencia del promedio',
            'Promoción',
        ]];
        $estudiantes = is_array($informe['estudiantes'] ?? null) ? $informe['estudiantes'] : [];

        foreach ($estudiantes as $estudiante) {
            if (! is_array($estudiante)) {
                continue;
            }

            foreach (is_array($estudiante['asignaturas'] ?? null) ? $estudiante['asignaturas'] : [] as $asignatura) {
                if (! is_array($asignatura)) {
                    continue;
                }

                $filas[] = [
                    (string) ($informe['titulo'] ?? ''),
                    (string) ($informe['periodo'] ?? ''),
                    (string) ($informe['aula'] ?? ''),
                    (string) ($informe['grado'] ?? ''),
                    (string) ($informe['paralelo'] ?? ''),
                    (string) ($estudiante['nombre'] ?? ''),
                    (string) ($estudiante['identificacion'] ?? ''),
                    (string) ($asignatura['nombre'] ?? ''),
                    (string) ($asignatura['nota'] ?? ''),
                    (string) ($asignatura['cualitativa'] ?? ''),
                    (string) ($estudiante['promedio'] ?? ''),
                    (string) ($estudiante['promedio_cualitativa'] ?? ''),
                    (string) ($estudiante['promocion'] ?? ''),
                ];
            }
        }

        return $filas;
    }

    /**
     * @param  array<string, mixed>  $informe
     * @return list<list<string>>
     */
    private function destrezas(array $informe): array
    {
        $periodos = [];
        $estudiantes = is_array($informe['estudiantes'] ?? null) ? $informe['estudiantes'] : [];

        foreach ($estudiantes as $estudiante) {
            if (! is_array($estudiante)) {
                continue;
            }

            foreach (is_array($estudiante['destrezas'] ?? null) ? $estudiante['destrezas'] : [] as $destreza) {
                if (! is_array($destreza)) {
                    continue;
                }

                foreach (is_array($destreza['periodos'] ?? null) ? $destreza['periodos'] : [] as $periodo) {
                    if (is_array($periodo)) {
                        $periodos[(string) ($periodo['nombre'] ?? '')] = true;
                    }
                }
            }
        }

        $nombres = array_keys($periodos);
        $encabezado = [
            'Estudiante',
            'Identificación',
            (bool) ($informe['usa_ambitos'] ?? false) ? 'Ámbito' : 'Asignatura',
            'Código',
            'Destreza',
            ...$nombres,
            (bool) ($informe['usa_ambitos'] ?? false) ? 'Último registro' : 'Resultado',
        ];
        $filas = [$encabezado];

        foreach ($estudiantes as $estudiante) {
            if (! is_array($estudiante)) {
                continue;
            }

            foreach (is_array($estudiante['destrezas'] ?? null) ? $estudiante['destrezas'] : [] as $destreza) {
                if (! is_array($destreza)) {
                    continue;
                }

                $notas = collect(is_array($destreza['periodos'] ?? null) ? $destreza['periodos'] : [])
                    ->filter(fn (mixed $periodo): bool => is_array($periodo))
                    ->mapWithKeys(fn (array $periodo): array => [(string) ($periodo['nombre'] ?? '') => (string) ($periodo['nota'] ?? '')]);
                $fila = [
                    (string) ($estudiante['nombre'] ?? ''),
                    (string) ($estudiante['identificacion'] ?? ''),
                    (string) ($destreza['asignatura'] ?? ''),
                    (string) ($destreza['codigo'] ?? ''),
                    (string) ($destreza['descripcion'] ?? ''),
                ];

                foreach ($nombres as $nombre) {
                    $fila[] = (string) ($notas[$nombre] ?? '');
                }

                $fila[] = (string) ($destreza['nota'] ?? '');
                $filas[] = $fila;
            }
        }

        return $filas;
    }

    /**
     * @param  list<array{nombre: string, filas: list<list<string>>}>  $hojas
     */
    private function escribir(array $hojas): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('No se puede crear el archivo Excel.');
        }

        $ruta = tempnam(sys_get_temp_dir(), 'libreta');

        if ($ruta === false) {
            throw new RuntimeException('No se puede crear el archivo Excel.');
        }

        unlink($ruta);
        $zip = new ZipArchive;

        if ($zip->open($ruta, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('No se puede crear el archivo Excel.');
        }

        $zip->addFromString('[Content_Types].xml', $this->tipos(count($hojas)));
        $zip->addFromString('_rels/.rels', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>
XML);
        $zip->addFromString('xl/workbook.xml', $this->libro($hojas));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->relaciones(count($hojas)));

        foreach ($hojas as $indice => $hoja) {
            $zip->addFromString('xl/worksheets/sheet'.($indice + 1).'.xml', $this->hoja($hoja['filas']));
        }

        $zip->close();

        return $ruta;
    }

    private function tipos(int $cantidad): string
    {
        $hojas = '';

        for ($indice = 1; $indice <= $cantidad; $indice++) {
            $hojas .= '<Override PartName="/xl/worksheets/sheet'.$indice.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .$hojas
            .'</Types>';
    }

    /**
     * @param  list<array{nombre: string, filas: list<list<string>>}>  $hojas
     */
    private function libro(array $hojas): string
    {
        $lista = '';

        foreach ($hojas as $indice => $hoja) {
            $lista .= '<sheet name="'.$this->xml($hoja['nombre']).'" sheetId="'.($indice + 1).'" r:id="rId'.($indice + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            .$lista
            .'</sheets></workbook>';
    }

    private function relaciones(int $cantidad): string
    {
        $lista = '';

        for ($indice = 1; $indice <= $cantidad; $indice++) {
            $lista .= '<Relationship Id="rId'.$indice.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$indice.'.xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$lista
            .'</Relationships>';
    }

    /**
     * @param  list<list<string>>  $filas
     */
    private function hoja(array $filas): string
    {
        $cuerpo = '';

        foreach ($filas as $indice => $fila) {
            $numero = $indice + 1;
            $celdas = '';

            foreach (array_values($fila) as $columna => $valor) {
                $referencia = $this->columna($columna).$numero;
                $celdas .= '<c r="'.$referencia.'" t="inlineStr"><is><t>'.$this->xml($valor).'</t></is></c>';
            }

            $cuerpo .= '<row r="'.$numero.'">'.$celdas.'</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .$cuerpo
            .'</sheetData></worksheet>';
    }

    private function columna(int $indice): string
    {
        $indice++;
        $letras = '';

        while ($indice > 0) {
            $indice--;
            $letras = chr(65 + ($indice % 26)).$letras;
            $indice = intdiv($indice, 26);
        }

        return $letras;
    }

    private function xml(string $valor): string
    {
        return htmlspecialchars($valor, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
