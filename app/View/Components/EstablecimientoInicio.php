<?php

namespace App\View\Components;

use App\Auth\ActiveOferta;
use App\Auth\ActivePeriodo;
use App\Auth\ActiveRole;
use App\Enums\Role;
use App\Models\Alumno;
use App\Models\Establecimiento;
use App\Models\User;
use App\Services\LibretaFamiliar;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\Component;
use Illuminate\View\View;

class EstablecimientoInicio extends Component
{
    public const SISTEMAS_LOGO_PATH = 'establecimientos/logos/dm2.jpeg';

    public function __construct(
        private ActiveRole $activeRole,
        private ActiveOferta $activeOferta,
        private ActivePeriodo $activePeriodo,
        private LibretaFamiliar $familiar,
    ) {}

    public static function sistemasLogoUrl(): ?string
    {
        if (! Storage::disk('public')->exists(self::SISTEMAS_LOGO_PATH)) {
            return null;
        }

        return Storage::disk('public')->url(self::SISTEMAS_LOGO_PATH);
    }

    public function render(): View
    {
        $user = Auth::user();
        $activeRole = $user instanceof User ? $this->activeRole->get($user) : null;

        if ($activeRole === Role::Sistemas) {
            return view('components.establecimiento-inicio', [
                'establecimiento' => null,
                'isSistemas' => true,
                'logoUrl' => self::sistemasLogoUrl(),
                'ofertaLabel' => null,
                'periodoLabel' => null,
                'hijos' => null,
            ]);
        }

        $establecimiento = null;

        if ($user instanceof User && $activeRole?->requiresEstablecimiento()) {
            $user->loadMissing('establecimiento');
            $establecimiento = $user->establecimiento;
        }

        $oferta = $user instanceof User ? $this->activeOferta->get($user) : null;
        $periodo = $user instanceof User ? $this->activePeriodo->get($user) : null;

        return view('components.establecimiento-inicio', [
            'establecimiento' => $establecimiento instanceof Establecimiento ? $establecimiento : null,
            'isSistemas' => false,
            'logoUrl' => $establecimiento instanceof Establecimiento ? $establecimiento->logoUrl() : null,
            'ofertaLabel' => $oferta?->etiqueta(),
            'periodoLabel' => $periodo?->nombre,
            'hijos' => $user instanceof User && $activeRole === Role::Padre
                ? $this->hijosDe($user)
                : null,
        ]);
    }

    /**
     * @return Collection<int, array{id: int, nombre: string, aula: ?string}>
     */
    private function hijosDe(User $user): Collection
    {
        return $this->familiar->alumnosDe($user)
            ->map(function (Alumno $alumno) use ($user): array {
                $matricula = $this->familiar->matriculaActiva($alumno, $user);
                $nombre = trim(($alumno->persona?->apellidos ?? '').' '.($alumno->persona?->nombres ?? ''));

                return [
                    'id' => (int) $alumno->id,
                    'nombre' => $nombre !== '' ? $nombre : 'Estudiante',
                    'aula' => $matricula?->aula?->etiqueta(),
                ];
            })
            ->values();
    }
}
