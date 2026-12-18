<?php

namespace App\Services;

use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoPeriodoCiclo;
use App\Models\User;
use Carbon\Carbon;

class ActaJuntaCurso
{
    public const NOTA_REFUERZO = 7.0;

    public function __construct(private InformeAprendizaje $informe) {}

    /**
     * @return array{
     *     titulo: string,
     *     establecimiento: string,
     *     amie: string,
     *     logo: ?string,
     *     periodo: string,
     *     aula: string,
     *     ciclo: string,
     *     fecha: string,
     *     acuerdos: ?string,
     *     docente: string,
     *     usa_ambitos: bool,
     *     base_legal: string,
     *     resumen: array{total: int, refuerzo: int, continuan: int, sin_calificacion: int, cualitativo: int},
     *     estudiantes: list<array{
     *         nombre: string,
     *         identificacion: string,
     *         promedio: string,
     *         equivalencia: string,
     *         comportamiento: string,
     *         faltas: int,
     *         justificadas: int,
     *         atrasos: int,
     *         recomendacion: string
     *     }>
     * }
     */
    public function generar(
        EstablecimientoAula $aula,
        EstablecimientoPeriodoCiclo $ciclo,
        string $fecha,
        ?string $acuerdos,
        User $docente,
    ): array {
        $informe = $this->informe->generar($aula, $ciclo, null);
        $usaAmbitos = (bool) ($informe['usa_ambitos'] ?? false);
        $resumen = [
            'total' => 0,
            'refuerzo' => 0,
            'continuan' => 0,
            'sin_calificacion' => 0,
            'cualitativo' => 0,
        ];
        $estudiantes = [];

        foreach (is_array($informe['estudiantes'] ?? null) ? $informe['estudiantes'] : [] as $estudiante) {
            if (! is_array($estudiante)) {
                continue;
            }

            $asistencia = is_array($estudiante['asistencia'] ?? null) ? $estudiante['asistencia'] : [];
            $recomendacion = $this->recomendacion($estudiante, $usaAmbitos);
            $resumen['total']++;
            $resumen[$this->claveResumen($recomendacion)]++;
            $estudiantes[] = [
                'nombre' => (string) ($estudiante['nombre'] ?? ''),
                'identificacion' => (string) ($estudiante['identificacion'] ?? ''),
                'promedio' => (string) ($estudiante['promedio'] ?? '—'),
                'equivalencia' => (string) ($estudiante['promedio_cualitativa'] ?? '—'),
                'comportamiento' => (string) ($estudiante['comportamiento'] ?? '—'),
                'faltas' => (int) ($asistencia['faltas'] ?? 0),
                'justificadas' => (int) ($asistencia['justificadas'] ?? 0),
                'atrasos' => (int) ($asistencia['atrasos'] ?? 0),
                'recomendacion' => $recomendacion,
            ];
        }

        return [
            'titulo' => 'Acta de la Junta de Docentes de Grado o Curso',
            'establecimiento' => (string) ($informe['establecimiento'] ?? ''),
            'amie' => (string) ($informe['amie'] ?? ''),
            'logo' => is_string($informe['logo'] ?? null) ? $informe['logo'] : null,
            'periodo' => (string) ($informe['periodo'] ?? ''),
            'aula' => (string) ($informe['aula'] ?? ''),
            'ciclo' => (string) ($informe['ciclo'] ?? ''),
            'fecha' => Carbon::parse($fecha)->format('d/m/Y'),
            'acuerdos' => $acuerdos,
            'docente' => $docente->name,
            'usa_ambitos' => $usaAmbitos,
            'base_legal' => 'Junta de docentes de grado o curso del Reglamento General a la Ley Orgánica de Educación Intercultural. La equivalencia cualitativa es la del Art. 194, o la tabla de equivalencias del establecimiento. Un promedio del ciclo inferior a 7,00 recomienda refuerzo pedagógico. La promoción anual exige al menos 7,00 en cada asignatura cuantitativa (Art. 197). La inasistencia injustificada que supere el 10% de las horas pedagógicas del año lectivo impide la promoción. Las faltas de esta acta corresponden solo al ciclo seleccionado.',
            'resumen' => $resumen,
            'estudiantes' => $estudiantes,
        ];
    }

    /**
     * @param  array<string, mixed>  $acta
     * @return list<array{nombre: string, filas: list<list<string>>}>
     */
    public function hojas(array $acta): array
    {
        $filas = [[
            'Estudiante',
            'Identificación',
            'Promedio',
            'Equivalencia',
            'Comportamiento',
            'Faltas injustificadas',
            'Faltas justificadas',
            'Atrasos',
            'Recomendación',
            'Establecimiento',
            'AMIE',
            'Periodo',
            'Aula',
            'Ciclo',
            'Fecha de la junta',
            'Acuerdos',
        ]];

        foreach (is_array($acta['estudiantes'] ?? null) ? $acta['estudiantes'] : [] as $estudiante) {
            if (! is_array($estudiante)) {
                continue;
            }

            $filas[] = [
                (string) ($estudiante['nombre'] ?? ''),
                (string) ($estudiante['identificacion'] ?? ''),
                (string) ($estudiante['promedio'] ?? ''),
                (string) ($estudiante['equivalencia'] ?? ''),
                (string) ($estudiante['comportamiento'] ?? ''),
                (string) ($estudiante['faltas'] ?? 0),
                (string) ($estudiante['justificadas'] ?? 0),
                (string) ($estudiante['atrasos'] ?? 0),
                (string) ($estudiante['recomendacion'] ?? ''),
                (string) ($acta['establecimiento'] ?? ''),
                (string) ($acta['amie'] ?? ''),
                (string) ($acta['periodo'] ?? ''),
                (string) ($acta['aula'] ?? ''),
                (string) ($acta['ciclo'] ?? ''),
                (string) ($acta['fecha'] ?? ''),
                (string) ($acta['acuerdos'] ?? ''),
            ];
        }

        return [[
            'nombre' => 'Junta',
            'filas' => $filas,
        ]];
    }

    /**
     * @param  array<string, mixed>  $estudiante
     */
    private function recomendacion(array $estudiante, bool $usaAmbitos): string
    {
        if ($usaAmbitos) {
            return 'Seguimiento cualitativo';
        }

        $promedio = $this->numero($estudiante['promedio'] ?? null);

        if ($promedio === null) {
            return 'Sin calificaciones registradas';
        }

        if ($promedio < self::NOTA_REFUERZO) {
            return 'Refuerzo pedagógico';
        }

        return 'Continúa el proceso';
    }

    private function numero(mixed $texto): ?float
    {
        if (! is_string($texto)) {
            return null;
        }

        $normalizado = str_replace(',', '.', trim($texto));

        if ($normalizado === '' || $normalizado === '—' || ! is_numeric($normalizado)) {
            return null;
        }

        return (float) $normalizado;
    }

    private function claveResumen(string $recomendacion): string
    {
        return match ($recomendacion) {
            'Refuerzo pedagógico' => 'refuerzo',
            'Continúa el proceso' => 'continuan',
            'Seguimiento cualitativo' => 'cualitativo',
            default => 'sin_calificacion',
        };
    }
}
