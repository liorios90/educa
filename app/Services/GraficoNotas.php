<?php

namespace App\Services;

use App\Enums\TipoGraficoNotas;
use Illuminate\Support\Collection;

class GraficoNotas
{
    /**
     * @var list<string>
     */
    private const COLORES = [
        '#4f46e5',
        '#0891b2',
        '#059669',
        '#d97706',
        '#7c3aed',
        '#db2777',
        '#0f766e',
        '#2563eb',
        '#9333ea',
        '#ca8a04',
    ];

    public function __construct(private GraficoNotasBarras $barras) {}

    /**
     * @param  Collection<int, array{estudiante: string, nota: float|null, etiqueta: string, porcentaje: float, bajoMinimo: bool}>  $puntos
     * @return array<string, mixed>
     */
    public function dibujar(TipoGraficoNotas $tipo, Collection $puntos, float $notaMaxima, float $notaMinima): array
    {
        $grafico = match ($tipo) {
            TipoGraficoNotas::Barras => $this->barras->dibujar($puntos, $notaMaxima, $notaMinima),
            TipoGraficoNotas::Horizontales => $this->horizontales($puntos, $notaMaxima, $notaMinima),
            TipoGraficoNotas::Pastel => $this->circular($puntos, false),
            TipoGraficoNotas::Dona => $this->circular($puntos, true),
            TipoGraficoNotas::Piramide => $this->piramide($puntos, $notaMaxima, $notaMinima),
            TipoGraficoNotas::Lineas => $this->lineas($puntos, $notaMaxima, $notaMinima),
        };

        return [
            'tipo' => $tipo,
            'titulo' => $tipo->titulo(),
            ...$grafico,
        ];
    }

    /**
     * @param  Collection<int, array{estudiante: string, nota: float|null, etiqueta: string, porcentaje: float, bajoMinimo: bool}>  $puntos
     * @return array<string, mixed>
     */
    private function horizontales(Collection $puntos, float $notaMaxima, float $notaMinima): array
    {
        $filas = $puntos->values();
        $margenNombre = 210.0;
        $margenDerecho = 64.0;
        $margenSuperior = 24.0;
        $altoFila = 36.0;
        $plotAncho = 460.0;
        $ancho = (int) round($margenNombre + $plotAncho + $margenDerecho);
        $alto = (int) round($margenSuperior + max(1, $filas->count()) * $altoFila + 16);
        $maxima = $notaMaxima > 0 ? $notaMaxima : 10.0;
        $origen = $margenNombre;
        $lineaMinimaX = round($origen + (($notaMinima / $maxima) * $plotAncho), 2);

        $barras = $filas->map(function (array $punto, int $indice) use ($origen, $plotAncho, $margenSuperior, $altoFila): array {
            $anchoBarra = ($punto['porcentaje'] / 100) * $plotAncho;
            $y = $margenSuperior + ($indice * $altoFila) + 6;

            return [
                ...$punto,
                'nombre' => $this->nombreCorto($punto['estudiante']),
                'x' => $origen,
                'y' => round($y, 2),
                'ancho' => round($anchoBarra, 2),
                'alto' => 18.0,
                'color' => $punto['bajoMinimo'] ? '#dc2626' : '#4f46e5',
            ];
        });

        return [
            'ancho' => $ancho,
            'alto' => $alto,
            'lineaMinimaX' => $lineaMinimaX,
            'baseY' => $alto - 8,
            'barras' => $barras,
        ];
    }

    /**
     * @param  Collection<int, array{estudiante: string, nota: float|null, etiqueta: string, porcentaje: float, bajoMinimo: bool}>  $puntos
     * @return array<string, mixed>
     */
    private function circular(Collection $puntos, bool $dona): array
    {
        $conNota = $puntos
            ->filter(fn (array $punto): bool => ($punto['nota'] ?? null) !== null && $punto['porcentaje'] > 0)
            ->values();
        $total = (float) $conNota->sum('porcentaje');
        $cx = 180.0;
        $cy = 170.0;
        $radio = 120.0;
        $radioInterno = $dona ? 68.0 : 0.0;
        $angulo = -M_PI / 2;
        $porciones = [];

        if ($total > 0 && $conNota->count() === 1) {
            $punto = $conNota->first();
            $porciones[] = [
                ...$punto,
                'color' => self::COLORES[0],
                'circulo' => true,
                'cx' => $cx,
                'cy' => $cy,
                'radio' => $radio,
                'radioInterno' => $radioInterno,
                'd' => '',
            ];
        } elseif ($total > 0) {
            foreach ($conNota as $indice => $punto) {
                $avance = ($punto['porcentaje'] / $total) * (M_PI * 2);
                $fin = $angulo + $avance;
                $porciones[] = [
                    ...$punto,
                    'color' => self::COLORES[$indice % count(self::COLORES)],
                    'circulo' => false,
                    'cx' => $cx,
                    'cy' => $cy,
                    'radio' => $radio,
                    'radioInterno' => $radioInterno,
                    'd' => $this->porcion($cx, $cy, $radio, $radioInterno, $angulo, $fin),
                ];
                $angulo = $fin;
            }
        }

        $colores = [];

        foreach ($porciones as $porcion) {
            $colores[$porcion['estudiante'].'|'.$porcion['etiqueta']] = $porcion['color'];
        }

        return [
            'ancho' => 760,
            'alto' => (int) max(360, 48 + ($puntos->count() * 22)),
            'porciones' => $porciones,
            'leyenda' => $puntos->values()->map(function (array $punto, int $indice) use ($colores): array {
                return [
                    ...$punto,
                    'color' => $colores[$punto['estudiante'].'|'.$punto['etiqueta']] ?? '#cbd5e1',
                    'y' => 36 + ($indice * 22),
                ];
            })->all(),
        ];
    }

    /**
     * @param  Collection<int, array{estudiante: string, nota: float|null, etiqueta: string, porcentaje: float, bajoMinimo: bool}>  $puntos
     * @return array<string, mixed>
     */
    private function piramide(Collection $puntos, float $notaMaxima, float $notaMinima): array
    {
        $filas = $puntos
            ->sortBy([
                ['porcentaje', 'asc'],
                ['estudiante', 'asc'],
            ])
            ->values();
        $margenSuperior = 28.0;
        $altoFila = 34.0;
        $ancho = 860;
        $centro = 520.0;
        $mediaMaxima = 220.0;
        $maxima = $notaMaxima > 0 ? $notaMaxima : 10.0;
        $mediaMinima = ($notaMinima / $maxima) * $mediaMaxima;
        $alto = (int) round($margenSuperior + max(1, $filas->count()) * $altoFila + 20);

        $barras = $filas->map(function (array $punto, int $indice) use ($centro, $mediaMaxima, $margenSuperior, $altoFila): array {
            $media = ($punto['porcentaje'] / 100) * $mediaMaxima;
            $y = $margenSuperior + ($indice * $altoFila);

            return [
                ...$punto,
                'nombre' => $this->nombreCorto($punto['estudiante']),
                'x' => round($centro - $media, 2),
                'y' => round($y, 2),
                'ancho' => round($media * 2, 2),
                'alto' => 22.0,
                'color' => $punto['bajoMinimo'] ? '#dc2626' : '#4f46e5',
            ];
        });

        return [
            'ancho' => $ancho,
            'alto' => $alto,
            'minimoIzquierda' => round($centro - $mediaMinima, 2),
            'minimoDerecha' => round($centro + $mediaMinima, 2),
            'barras' => $barras,
        ];
    }

    /**
     * @param  Collection<int, array{estudiante: string, nota: float|null, etiqueta: string, porcentaje: float, bajoMinimo: bool}>  $puntos
     * @return array<string, mixed>
     */
    private function lineas(Collection $puntos, float $notaMaxima, float $notaMinima): array
    {
        $filas = $puntos->values();
        $cantidad = max(1, $filas->count());
        $margenIzquierdo = 48.0;
        $margenDerecho = 24.0;
        $margenSuperior = 28.0;
        $margenInferior = 120.0;
        $alto = 440;
        $plotAlto = $alto - $margenSuperior - $margenInferior;
        $plotAncho = max(840.0, $cantidad * 56.0);
        $paso = $plotAncho / $cantidad;
        $ancho = (int) round($margenIzquierdo + $plotAncho + $margenDerecho);
        $maxima = $notaMaxima > 0 ? $notaMaxima : 10.0;
        $baseY = $margenSuperior + $plotAlto;
        $lineaMinimaY = round($baseY - (($notaMinima / $maxima) * $plotAlto), 2);
        $marcas = [];
        $tramo = [];
        $trazos = [];

        foreach ($filas as $indice => $punto) {
            $x = round($margenIzquierdo + ($indice * $paso) + ($paso / 2), 2);
            $altura = ($punto['porcentaje'] / 100) * $plotAlto;
            $y = round($baseY - $altura, 2);
            $marca = [
                ...$punto,
                'x' => $x,
                'y' => $y,
                'color' => $punto['nota'] === null ? '#94a3b8' : ($punto['bajoMinimo'] ? '#dc2626' : '#4f46e5'),
            ];
            $marcas[] = $marca;

            if ($punto['nota'] === null) {
                if (count($tramo) > 1) {
                    $trazos[] = implode(' ', $tramo);
                }
                $tramo = [];

                continue;
            }

            $tramo[] = $x.','.$y;
        }

        if (count($tramo) > 1) {
            $trazos[] = implode(' ', $tramo);
        }

        return [
            'ancho' => $ancho,
            'alto' => $alto,
            'baseY' => $baseY,
            'lineaMinimaY' => $lineaMinimaY,
            'ticks' => [
                ['etiqueta' => number_format($maxima, 0, '.', ''), 'y' => $margenSuperior],
                ['etiqueta' => number_format($notaMinima, 0, '.', ''), 'y' => $lineaMinimaY],
                ['etiqueta' => '0', 'y' => $baseY],
            ],
            'trazos' => $trazos,
            'marcas' => $marcas,
        ];
    }

    private function porcion(float $cx, float $cy, float $radio, float $radioInterno, float $inicio, float $fin): string
    {
        $grande = ($fin - $inicio) > M_PI ? 1 : 0;
        $x1 = $cx + (cos($inicio) * $radio);
        $y1 = $cy + (sin($inicio) * $radio);
        $x2 = $cx + (cos($fin) * $radio);
        $y2 = $cy + (sin($fin) * $radio);

        if ($radioInterno <= 0) {
            return sprintf(
                'M %.2f %.2f L %.2f %.2f A %.2f %.2f 0 %d 1 %.2f %.2f Z',
                $cx,
                $cy,
                $x1,
                $y1,
                $radio,
                $radio,
                $grande,
                $x2,
                $y2,
            );
        }

        $ix1 = $cx + (cos($fin) * $radioInterno);
        $iy1 = $cy + (sin($fin) * $radioInterno);
        $ix2 = $cx + (cos($inicio) * $radioInterno);
        $iy2 = $cy + (sin($inicio) * $radioInterno);

        return sprintf(
            'M %.2f %.2f A %.2f %.2f 0 %d 1 %.2f %.2f L %.2f %.2f A %.2f %.2f 0 %d 0 %.2f %.2f Z',
            $x1,
            $y1,
            $radio,
            $radio,
            $grande,
            $x2,
            $y2,
            $ix1,
            $iy1,
            $radioInterno,
            $radioInterno,
            $grande,
            $ix2,
            $iy2,
        );
    }

    private function nombreCorto(string $nombre): string
    {
        if (mb_strlen($nombre) <= 28) {
            return $nombre;
        }

        return mb_substr($nombre, 0, 27).'…';
    }
}
