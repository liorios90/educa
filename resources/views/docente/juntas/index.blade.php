@php
    $opciones = collect($aulas)->map(fn (array $aula): array => [
        'id' => $aula['id'],
        'etiqueta' => $aula['etiqueta'],
        'ciclo_label' => $aula['ciclo_label'],
        'ciclos' => collect($aula['ciclos'])->map(fn (array $ciclo): array => [
            'id' => $ciclo['id'],
            'nombre' => $ciclo['nombre'],
        ])->values()->all(),
    ])->values();
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-slate-800">Junta de curso</h2>
                <p class="mt-1 text-sm text-slate-500">Acta de la junta de docentes de grado o curso</p>
            </div>
            @if ($backUrl)
                <a href="{{ $backUrl }}" class="inline-flex rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50">
                    Volver
                </a>
            @endif
        </div>
    </x-slot>

    <style>
        @media print {
            @page {
                size: A4 landscape;
                margin: 10mm;
            }
        }
    </style>

    <div class="py-8 print:py-0">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 print:max-w-none print:px-0">
            @if ($aulas === [])
                <p class="rounded-2xl border border-slate-200 bg-white px-6 py-8 text-center text-slate-500">
                    No tienes aulas asignadas.
                </p>
            @else
                <form
                    method="GET"
                    action="{{ route('Docente.juntas.index') }}"
                    class="print:hidden mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
                    x-data="{
                        aulaId: @js((string) ($seleccion['aula'] ?? '')),
                        cicloId: @js((string) ($seleccion['ciclo'] ?? '')),
                        aulas: @js($opciones),
                        ciclos() {
                            const aula = this.aulas.find((item) => String(item.id) === String(this.aulaId));
                            return aula ? aula.ciclos : [];
                        },
                        etiquetaCiclo() {
                            const aula = this.aulas.find((item) => String(item.id) === String(this.aulaId));
                            return aula ? aula.ciclo_label : 'Quimestre o trimestre';
                        },
                        ajustarCiclo() {
                            const ids = this.ciclos().map((ciclo) => String(ciclo.id));
                            if (! ids.includes(String(this.cicloId))) {
                                this.cicloId = ids[0] ?? '';
                            }
                        },
                    }"
                >
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div>
                            <label for="establecimiento_aula_id" class="block text-sm font-medium text-slate-700">Aula</label>
                            <select
                                id="establecimiento_aula_id"
                                name="establecimiento_aula_id"
                                required
                                x-model="aulaId"
                                x-on:change="ajustarCiclo()"
                                class="mt-2 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                                <option value="">Selecciona un aula</option>
                                <template x-for="aula in aulas" :key="aula.id">
                                    <option :value="String(aula.id)" x-text="aula.etiqueta"></option>
                                </template>
                            </select>
                            <x-input-error class="mt-2" :messages="$errors->get('establecimiento_aula_id')" />
                        </div>

                        <div>
                            <label for="establecimiento_periodo_ciclo_id" class="block text-sm font-medium text-slate-700" x-text="etiquetaCiclo()"></label>
                            <select
                                id="establecimiento_periodo_ciclo_id"
                                name="establecimiento_periodo_ciclo_id"
                                required
                                x-model="cicloId"
                                class="mt-2 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                                <option value="">Selecciona</option>
                                <template x-for="ciclo in ciclos()" :key="ciclo.id">
                                    <option :value="String(ciclo.id)" x-text="ciclo.nombre"></option>
                                </template>
                            </select>
                            <x-input-error class="mt-2" :messages="$errors->get('establecimiento_periodo_ciclo_id')" />
                        </div>

                        <div>
                            <label for="fecha" class="block text-sm font-medium text-slate-700">Fecha de la junta</label>
                            <input
                                id="fecha"
                                name="fecha"
                                type="date"
                                required
                                value="{{ $seleccion['fecha'] }}"
                                class="mt-2 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                            <x-input-error class="mt-2" :messages="$errors->get('fecha')" />
                        </div>

                        <div class="md:col-span-2">
                            <label for="acuerdos" class="block text-sm font-medium text-slate-700">Acuerdos de la junta</label>
                            <textarea
                                id="acuerdos"
                                name="acuerdos"
                                rows="3"
                                maxlength="2000"
                                placeholder="Acuerdos, refuerzos y compromisos"
                                class="mt-2 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >{{ $seleccion['acuerdos'] }}</textarea>
                            <x-input-error class="mt-2" :messages="$errors->get('acuerdos')" />
                        </div>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                            Generar
                        </button>
                        <button type="submit" name="formato" value="excel" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            Descargar Excel
                        </button>
                        @if ($acta !== null)
                            <button type="button" onclick="window.print()" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                                Imprimir
                            </button>
                        @endif
                    </div>

                    <p class="mt-3 text-xs text-slate-500">
                        El promedio es el del quimestre o trimestre (insumos, examen y proyecto). Si queda bajo 7,00, la junta recomienda refuerzo pedagógico. La promoción anual se decide con el Art. 197.
                    </p>
                </form>

                @if ($acta !== null)
                    <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm print:border-0 print:p-0 print:shadow-none">
                        <header class="border-b border-slate-200 pb-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Ministerio de Educación</p>
                            <h1 class="mt-1 text-lg font-semibold text-slate-900">{{ $acta['titulo'] }}</h1>
                            <dl class="mt-4 grid grid-cols-1 gap-2 text-sm text-slate-700 sm:grid-cols-2">
                                <div><span class="font-medium">Establecimiento:</span> {{ $acta['establecimiento'] }}</div>
                                <div><span class="font-medium">AMIE:</span> {{ $acta['amie'] !== '' ? $acta['amie'] : '—' }}</div>
                                <div><span class="font-medium">Año lectivo:</span> {{ $acta['periodo'] }}</div>
                                <div><span class="font-medium">Aula:</span> {{ $acta['aula'] }}</div>
                                <div><span class="font-medium">Ciclo:</span> {{ $acta['ciclo'] }}</div>
                                <div><span class="font-medium">Fecha de la junta:</span> {{ $acta['fecha'] }}</div>
                            </dl>
                        </header>

                        @if ($acta['estudiantes'] === [])
                            <p class="py-8 text-center text-slate-500">No hay estudiantes matriculados en esta aula.</p>
                        @else
                            <div class="mt-4 overflow-x-auto">
                                <table class="min-w-full divide-y divide-slate-200 text-sm">
                                    <thead>
                                        <tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            <th class="px-2 py-2">Nº</th>
                                            <th class="px-2 py-2">Estudiante</th>
                                            <th class="px-2 py-2">Promedio</th>
                                            <th class="px-2 py-2">Equivalencia</th>
                                            <th class="px-2 py-2">Comportamiento</th>
                                            <th class="px-2 py-2">Faltas injustificadas</th>
                                            <th class="px-2 py-2">Faltas justificadas</th>
                                            <th class="px-2 py-2">Atrasos</th>
                                            <th class="px-2 py-2">Recomendación</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($acta['estudiantes'] as $indice => $estudiante)
                                            <tr>
                                                <td class="px-2 py-2">{{ $indice + 1 }}</td>
                                                <td class="px-2 py-2 font-medium text-slate-900">{{ $estudiante['nombre'] }}</td>
                                                <td class="px-2 py-2">{{ $estudiante['promedio'] }}</td>
                                                <td class="px-2 py-2">{{ $estudiante['equivalencia'] }}</td>
                                                <td class="px-2 py-2">{{ $estudiante['comportamiento'] }}</td>
                                                <td class="px-2 py-2">{{ $estudiante['faltas'] }}</td>
                                                <td class="px-2 py-2">{{ $estudiante['justificadas'] }}</td>
                                                <td class="px-2 py-2">{{ $estudiante['atrasos'] }}</td>
                                                <td class="px-2 py-2">{{ $estudiante['recomendacion'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <dl class="mt-4 grid grid-cols-2 gap-2 text-sm text-slate-700 sm:grid-cols-4">
                                <div><span class="font-medium">Estudiantes:</span> {{ $acta['resumen']['total'] }}</div>
                                <div><span class="font-medium">Refuerzo pedagógico:</span> {{ $acta['resumen']['refuerzo'] }}</div>
                                <div><span class="font-medium">Continúan el proceso:</span> {{ $acta['resumen']['continuan'] }}</div>
                                <div><span class="font-medium">Sin calificaciones:</span> {{ $acta['resumen']['sin_calificacion'] }}</div>
                            </dl>
                        @endif

                        <section class="mt-6">
                            <h2 class="text-sm font-semibold text-slate-900">Acuerdos</h2>
                            <p class="mt-2 whitespace-pre-line text-sm text-slate-700">{{ $acta['acuerdos'] ?? 'Sin acuerdos registrados.' }}</p>
                        </section>

                        <section class="mt-8 grid grid-cols-1 gap-8 text-sm text-slate-700 sm:grid-cols-3">
                            <div>
                                <div class="mt-10 border-t border-slate-400 pt-2">Docente tutor</div>
                            </div>
                            <div>
                                <div class="mt-10 border-t border-slate-400 pt-2">Docentes del grado o curso</div>
                            </div>
                            <div>
                                <div class="mt-10 border-t border-slate-400 pt-2">Rector o vicerrector</div>
                            </div>
                        </section>

                        <p class="mt-6 text-xs leading-5 text-slate-500">{{ $acta['base_legal'] }}</p>
                        <p class="mt-2 text-xs text-slate-500">Elaborada por {{ $acta['docente'] }}</p>
                    </article>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
