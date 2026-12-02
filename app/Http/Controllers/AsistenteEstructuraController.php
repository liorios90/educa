<?php

namespace App\Http\Controllers;

use App\Auth\ActiveOferta;
use App\Http\Requests\GuardarAsistenteEstructuraRequest;
use App\Models\Establecimiento;
use App\Models\EstablecimientoModalidadJornada;
use App\Models\User;
use App\Services\AsistenteEstructuraInicial;
use Illuminate\Http\RedirectResponse;

class AsistenteEstructuraController extends Controller
{
    public function store(
        GuardarAsistenteEstructuraRequest $request,
        ActiveOferta $activeOferta,
        AsistenteEstructuraInicial $asistente,
    ): RedirectResponse {
        $user = $request->user();
        $oferta = $user instanceof User ? $activeOferta->get($user) : null;

        if (
            ! $user instanceof User
            || ! $oferta instanceof EstablecimientoModalidadJornada
            || ! $asistente->sinEstructura($oferta)
        ) {
            abort(403);
        }

        $establecimiento = Establecimiento::query()->findOrFail($user->establecimiento_id);

        $asistente->guardar(
            $establecimiento,
            $oferta,
            $request->gradoIds(),
            $request->nombresGrados(),
            $request->nombresSubniveles(),
            $request->seleccion(),
            $request->propias(),
        );

        return redirect()
            ->route('dashboard')
            ->with('status', 'estructura-inicial-creada');
    }
}
