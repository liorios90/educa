<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Enums\TipoAsignatura;
use App\Models\Sys_Area;
use App\Models\Sys_Asignatura;
use App\Models\Sys_Grado;
use App\Models\Sys_Subnivel;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GuardarAsistenteEstructuraRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->hasRole(Role::Admin)
            && $user->establecimiento_id !== null;
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'paso' => ['nullable', 'string', Rule::in(['nivel', 'subnivel', 'grado', 'areas', 'ambitos'])],
            'grados' => ['required', 'array', 'min:1'],
            'grados.*' => ['integer', 'distinct', Rule::exists('sys_grados', 'id')],
            'nombre_grados' => ['nullable', 'array'],
            'nombre_grados.*' => ['nullable', 'string', 'max:150'],
            'nombre_subniveles' => ['nullable', 'array'],
            'nombre_subniveles.*' => ['nullable', 'string', 'max:150'],
            'asignaturas' => ['nullable', 'array'],
            'asignaturas.*' => ['array'],
            'asignaturas.*.*' => ['integer', Rule::exists('sys_grados', 'id')],
            'propias' => ['nullable', 'array'],
            'propias.*.nombre' => ['required', 'string', 'max:150'],
            'propias.*.area_id' => ['required', 'integer', Rule::exists('sys_areas', 'id')],
            'propias.*.tipo' => ['required', Rule::enum(TipoAsignatura::class)],
            'propias.*.grados' => ['required', 'array', 'min:1'],
            'propias.*.grados.*' => ['integer', Rule::exists('sys_grados', 'id')],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $this->validarClaves($validator);

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $grados = Sys_Grado::query()
                    ->with('subnivel')
                    ->whereIn('id', $this->gradoIds())
                    ->get()
                    ->keyBy('id');

                foreach ($this->gradoIds() as $gradoId) {
                    $grado = $grados->get($gradoId);

                    if (! $grado instanceof Sys_Grado || $grado->subnivel_id === null || $grado->subnivel?->nivel_id === null) {
                        $validator->errors()->add('grados', 'Cada grado debe pertenecer a un subnivel y un nivel del catálogo.');

                        return;
                    }
                }

                $subnivelIds = $grados
                    ->pluck('subnivel_id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
                $asignaturas = Sys_Asignatura::query()
                    ->with('area.subnivel')
                    ->whereIn('id', array_column($this->seleccion(), 'asignatura_id'))
                    ->get()
                    ->keyBy('id');

                foreach ($this->seleccion() as $fila) {
                    $asignatura = $asignaturas->get($fila['asignatura_id']);
                    $grado = $grados->get($fila['grado_id']);

                    if (! $asignatura instanceof Sys_Asignatura || ! $grado instanceof Sys_Grado) {
                        $validator->errors()->add('asignaturas', 'La asignatura o el grado no existen en el catálogo.');

                        return;
                    }

                    if (! in_array($fila['grado_id'], $this->gradoIds(), true)) {
                        $validator->errors()->add('asignaturas', 'Solo puede asignar materias a los grados elegidos en este asistente.');

                        return;
                    }

                    if ($asignatura->area?->es_tecnica) {
                        $validator->errors()->add('asignaturas', 'Las áreas técnicas se configuran después, en Áreas y asignaturas.');

                        return;
                    }

                    if ((int) $asignatura->area?->subnivel_id !== (int) $grado->subnivel_id) {
                        $validator->errors()->add('asignaturas', 'Cada asignatura debe pertenecer al mismo subnivel del grado seleccionado.');

                        return;
                    }
                }

                $areas = Sys_Area::query()
                    ->with('subnivel')
                    ->whereIn('id', array_column($this->propias(), 'area_id'))
                    ->get()
                    ->keyBy('id');

                foreach ($this->propias() as $propia) {
                    $area = $areas->get($propia['area_id']);

                    if (! $area instanceof Sys_Area || $area->subnivel_id === null) {
                        $validator->errors()->add('propias', 'El área de la asignatura del establecimiento no existe en el catálogo.');

                        return;
                    }

                    if ($area->es_tecnica) {
                        $validator->errors()->add('propias', 'Las áreas técnicas se configuran después, en Áreas y asignaturas.');

                        return;
                    }

                    if (! in_array((int) $area->subnivel_id, $subnivelIds, true)) {
                        $validator->errors()->add('propias', 'Solo puede crear asignaturas en los subniveles de los grados elegidos.');

                        return;
                    }

                    foreach ($propia['grados'] as $gradoId) {
                        $grado = $grados->get($gradoId);

                        if (! $grado instanceof Sys_Grado || ! in_array($gradoId, $this->gradoIds(), true)) {
                            $validator->errors()->add('propias', 'Solo puede asignar la asignatura nueva a los grados elegidos en este asistente.');

                            return;
                        }

                        if ((int) $grado->subnivel_id !== (int) $area->subnivel_id) {
                            $validator->errors()->add('propias', 'La asignatura nueva debe dictarse en un grado de su misma área.');

                            return;
                        }
                    }
                }

                $this->exigirCurriculo($validator, $subnivelIds, $asignaturas, $areas);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'grados.required' => 'Elija al menos un grado para continuar.',
            'grados.min' => 'Elija al menos un grado para continuar.',
            'grados.*.exists' => 'El grado seleccionado no existe en el catálogo de sistemas.',
            'nombre_grados.*.max' => 'El nombre del grado en el establecimiento no puede tener más de 150 caracteres.',
            'nombre_subniveles.*.max' => 'El nombre del subnivel en el establecimiento no puede tener más de 150 caracteres.',
            'propias.*.nombre.required' => 'Escriba el nombre de la asignatura del establecimiento.',
            'propias.*.grados.required' => 'Elija al menos un grado para la asignatura del establecimiento.',
            'propias.*.grados.min' => 'Elija al menos un grado para la asignatura del establecimiento.',
        ];
    }

    /**
     * @return list<int>
     */
    public function gradoIds(): array
    {
        /** @var list<int|string> $values */
        $values = $this->validated('grados') ?? [];

        return array_values(array_unique(array_map(intval(...), $values)));
    }

    /**
     * @return array<int, string|null>
     */
    public function nombresGrados(): array
    {
        return $this->nombresForIds($this->gradoIds(), 'nombre_grados');
    }

    /**
     * @return array<int, string|null>
     */
    public function nombresSubniveles(): array
    {
        $subnivelIds = Sys_Grado::query()
            ->whereIn('id', $this->gradoIds())
            ->whereNotNull('subnivel_id')
            ->pluck('subnivel_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $this->nombresForIds($subnivelIds, 'nombre_subniveles');
    }

    /**
     * @return list<array{asignatura_id: int, grado_id: int}>
     */
    public function seleccion(): array
    {
        /** @var array<int|string, list<int|string>> $raw */
        $raw = $this->validated('asignaturas') ?? [];
        $vistas = [];

        foreach ($raw as $asignaturaId => $grados) {
            foreach ($grados as $gradoId) {
                $clave = ((int) $asignaturaId).'-'.((int) $gradoId);
                $vistas[$clave] = [
                    'asignatura_id' => (int) $asignaturaId,
                    'grado_id' => (int) $gradoId,
                ];
            }
        }

        return array_values($vistas);
    }

    /**
     * @return list<array{clave: string, nombre: string, area_id: int, tipo: string, grados: list<int>}>
     */
    public function propias(): array
    {
        /** @var array<int|string, array<string, mixed>> $raw */
        $raw = $this->validated('propias') ?? [];
        $propias = [];

        foreach ($raw as $clave => $item) {
            /** @var list<int|string> $grados */
            $grados = $item['grados'] ?? [];

            $propias[] = [
                'clave' => (string) $clave,
                'nombre' => trim((string) $item['nombre']),
                'area_id' => (int) $item['area_id'],
                'tipo' => (string) $item['tipo'],
                'grados' => array_values(array_unique(array_map(intval(...), $grados))),
            ];
        }

        return $propias;
    }

    private function validarClaves(Validator $validator): void
    {
        /** @var array<mixed, mixed> $propias */
        $propias = $this->input('propias', []);

        foreach ($propias as $clave => $item) {
            if (! preg_match('/^[A-Za-z0-9_-]+$/', (string) $clave)) {
                $validator->errors()->add('propias', 'La asignatura del establecimiento no es válida.');

                return;
            }
        }
    }

    /**
     * @param  list<int>  $subnivelIds
     * @param  Collection<int, Sys_Asignatura>  $asignaturas
     * @param  Collection<int, Sys_Area>  $areas
     */
    private function exigirCurriculo(Validator $validator, array $subnivelIds, Collection $asignaturas, Collection $areas): void
    {
        $subniveles = Sys_Subnivel::query()->whereIn('id', $subnivelIds)->get();

        foreach ([false, true] as $porAmbitos) {
            $ids = $subniveles
                ->filter(fn (Sys_Subnivel $subnivel): bool => (bool) $subnivel->usa_ambitos === $porAmbitos)
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            if ($ids === [] || ! $this->catalogoDisponible($ids)) {
                continue;
            }

            $cubre = $asignaturas->contains(
                fn (Sys_Asignatura $asignatura): bool => in_array((int) $asignatura->area?->subnivel_id, $ids, true),
            ) || $areas->contains(
                fn (Sys_Area $area): bool => in_array((int) $area->subnivel_id, $ids, true),
            );

            if ($cubre) {
                continue;
            }

            $validator->errors()->add(
                $porAmbitos ? 'ambitos' : 'asignaturas',
                $porAmbitos
                    ? 'Elija al menos un ámbito del catálogo ministerial o cree uno del establecimiento.'
                    : 'Elija al menos una asignatura del catálogo ministerial o cree una del establecimiento.',
            );
        }
    }

    /**
     * @param  list<int>  $subnivelIds
     */
    private function catalogoDisponible(array $subnivelIds): bool
    {
        return Sys_Asignatura::query()
            ->whereHas('area', fn ($area) => $area
                ->where('es_tecnica', false)
                ->whereIn('subnivel_id', $subnivelIds))
            ->exists();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string|null>
     */
    private function nombresForIds(array $ids, string $key): array
    {
        /** @var array<int|string, mixed> $raw */
        $raw = $this->validated($key) ?? [];
        $nombres = [];

        foreach ($ids as $id) {
            $nombres[$id] = $this->trimmedNombre($raw[$id] ?? $raw[(string) $id] ?? null);
        }

        return $nombres;
    }

    private function trimmedNombre(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $nombre = Str::of((string) $value)->trim()->toString();

        return $nombre === '' ? null : $nombre;
    }
}
