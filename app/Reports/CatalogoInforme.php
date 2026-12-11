<?php

namespace App\Reports;

use App\Enums\BaseInforme;

class CatalogoInforme
{
    /**
     * Layout the editor can show. Titles, visibility and order come from the
     * saved design; the grid, the table and the sample values stay on the base report.
     *
     * @param  list<array<string, mixed>>|null  $guardados
     * @return list<array<string, mixed>>
     */
    public function presentar(BaseInforme $base, ?array $guardados): array
    {
        $catalogo = collect($this->definicion($base))->keyBy('clave');

        return array_map(function (array $bloque) use ($catalogo): array {
            /** @var array<string, mixed> $definicion */
            $definicion = $catalogo->get($bloque['clave']);
            $campos = collect($definicion['campos'])->keyBy('clave');

            $bloque['editor'] = $definicion['editor'];
            $bloque['disposicion'] = $definicion['disposicion'];
            $bloque['columnas'] = $definicion['columnas'];
            $bloque['muestra_titulo'] = $definicion['muestra_titulo'];
            $bloque['campos'] = array_map(function (array $campo) use ($campos): array {
                /** @var array<string, mixed> $definicion */
                $definicion = $campos->get($campo['clave']);

                return [
                    ...$campo,
                    'modo' => $definicion['modo'],
                    'ejemplo' => $definicion['ejemplo'],
                    'ejemplo_2' => $definicion['ejemplo_2'],
                    'firma' => $definicion['firma'],
                ];
            }, $bloque['campos']);

            return $bloque;
        }, $this->aplicar($base, $guardados ?? []));
    }

    /**
     * Keeps only fields that belong to the base report, in the order the administrator chose.
     *
     * @param  list<array<string, mixed>>  $enviados
     * @return list<array{clave: string, titulo: string, visible: bool, campos: list<array{clave: string, titulo: string, visible: bool}>}>
     */
    public function aplicar(BaseInforme $base, array $enviados): array
    {
        $catalogo = collect($this->definicion($base))->keyBy('clave');
        $porClave = collect($enviados)
            ->filter(fn (mixed $bloque): bool => is_array($bloque))
            ->keyBy(fn (array $bloque): string => (string) ($bloque['clave'] ?? ''));

        $claves = collect($enviados)
            ->map(fn (mixed $bloque): string => is_array($bloque) ? (string) ($bloque['clave'] ?? '') : '')
            ->merge($catalogo->keys())
            ->filter(fn (string $clave): bool => $catalogo->has($clave))
            ->unique()
            ->values();

        return $claves->map(function (string $clave) use ($catalogo, $porClave): array {
            /** @var array<string, mixed> $definicion */
            $definicion = $catalogo->get($clave);
            /** @var array<string, mixed> $enviado */
            $enviado = $porClave->get($clave, []);
            $camposCatalogo = collect($definicion['campos'])->keyBy('clave');
            $camposEnviados = collect(is_array($enviado['campos'] ?? null) ? $enviado['campos'] : [])
                ->filter(fn (mixed $campo): bool => is_array($campo))
                ->keyBy(fn (array $campo): string => (string) ($campo['clave'] ?? ''));

            $clavesCampos = collect(is_array($enviado['campos'] ?? null) ? $enviado['campos'] : [])
                ->map(fn (mixed $campo): string => is_array($campo) ? (string) ($campo['clave'] ?? '') : '')
                ->merge($camposCatalogo->keys())
                ->filter(fn (string $claveCampo): bool => $camposCatalogo->has($claveCampo))
                ->unique()
                ->values();

            return [
                'clave' => $clave,
                'titulo' => $this->texto($enviado['titulo'] ?? null, (string) $definicion['titulo']),
                'visible' => array_key_exists('visible', $enviado) ? (bool) $enviado['visible'] : true,
                'campos' => $clavesCampos->map(function (string $claveCampo) use ($camposCatalogo, $camposEnviados): array {
                    /** @var array<string, mixed> $definicion */
                    $definicion = $camposCatalogo->get($claveCampo);
                    /** @var array<string, mixed> $enviado */
                    $enviado = $camposEnviados->get($claveCampo, []);

                    return [
                        'clave' => $claveCampo,
                        'titulo' => $this->texto($enviado['titulo'] ?? null, (string) $definicion['titulo']),
                        'visible' => array_key_exists('visible', $enviado) ? (bool) $enviado['visible'] : true,
                    ];
                })->all(),
            ];
        })->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function definicion(BaseInforme $base): array
    {
        return match ($base) {
            BaseInforme::LibretaParcial => $this->aprendizaje('Libreta parcial', true),
            BaseInforme::LibretaQuimestral => $this->aprendizaje('Libreta quimestral', false),
            BaseInforme::CertificadoPromocion => $this->certificado(),
            BaseInforme::LibretaFinal => $this->libretaFinal(),
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function aprendizaje(string $titulo, bool $parcial): array
    {
        $campos = [
            $this->campo('logo', 'Logo', '', 'logo'),
            $this->campo('ministerio', 'Ministerio de Educación', '', 'texto'),
            $this->campo('establecimiento', 'Unidad Educativa Central', '', 'texto'),
            $this->campo('amie', 'Código AMIE', '17H00001'),
            $this->campo('titulo', $titulo, '', 'texto'),
            $this->campo('periodo', 'Periodo', '2026-2027'),
            $this->campo('ciclo', 'Quimestre', 'Primer quimestre'),
        ];

        if ($parcial) {
            $campos[] = $this->campo('parcial', 'Parcial', '1er parcial');
        }

        $campos[] = $this->campo('aula', 'Aula', 'Octavo EGB A');

        return [
            $this->bloque('encabezado', 'Encabezado', 'Encabezado', $campos, 'lista', 1, false),
            $this->estudiante(),
            $this->bloque('calificaciones', 'Calificaciones', 'Calificaciones', [
                $this->columna('asignatura', 'Asignatura', 'Matemática', 'Lengua y Literatura'),
                $this->columna('calificacion', 'Calificación', '9,25', '8,70'),
                $this->columna('cualitativa', 'Equivalencia cualitativa', 'DAR', 'AAR'),
            ], 'tabla', 1, false),
            $this->promedio(),
            $this->destrezas(),
            $this->seguimiento(),
            $this->escala('El informe parcial promedia los insumos de ese parcial. El informe quimestral aplica los pesos de insumos, examen y proyecto.'),
            $this->firmas(3),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function libretaFinal(): array
    {
        return [
            $this->bloque('encabezado', 'Encabezado', 'Encabezado', [
                $this->campo('logo', 'Logo', '', 'logo'),
                $this->campo('ministerio', 'Ministerio de Educación', '', 'texto'),
                $this->campo('establecimiento', 'Unidad Educativa Central', '', 'texto'),
                $this->campo('amie', 'Código AMIE', '17H00001'),
                $this->campo('titulo', 'Libreta final', '', 'texto'),
                $this->campo('periodo', 'Periodo', '2026-2027'),
                $this->campo('aula', 'Aula', 'Octavo EGB A'),
            ], 'lista', 1, false),
            $this->estudiante(),
            $this->bloque('calificaciones', 'Calificaciones', 'Calificaciones', [
                $this->columna('asignatura', 'Asignatura', 'Matemática', 'Lengua y Literatura'),
                $this->columna('quimestre_1', 'Primer quimestre', '9,40', '8,10'),
                $this->columna('quimestre_2', 'Segundo quimestre', '9,10', '8,90'),
                $this->columna('examen_final', 'Examen final', '9,00', '8,50'),
                $this->columna('proyecto_final', 'Proyecto final', '9,50', '—'),
                $this->columna('promedio', 'Promedio anual', '9,20', '8,60'),
                $this->columna('cualitativa', 'Equivalencia cualitativa', 'DAR', 'AAR'),
            ], 'tabla', 1, false),
            $this->promedio(),
            $this->destrezas(),
            $this->seguimiento(),
            $this->escala('El promedio anual pondera los quimestres y, si aplica, el examen o proyecto final.'),
            $this->firmas(3),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function certificado(): array
    {
        return [
            $this->bloque('encabezado', 'Encabezado', 'Encabezado', [
                $this->campo('logo', 'Logo', '', 'logo'),
                $this->campo('republica', 'República del Ecuador', '', 'texto'),
                $this->campo('ministerio', 'Ministerio de Educación', '', 'texto'),
                $this->campo('establecimiento', 'Unidad Educativa Central', '', 'texto'),
                $this->campo('amie', 'Código AMIE', '17H00001'),
                $this->campo('titulo', 'Certificado de promoción', '', 'texto'),
            ], 'lista', 1, false),
            $this->estudiante(),
            $this->bloque('certificacion', 'Certificación', 'Certificación', [
                $this->campo('parrafo', 'El rectorado de esta institución educativa certifica que el/la estudiante cursó el grado durante el periodo lectivo.', '', 'texto'),
                $this->campo('promocion', 'Es promovido/a al siguiente grado.', '', 'texto'),
            ], 'lista', 1, false),
            $this->bloque('calificaciones', 'Calificaciones', 'Calificaciones', [
                $this->columna('asignatura', 'Asignatura', 'Matemática', 'Lengua y Literatura'),
                $this->columna('promedio', 'Promedio anual', '9,20', '8,60'),
                $this->columna('cualitativa', 'Equivalencia cualitativa', 'DAR', 'AAR'),
            ], 'tabla', 1, false),
            $this->promedio(),
            $this->destrezas(),
            $this->escala('La promoción exige un promedio anual de al menos 7,00 en cada asignatura cuantitativa.'),
            $this->bloque('lugar', 'Lugar y fecha', 'Lugar y fecha', [
                $this->campo('direccion', 'Lugar', 'Quito'),
                $this->campo('fecha', 'Fecha', '11/12/2026'),
            ], 'lista', 1, false),
            $this->firmas(2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function estudiante(): array
    {
        return $this->bloque('estudiante', 'Datos del estudiante', 'Estudiante', [
            $this->campo('nombre', 'Estudiante', 'García Pérez Ana'),
            $this->campo('identificacion', 'Identificación', '1750000001'),
        ], 'grid', 2, false);
    }

    /**
     * @return array<string, mixed>
     */
    private function promedio(): array
    {
        return $this->bloque('promedio', 'Promedio general', 'Promedio general', [
            $this->campo('promedio', 'Promedio general', '9,05'),
            $this->campo('cualitativa', 'Equivalencia', 'DAR'),
        ], 'grid', 2, false);
    }

    /**
     * @return array<string, mixed>
     */
    private function destrezas(): array
    {
        return $this->bloque('destrezas', 'Destrezas', 'Destrezas', [
            $this->columna('ambito', 'Asignatura', 'Matemática', 'Lengua y Literatura'),
            $this->columna('destreza', 'Destreza', 'Resuelve problemas de suma', 'Lee en voz alta'),
            $this->columna('periodo', 'Periodo', 'AAR', 'DAR'),
            $this->columna('resultado', 'Resultado', 'AAR', 'DAR'),
        ], 'tabla', 1, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function seguimiento(): array
    {
        return $this->bloque('seguimiento', 'Asistencia y comportamiento', 'Seguimiento', [
            $this->campo('faltas', 'Faltas injustificadas', '2'),
            $this->campo('justificadas', 'Faltas justificadas', '1'),
            $this->campo('atrasos', 'Atrasos', '0'),
            $this->campo('comportamiento', 'Comportamiento', 'A'),
        ], 'grid', 2, false);
    }

    /**
     * @return array<string, mixed>
     */
    private function escala(string $baseLegal): array
    {
        return $this->bloque('escala', 'Escala', 'Escala', [
            $this->campo('titulo', 'Escala de calificaciones (Art. 194)', '', 'texto'),
            $this->campo('bandas', '9,00-10,00 DAR · 7,00-8,99 AAR · 4,01-6,99 PAAR · 0,00-4,00 NAAR', '', 'texto'),
            $this->campo('base_legal', $baseLegal, '', 'texto'),
        ], 'lista', 1, false);
    }

    /**
     * @return array<string, mixed>
     */
    private function firmas(int $columnas): array
    {
        $campos = [
            $this->firma('secretaria', 'Secretaría'),
            $this->firma('rector', 'Rector / a'),
        ];

        if ($columnas === 3) {
            $campos[] = $this->firma('representante', 'Representante legal');
        }

        return $this->bloque('firmas', 'Firmas', 'Firmas', $campos, 'grid', $columnas, false);
    }

    /**
     * @param  list<array<string, mixed>>  $campos
     * @return array<string, mixed>
     */
    private function bloque(
        string $clave,
        string $editor,
        string $titulo,
        array $campos,
        string $disposicion,
        int $columnas,
        bool $muestraTitulo,
    ): array {
        return [
            'clave' => $clave,
            'editor' => $editor,
            'titulo' => $titulo,
            'visible' => true,
            'disposicion' => $disposicion,
            'columnas' => $columnas,
            'muestra_titulo' => $muestraTitulo,
            'campos' => $campos,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function campo(string $clave, string $titulo, string $ejemplo, string $modo = 'etiqueta'): array
    {
        return [
            'clave' => $clave,
            'titulo' => $titulo,
            'visible' => true,
            'modo' => $modo,
            'ejemplo' => $ejemplo,
            'ejemplo_2' => null,
            'firma' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function columna(string $clave, string $titulo, string $ejemplo, ?string $ejemplo2): array
    {
        return [
            ...$this->campo($clave, $titulo, $ejemplo, 'columna'),
            'ejemplo_2' => $ejemplo2,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function firma(string $clave, string $titulo): array
    {
        return [
            ...$this->campo($clave, $titulo, '', 'texto'),
            'firma' => true,
        ];
    }

    private function texto(mixed $enviado, string $predeterminado): string
    {
        $texto = trim((string) ($enviado ?? ''));

        return $texto !== '' ? $texto : $predeterminado;
    }
}
