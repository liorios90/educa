<?php

namespace App\Auth;

use App\Enums\ModoAsistencia;
use App\Models\EstablecimientoAulaDocente;
use App\Models\User;
use App\Services\AsignacionesDocente;

class ClaseDelHorario
{
    public const AULA_KEY = 'horario_clase_aula';

    public const ASIGNATURA_KEY = 'horario_clase_asignatura';

    public const CICLO_KEY = 'horario_clase_ciclo';

    public const PARCIAL_KEY = 'horario_clase_parcial';

    public function __construct(
        private AsignacionesDocente $asignaciones,
        private ActiveDocenteContexto $docente,
        private ActiveAsistenciaContexto $asistencia,
        private ActiveComportamientoContexto $comportamiento,
        private ActiveDestrezaContexto $destrezas,
    ) {}

    public function recordar(User $user, int $aulaId, int $asignaturaId): bool
    {
        if (! $this->asignada($user, $aulaId, $asignaturaId)) {
            return false;
        }

        session([
            self::AULA_KEY => $aulaId,
            self::ASIGNATURA_KEY => $asignaturaId,
        ]);

        $this->limpiarSiEsOtraClase($user, $aulaId, $asignaturaId);

        return true;
    }

    public function guardar(User $user, int $aulaId, ?int $asignaturaId, ?int $cicloId, ?int $parcial): void
    {
        if ($asignaturaId === null) {
            $actual = $this->vigente($user);
            $asignaturaId = $actual !== null && $actual['aula'] === $aulaId ? $actual['asignatura'] : null;
        }

        if ($asignaturaId === null || ! $this->asignada($user, $aulaId, $asignaturaId)) {
            return;
        }

        $datos = [
            self::AULA_KEY => $aulaId,
            self::ASIGNATURA_KEY => $asignaturaId,
        ];

        if ($cicloId !== null) {
            $datos[self::CICLO_KEY] = $cicloId;
        }

        if ($parcial !== null) {
            $datos[self::PARCIAL_KEY] = $parcial;
        }

        session($datos);
    }

    public function aplicarDocente(User $user): ?DocenteContexto
    {
        return $this->aplicar(
            $this->docente->get($user),
            $this->resolverDocente($user),
            function (?DocenteContexto $contexto): void {
                if ($contexto === null) {
                    $this->docente->clear();

                    return;
                }

                $this->docente->set($contexto);
            },
            $user,
        );
    }

    public function aplicarAsistencia(User $user): ?ContextoAsistencia
    {
        return $this->aplicar(
            $this->asistencia->get($user),
            $this->resolverAsistencia($user),
            function (?ContextoAsistencia $contexto): void {
                if ($contexto === null) {
                    $this->asistencia->clear();

                    return;
                }

                $this->asistencia->set($contexto);
            },
            $user,
        );
    }

    public function aplicarComportamiento(User $user): ?ContextoComportamiento
    {
        return $this->aplicar(
            $this->comportamiento->get($user),
            $this->resolverComportamiento($user),
            function (?ContextoComportamiento $contexto): void {
                if ($contexto === null) {
                    $this->comportamiento->clear();

                    return;
                }

                $this->comportamiento->set($contexto);
            },
            $user,
        );
    }

    public function aplicarDestreza(User $user): ?ContextoDestreza
    {
        return $this->aplicar(
            $this->destrezas->get($user),
            $this->resolverDestreza($user),
            function (?ContextoDestreza $contexto): void {
                if ($contexto === null) {
                    $this->destrezas->clear();

                    return;
                }

                $this->destrezas->set($contexto);
            },
            $user,
        );
    }

    /**
     * @return array{aula: int, asignatura: int, ciclo: int|null, parcial: int|null}|null
     */
    public function vigente(User $user): ?array
    {
        $aulaId = session(self::AULA_KEY);
        $asignaturaId = session(self::ASIGNATURA_KEY);

        if (! is_numeric($aulaId) || ! is_numeric($asignaturaId)) {
            return null;
        }

        if (! $this->asignada($user, (int) $aulaId, (int) $asignaturaId)) {
            session()->forget([self::AULA_KEY, self::ASIGNATURA_KEY, self::CICLO_KEY, self::PARCIAL_KEY]);

            return null;
        }

        $cicloId = is_numeric(session(self::CICLO_KEY)) ? (int) session(self::CICLO_KEY) : null;
        $parcial = is_numeric(session(self::PARCIAL_KEY)) ? (int) session(self::PARCIAL_KEY) : null;
        $parcialValido = $parcial !== null && $parcial > 0 ? $parcial : 0;
        $contexto = $cicloId === null
            ? null
            : $this->asignaciones->contexto($user, (int) $aulaId, (int) $asignaturaId, $cicloId, $parcialValido);

        if ($cicloId !== null && $contexto === null) {
            session()->forget([self::CICLO_KEY, self::PARCIAL_KEY]);
            $cicloId = null;
            $parcial = null;
        }

        return [
            'aula' => (int) $aulaId,
            'asignatura' => (int) $asignaturaId,
            'ciclo' => $cicloId,
            'parcial' => $parcial !== null && $parcial > 0 ? $parcial : null,
        ];
    }

    /**
     * @return array{aula: mixed, asignatura: mixed, ciclo: mixed, parcial: mixed}
     */
    public function seleccion(User $user, ?int $aulaId, ?int $asignaturaId, mixed $cicloId, mixed $parcial): array
    {
        $elegida = $this->vigente($user);

        if ($elegida !== null) {
            return [
                'aula' => $elegida['aula'],
                'asignatura' => $elegida['asignatura'],
                'ciclo' => $elegida['ciclo'],
                'parcial' => $elegida['parcial'],
            ];
        }

        return [
            'aula' => $aulaId,
            'asignatura' => $asignaturaId,
            'ciclo' => $cicloId,
            'parcial' => $parcial,
        ];
    }

    private function resolverDocente(User $user): ?DocenteContexto
    {
        $elegida = $this->vigente($user);

        if ($elegida === null || $elegida['ciclo'] === null || $elegida['parcial'] === null) {
            return null;
        }

        return $this->asignaciones->contexto(
            $user,
            $elegida['aula'],
            $elegida['asignatura'],
            $elegida['ciclo'],
            $elegida['parcial'],
        );
    }

    private function resolverAsistencia(User $user): ?ContextoAsistencia
    {
        $elegida = $this->vigente($user);

        if ($elegida === null || $elegida['ciclo'] === null || $elegida['parcial'] === null) {
            return null;
        }

        $actual = $this->asistencia->get($user);
        $modo = $actual !== null && (int) $actual->aula->id === $elegida['aula']
            ? $actual->modo
            : ModoAsistencia::Asignatura;

        return $this->asignaciones->contextoAsistencia(
            $user,
            $elegida['aula'],
            $modo,
            $elegida['asignatura'],
            $elegida['ciclo'],
            $elegida['parcial'],
        );
    }

    private function resolverComportamiento(User $user): ?ContextoComportamiento
    {
        $elegida = $this->vigente($user);

        if ($elegida === null || $elegida['ciclo'] === null) {
            return null;
        }

        return $this->asignaciones->contextoComportamiento(
            $user,
            $elegida['aula'],
            $elegida['asignatura'],
            $elegida['ciclo'],
        );
    }

    private function resolverDestreza(User $user): ?ContextoDestreza
    {
        $elegida = $this->vigente($user);

        if ($elegida === null || $elegida['ciclo'] === null) {
            return null;
        }

        return $this->asignaciones->contextoDestreza(
            $user,
            $elegida['aula'],
            $elegida['asignatura'],
            $elegida['ciclo'],
        );
    }

    /**
     * @template T
     *
     * @param  T|null  $actual
     * @param  T|null  $resuelto
     * @param  callable(T|null): void  $persistir
     * @return T|null
     */
    private function aplicar(mixed $actual, mixed $resuelto, callable $persistir, User $user): mixed
    {
        $elegida = $this->vigente($user);

        if ($elegida === null) {
            return $actual;
        }

        if ($resuelto === null && $this->contextoCoincide($actual, $elegida)) {
            $this->guardar(
                $user,
                $elegida['aula'],
                isset($actual->asignatura) ? (int) $actual->asignatura->id : null,
                isset($actual->ciclo) ? (int) $actual->ciclo->id : null,
                property_exists($actual, 'parcialNumero') ? $actual->parcialNumero : null,
            );

            return $actual;
        }

        $persistir($resuelto);

        return $resuelto;
    }

    /**
     * @param  array{aula: int, asignatura: int, ciclo: int|null, parcial: int|null}  $elegida
     */
    private function contextoCoincide(mixed $actual, array $elegida): bool
    {
        if (! is_object($actual) || ! isset($actual->aula)) {
            return false;
        }

        if ((int) $actual->aula->id !== $elegida['aula']) {
            return false;
        }

        if (! isset($actual->asignatura)) {
            return true;
        }

        return (int) $actual->asignatura->id === $elegida['asignatura'];
    }

    private function asignada(User $user, int $aulaId, int $asignaturaId): bool
    {
        return $this->asignaciones->forUser($user)->contains(
            fn (EstablecimientoAulaDocente $asignacion): bool => (int) $asignacion->establecimiento_aula_id === $aulaId
                && (int) $asignacion->establecimiento_asignatura_id === $asignaturaId,
        );
    }

    private function limpiarSiEsOtraClase(User $user, int $aulaId, int $asignaturaId): void
    {
        $docente = $this->docente->get($user);

        if ($docente === null || (int) $docente->aula->id !== $aulaId || (int) $docente->asignatura->id !== $asignaturaId) {
            $this->docente->clear();
        }

        $asistencia = $this->asistencia->get($user);

        if ($asistencia === null || (int) $asistencia->aula->id !== $aulaId || (int) ($asistencia->asignatura?->id ?? 0) !== $asignaturaId) {
            $this->asistencia->clear();
        }

        $comportamiento = $this->comportamiento->get($user);

        if ($comportamiento === null || (int) $comportamiento->aula->id !== $aulaId || (int) $comportamiento->asignatura->id !== $asignaturaId) {
            $this->comportamiento->clear();
        }

        $destreza = $this->destrezas->get($user);

        if ($destreza === null || (int) $destreza->aula->id !== $aulaId || (int) $destreza->asignatura->id !== $asignaturaId) {
            $this->destrezas->clear();
        }
    }
}
