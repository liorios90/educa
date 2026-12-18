<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Models\EstablecimientoAula;
use App\Models\EstablecimientoPeriodoCiclo;
use App\Services\AsignacionesDocente;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class GenerarActaJuntaRequest extends FormRequest
{
    private ?EstablecimientoAula $aula = null;

    private ?EstablecimientoPeriodoCiclo $ciclo = null;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->hasRole(Role::Docente);
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        if (! $this->quiereGenerar()) {
            return [];
        }

        return [
            'establecimiento_aula_id' => ['required', 'integer'],
            'establecimiento_periodo_ciclo_id' => ['required', 'integer'],
            'fecha' => ['required', 'date'],
            'acuerdos' => ['nullable', 'string', 'max:2000'],
            'formato' => ['nullable', 'in:excel'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'establecimiento_aula_id.required' => 'Selecciona un aula.',
            'establecimiento_aula_id.integer' => 'Selecciona un aula.',
            'establecimiento_periodo_ciclo_id.required' => 'Selecciona un quimestre o trimestre.',
            'establecimiento_periodo_ciclo_id.integer' => 'Selecciona un quimestre o trimestre.',
            'fecha.required' => 'Indica la fecha de la junta.',
            'fecha.date' => 'La fecha de la junta no es válida.',
            'acuerdos.max' => 'Los acuerdos no pueden pasar de 2000 caracteres.',
            'formato.in' => 'El formato de descarga no es válido.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->quiereGenerar() || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $user = $this->user();

                if ($user === null) {
                    abort(404);
                }

                $aulaId = (int) $this->input('establecimiento_aula_id');
                $cicloId = (int) $this->input('establecimiento_periodo_ciclo_id');
                $asignada = collect($this->asignaciones()->aulasSelector($user))
                    ->first(fn (array $aula): bool => (int) $aula['id'] === $aulaId);

                if (! is_array($asignada)) {
                    abort(404);
                }

                $cicloAsignado = collect($asignada['ciclos'] ?? [])
                    ->contains(fn (array $ciclo): bool => (int) $ciclo['id'] === $cicloId);

                if (! $cicloAsignado) {
                    abort(404);
                }

                $aula = EstablecimientoAula::query()->find($aulaId);
                $ciclo = EstablecimientoPeriodoCiclo::query()->find($cicloId);

                if (! $aula instanceof EstablecimientoAula || ! $ciclo instanceof EstablecimientoPeriodoCiclo) {
                    abort(404);
                }

                $this->aula = $aula;
                $this->ciclo = $ciclo;
            },
        ];
    }

    public function quiereGenerar(): bool
    {
        return $this->filled('establecimiento_aula_id')
            || $this->filled('establecimiento_periodo_ciclo_id')
            || $this->filled('fecha')
            || $this->filled('acuerdos')
            || $this->filled('formato');
    }

    public function aula(): EstablecimientoAula
    {
        if (! $this->aula instanceof EstablecimientoAula) {
            abort(404);
        }

        return $this->aula;
    }

    public function ciclo(): EstablecimientoPeriodoCiclo
    {
        if (! $this->ciclo instanceof EstablecimientoPeriodoCiclo) {
            abort(404);
        }

        return $this->ciclo;
    }

    public function fecha(): string
    {
        return $this->date('fecha')?->toDateString() ?? '';
    }

    public function acuerdos(): ?string
    {
        $acuerdos = trim($this->string('acuerdos')->toString());

        return $acuerdos === '' ? null : $acuerdos;
    }

    private function asignaciones(): AsignacionesDocente
    {
        return $this->container->make(AsignacionesDocente::class);
    }
}
