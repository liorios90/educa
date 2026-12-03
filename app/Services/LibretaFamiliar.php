<?php

namespace App\Services;

use App\Enums\EstadoAsistencia;
use App\Enums\Role;
use App\Models\Alumno;
use App\Models\EstablecimientoAsistencia;
use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoComportamiento;
use App\Models\EstablecimientoMatricula;
use App\Models\EstablecimientoTarea;
use App\Models\Padre;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class LibretaFamiliar
{
    /**
     * @return Collection<int, Alumno>
     */
    public function alumnosDe(User $user): Collection
    {
        $user->loadMissing('persona');
        $persona = $user->persona;

        if ($persona === null) {
            return collect();
        }

        if ($user->hasRole(Role::Alumno)) {
            return Alumno::query()
                ->with('persona')
                ->where('persona_id', $persona->id)
                ->orderBy('id')
                ->get();
        }

        if (! $user->hasRole(Role::Padre)) {
            return collect();
        }

        $padre = Padre::query()->where('persona_id', $persona->id)->first();

        if ($padre === null) {
            return collect();
        }

        return $padre->alumnos()
            ->with('persona')
            ->whereHas('persona', fn ($query) => $query->where('establecimiento_id', $user->establecimiento_id))
            ->join('personas', 'personas.id', '=', 'alumnos.persona_id')
            ->orderBy('personas.apellidos')
            ->orderBy('personas.nombres')
            ->orderBy('alumnos.id')
            ->select('alumnos.*')
            ->get();
    }

    /**
     * @param  Collection<int, Alumno>  $alumnos
     */
    public function seleccionar(Request $request, Collection $alumnos): ?Alumno
    {
        if ($alumnos->isEmpty()) {
            return null;
        }

        $solicitado = $request->filled('alumno_id')
            ? $alumnos->first(fn (Alumno $alumno): bool => (int) $alumno->id === $request->integer('alumno_id'))
            : null;

        abort_if($request->filled('alumno_id') && $solicitado === null, 404);

        if ($request->user()?->hasRole(Role::Alumno)) {
            return $solicitado ?? $alumnos->first();
        }

        if ($alumnos->count() === 1) {
            return $alumnos->first();
        }

        return $solicitado;
    }

    public function matriculaActiva(Alumno $alumno, User $user): ?EstablecimientoMatricula
    {
        return EstablecimientoMatricula::query()
            ->with(['aula.periodo', 'aula.establecimientoGrado.grado', 'periodo'])
            ->where('alumno_id', $alumno->id)
            ->where('establecimiento_id', $user->establecimiento_id)
            ->whereHas('periodo', fn ($query) => $query->activo())
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return Collection<int, array{ciclo: string, asignatura: string, criterio: string, valor: string, observacion: ?string}>
     */
    public function comportamientoDe(Alumno $alumno, EstablecimientoAula $aula): Collection
    {
        return EstablecimientoComportamiento::query()
            ->with(['detalle', 'criterio', 'ciclo', 'asignatura.asignatura', 'asignatura.asignaturaPropia'])
            ->where('alumno_id', $alumno->id)
            ->where('establecimiento_id', $aula->establecimiento_id)
            ->where('establecimiento_aula_id', $aula->id)
            ->get()
            ->sortBy(fn (EstablecimientoComportamiento $registro): string => sprintf(
                '%05d-%s-%010d',
                (int) ($registro->ciclo?->orden ?? 0),
                (string) ($registro->criterio?->codigo ?? ''),
                (int) $registro->id,
            ))
            ->map(fn (EstablecimientoComportamiento $registro): array => [
                'ciclo' => $registro->ciclo?->nombre ?? 'Periodo',
                'asignatura' => $registro->asignatura?->nombre() ?? 'Aula',
                'criterio' => $registro->criterio?->descripcion ?? 'Criterio',
                'valor' => trim(((string) ($registro->detalle?->valor ?? '')).' '.((string) ($registro->detalle?->nombre ?? ''))),
                'observacion' => $registro->observacion,
            ])
            ->values();
    }

    /**
     * @return array{
     *     resumen: array{presentes: int, faltas: int, justificadas: int, atrasos: int},
     *     filas: list<array{fecha: string, estado: string, clave: string, lugar: string, justificacion: ?string}>
     * }
     */
    public function asistenciaDe(Alumno $alumno, EstablecimientoAula $aula): array
    {
        $registros = EstablecimientoAsistencia::query()
            ->with(['asignatura.asignatura', 'asignatura.asignaturaPropia'])
            ->where('alumno_id', $alumno->id)
            ->where('establecimiento_id', $aula->establecimiento_id)
            ->where('establecimiento_aula_id', $aula->id)
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->get();
        $resumen = ['presentes' => 0, 'faltas' => 0, 'justificadas' => 0, 'atrasos' => 0];
        $filas = [];

        foreach ($registros as $registro) {
            match ($registro->estado) {
                EstadoAsistencia::Presente => $resumen['presentes']++,
                EstadoAsistencia::Falta => $resumen['faltas']++,
                EstadoAsistencia::Justificada => $resumen['justificadas']++,
                EstadoAsistencia::Atraso => $resumen['atrasos']++,
            };

            $filas[] = [
                'fecha' => $registro->fecha?->format('d/m/Y') ?? '',
                'estado' => $registro->estado?->etiquetaRegistro() ?? '',
                'clave' => $registro->estado?->value ?? '',
                'lugar' => $registro->asignatura?->nombre() ?? 'Jornada',
                'justificacion' => $registro->justificacion?->label(),
            ];
        }

        return [
            'resumen' => $resumen,
            'filas' => $filas,
        ];
    }

    /**
     * @param  list<int>  $alumnoIds
     * @return Collection<int, EstablecimientoTarea>
     */
    public function tareasQueVencenEstaSemana(User $user, array $alumnoIds): Collection
    {
        if ($alumnoIds === []) {
            return collect();
        }

        [$inicio, $fin] = $this->limitesDeLaSemana();

        return EstablecimientoTarea::query()
            ->with([
                'asignatura.asignatura',
                'asignatura.asignaturaPropia',
                'destinatarios' => fn ($query) => $query->whereIn('alumno_id', $alumnoIds),
            ])
            ->where('establecimiento_id', $user->establecimiento_id)
            ->whereHas('destinatarios', fn ($query) => $query->whereIn('alumno_id', $alumnoIds))
            ->whereDate('fecha_fin', '>=', $inicio)
            ->whereDate('fecha_fin', '<=', $fin)
            ->orderBy('fecha_fin')
            ->orderBy('id')
            ->get();
    }

    public function venceEstaSemana(EstablecimientoTarea $tarea): bool
    {
        [$inicio, $fin] = $this->limitesDeLaSemana();
        $vence = $tarea->fecha_fin?->toDateString();

        return $vence !== null && $vence >= $inicio && $vence <= $fin;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function limitesDeLaSemana(): array
    {
        $hoy = now();

        return [
            $hoy->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
            $hoy->copy()->endOfWeek(Carbon::SUNDAY)->toDateString(),
        ];
    }
}
