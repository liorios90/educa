<?php

namespace App\Support;

use Illuminate\Contracts\Validation\Validator;

class ObservacionesCalificacion
{
    /**
     * @param  array<mixed>  $payload
     * @param  array<int, true>  $alumnosPermitidos
     * @param  array<int, string>  $notas
     * @return array<int, string>
     */
    public static function normalizar(Validator $validator, array $payload, array $alumnosPermitidos, array $notas): array
    {
        $normalizadas = [];

        foreach ($payload as $alumnoId => $observacion) {
            if (! isset($alumnosPermitidos[(int) $alumnoId])) {
                abort(404);
            }

            if (! is_scalar($observacion) && $observacion !== null) {
                $validator->errors()->add('observaciones.'.$alumnoId, 'La observación no es válida.');

                continue;
            }

            $texto = trim((string) $observacion);

            if ($texto === '') {
                continue;
            }

            if (! isset($notas[(int) $alumnoId])) {
                $validator->errors()->add('observaciones.'.$alumnoId, 'Escribe la calificación antes de la observación.');

                continue;
            }

            $normalizadas[(int) $alumnoId] = $texto;
        }

        return $normalizadas;
    }
}
