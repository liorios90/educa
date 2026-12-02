<?php

namespace App\View\Components;

use App\Auth\ActiveOferta;
use App\Auth\ActiveRole;
use App\Enums\Role;
use App\Enums\TipoAsignatura;
use App\Models\EstablecimientoModalidadJornada;
use App\Models\User;
use App\Services\AsistenteEstructuraInicial as AsistenteEstructura;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;
use Illuminate\View\View;

class AsistenteEstructuraInicial extends Component
{
    private bool $visible;

    public function __construct(
        private ActiveRole $activeRole,
        private ActiveOferta $activeOferta,
        private AsistenteEstructura $asistente,
    ) {
        $user = Auth::user();
        $rol = $user instanceof User ? $this->activeRole->get($user) : null;
        $oferta = $user instanceof User ? $this->activeOferta->get($user) : null;

        $this->visible = $rol === Role::Admin
            && $oferta instanceof EstablecimientoModalidadJornada
            && $this->asistente->sinEstructura($oferta);
    }

    public function shouldRender(): bool
    {
        return $this->visible;
    }

    public function render(): View
    {
        $user = Auth::user();
        $oferta = $user instanceof User ? $this->activeOferta->get($user) : null;
        $catalogo = $this->asistente->catalogo();

        if ($user instanceof User) {
            $user->loadMissing('establecimiento');
        }

        return view('components.asistente-estructura-inicial', [
            'catalogo' => $catalogo,
            'estado' => $this->estado($catalogo),
            'ofertaEtiqueta' => $oferta?->etiqueta() ?? '',
            'bachilleratoTecnico' => (bool) $user?->establecimiento?->bachillerato_tecnico,
            'tiposAsignatura' => collect(TipoAsignatura::cases())
                ->map(fn (TipoAsignatura $tipo): array => [
                    'value' => $tipo->value,
                    'label' => $tipo->label(),
                ])
                ->all(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $catalogo
     * @return array<string, mixed>
     */
    private function estado(array $catalogo): array
    {
        $grados = $this->textos(old('grados', []));
        $niveles = [];
        $subniveles = [];

        foreach ($catalogo as $nivel) {
            foreach ($nivel['subniveles'] as $subnivel) {
                foreach ($subnivel['grados'] as $grado) {
                    if (! in_array((string) $grado['id'], $grados, true)) {
                        continue;
                    }

                    $niveles[] = (string) $nivel['id'];
                    $subniveles[] = (string) $subnivel['id'];
                }
            }
        }

        $paso = old('paso');

        return [
            'paso' => is_string($paso) && in_array($paso, ['nivel', 'subnivel', 'grado', 'areas', 'ambitos'], true)
                ? $paso
                : 'nivel',
            'niveles' => array_values(array_unique($niveles)),
            'subniveles' => array_values(array_unique($subniveles)),
            'grados' => $grados,
            'nombresGrados' => (object) $this->mapa(old('nombre_grados', [])),
            'nombresSubniveles' => (object) $this->mapa(old('nombre_subniveles', [])),
            'asignaturas' => (object) $this->asignaturas(old('asignaturas', [])),
            'propias' => $this->propias(old('propias', [])),
        ];
    }

    /**
     * @return list<string>
     */
    private function textos(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        return array_values(array_map(fn (mixed $id): string => (string) $id, $values));
    }

    /**
     * @return array<string, string>
     */
    private function mapa(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $mapa = [];

        foreach ($values as $id => $nombre) {
            $mapa[(string) $id] = is_scalar($nombre) ? (string) $nombre : '';
        }

        return $mapa;
    }

    /**
     * @return array<string, list<string>>
     */
    private function asignaturas(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $mapa = [];

        foreach ($values as $id => $grados) {
            if (! is_array($grados)) {
                continue;
            }

            $mapa[(string) $id] = $this->textos($grados);
        }

        return $mapa;
    }

    /**
     * @return list<array{clave: string, nombre: string, area_id: string, tipo: string, grados: list<string>}>
     */
    private function propias(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $propias = [];

        foreach ($values as $clave => $item) {
            if (! is_array($item) || ! preg_match('/^[A-Za-z0-9_-]+$/', (string) $clave)) {
                continue;
            }

            $tipo = $item['tipo'] ?? TipoAsignatura::Optativa->value;

            $propias[] = [
                'clave' => (string) $clave,
                'nombre' => is_scalar($item['nombre'] ?? null) ? (string) $item['nombre'] : '',
                'area_id' => (string) ($item['area_id'] ?? ''),
                'tipo' => is_string($tipo) ? $tipo : TipoAsignatura::Optativa->value,
                'grados' => $this->textos($item['grados'] ?? []),
            ];
        }

        return $propias;
    }
}
