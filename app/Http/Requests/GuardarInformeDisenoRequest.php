<?php

namespace App\Http\Requests;

use App\Enums\BaseInforme;
use App\Enums\Role;
use App\Models\InformeDiseno;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarInformeDisenoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $informe = $this->route('informeDiseno');

        if ($informe instanceof InformeDiseno && (int) $informe->establecimiento_id !== (int) $user?->establecimiento_id) {
            abort(404);
        }

        return $user !== null
            && $user->hasRole(Role::Admin)
            && $user->establecimiento_id !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $informe = $this->route('informeDiseno');
        $informeId = $informe instanceof InformeDiseno ? $informe->id : null;

        return [
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('informe_disenos', 'nombre')
                    ->where('establecimiento_id', $this->user()?->establecimiento_id)
                    ->ignore($informeId),
            ],
            'base' => [
                Rule::requiredIf($informeId === null),
                'nullable',
                Rule::enum(BaseInforme::class),
            ],
            'bloques' => ['required', 'array', 'min:1'],
            'bloques.*.clave' => ['required', 'string', 'max:80'],
            'bloques.*.titulo' => ['nullable', 'string', 'max:500'],
            'bloques.*.visible' => ['required', 'boolean'],
            'bloques.*.campos' => ['present', 'array'],
            'bloques.*.campos.*.clave' => ['required', 'string', 'max:80'],
            'bloques.*.campos.*.titulo' => ['required', 'string', 'max:500'],
            'bloques.*.campos.*.visible' => ['required', 'boolean'],
            'activo' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'Escribe el nombre del reporte.',
            'nombre.unique' => 'Ya existe un reporte con ese nombre en el establecimiento.',
            'nombre.max' => 'El nombre no puede pasar de 120 caracteres.',
            'bloques.required' => 'El diseño del reporte está vacío.',
            'bloques.min' => 'El diseño del reporte está vacío.',
            'bloques.*.campos.*.titulo.required' => 'Cada campo necesita un título.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $bloques = $this->input('bloques');

        if (is_string($bloques)) {
            $decoded = json_decode($bloques, true);
            $bloques = is_array($decoded) ? $decoded : [];
        }

        $this->merge([
            'nombre' => trim((string) $this->input('nombre')),
            'activo' => $this->boolean('activo'),
            'bloques' => is_array($bloques) ? $this->limpiarBloques($bloques) : [],
        ]);
    }

    /**
     * @param  list<mixed>  $bloques
     * @return list<array<string, mixed>>
     */
    private function limpiarBloques(array $bloques): array
    {
        return array_values(array_map(function (mixed $bloque): array {
            if (! is_array($bloque)) {
                return [];
            }

            $campos = is_array($bloque['campos'] ?? null) ? $bloque['campos'] : [];

            return [
                'clave' => trim((string) ($bloque['clave'] ?? '')),
                'titulo' => trim((string) ($bloque['titulo'] ?? '')),
                'visible' => filter_var($bloque['visible'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'campos' => array_values(array_map(function (mixed $campo): array {
                    if (! is_array($campo)) {
                        return [];
                    }

                    return [
                        'clave' => trim((string) ($campo['clave'] ?? '')),
                        'titulo' => trim((string) ($campo['titulo'] ?? '')),
                        'visible' => filter_var($campo['visible'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    ];
                }, $campos)),
            ];
        }, $bloques));
    }
}
