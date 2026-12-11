<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-slate-800">{{ $diseno->nombre }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $periodo?->nombre ?? $diseno->base->label() }}</p>
            </div>
        </div>
    </x-slot>

    <style>
        @media print {
            @page {
                size: A4 portrait;
                margin: 12mm;
            }

            .informe-estudiante {
                page-break-after: always;
                break-after: page;
            }

            .informe-estudiante:last-child {
                page-break-after: auto;
                break-after: auto;
            }
        }
    </style>

    <div class="py-8 print:py-0">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 print:max-w-none print:px-0">
            @if ($periodo === null)
                <p class="rounded-2xl border border-slate-200 bg-white px-6 py-8 text-center text-slate-500">
                    Selecciona una oferta con un periodo activo para consultar las aulas.
                </p>
            @elseif ($aulas->isEmpty())
                <p class="rounded-2xl border border-slate-200 bg-white px-6 py-8 text-center text-slate-500">
                    No hay aulas configuradas en este periodo.
                </p>
            @else
                <form method="GET" action="{{ route('reports.informes.show', $diseno) }}" class="print:hidden mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <label for="establecimiento_aula_id" class="block text-sm font-medium text-slate-700">Aula</label>
                            <select id="establecimiento_aula_id" name="establecimiento_aula_id" required class="mt-2 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="">Selecciona un aula</option>
                                @foreach ($aulas as $opcion)
                                    <option value="{{ $opcion->id }}" @selected((int) $aula?->id === (int) $opcion->id)>{{ $opcion->etiqueta() }}</option>
                                @endforeach
                            </select>
                        </div>

                        @if ($pideCiclo)
                            <div>
                                <label for="establecimiento_periodo_ciclo_id" class="block text-sm font-medium text-slate-700">{{ $etiquetaCiclo }}</label>
                                <select id="establecimiento_periodo_ciclo_id" name="establecimiento_periodo_ciclo_id" required class="mt-2 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    <option value="">Selecciona</option>
                                    @foreach ($ciclos as $opcion)
                                        <option value="{{ $opcion->id }}" @selected((int) $ciclo?->id === (int) $opcion->id)>{{ $opcion->nombre }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        @if ($pideParcial)
                            <div>
                                <label for="parcial_numero" class="block text-sm font-medium text-slate-700">Parcial</label>
                                <select id="parcial_numero" name="parcial_numero" required class="mt-2 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    <option value="">Selecciona</option>
                                    @foreach ($parciales as $numero)
                                        <option value="{{ $numero }}" @selected((int) $parcialNumero === (int) $numero)>
                                            {{ match ((int) $numero) {
                                                1 => '1er parcial',
                                                2 => '2do parcial',
                                                3 => '3er parcial',
                                                default => $numero.'º parcial',
                                            } }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    </div>

                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Generar</button>
                        @if ($generado)
                            <button type="button" onclick="window.print()" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Imprimir</button>
                        @endif
                    </div>
                </form>

                @if ($sinEstudiantes)
                    <p class="rounded-2xl border border-slate-200 bg-white px-6 py-8 text-center text-slate-500">
                        No hay estudiantes matriculados en esta aula.
                    </p>
                @endif

                <div class="flex flex-col gap-8">
                    @foreach ($hojas as $bloques)
                        <article class="informe-estudiante flex flex-col gap-4 rounded-2xl border border-slate-300 bg-white p-6 shadow-sm print:rounded-none print:border-0 print:shadow-none">
                            @foreach ($bloques as $bloque)
                                <section @class(['text-center' => $bloque['clave'] === 'encabezado'])>
                                    @if ($bloque['muestra_titulo'])
                                        <h3 class="mb-2 text-sm font-semibold text-slate-800">{{ $bloque['titulo'] }}</h3>
                                    @endif

                                    @if ($bloque['tabla'] !== null)
                                        <div class="overflow-x-auto">
                                            <table class="min-w-full divide-y divide-slate-200 text-sm">
                                                <thead class="bg-slate-50">
                                                    <tr>
                                                        @foreach ($bloque['tabla']['columnas'] as $columna)
                                                            <th class="px-2 py-2 text-left font-semibold text-slate-700">{{ $columna['titulo'] }}</th>
                                                        @endforeach
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-100">
                                                    @forelse ($bloque['tabla']['filas'] as $fila)
                                                        <tr>
                                                            @foreach ($fila as $celda)
                                                                <td class="px-2 py-2 text-slate-800">{{ $celda }}</td>
                                                            @endforeach
                                                        </tr>
                                                    @empty
                                                        <tr>
                                                            <td colspan="{{ count($bloque['tabla']['columnas']) }}" class="px-2 py-2 text-slate-500">Sin registros</td>
                                                        </tr>
                                                    @endforelse
                                                </tbody>
                                            </table>
                                        </div>
                                    @elseif ($bloque['disposicion'] === 'grid')
                                        <div @class([
                                            'grid grid-cols-1 gap-3',
                                            'sm:grid-cols-2' => $bloque['columnas'] === 2,
                                            'sm:grid-cols-3' => $bloque['columnas'] === 3,
                                        ])>
                                            @foreach ($bloque['lineas'] as $linea)
                                                @if ($linea['firma'])
                                                    <p class="border-t border-slate-400 pt-2 text-center text-xs text-slate-600">{{ $linea['titulo'] }}</p>
                                                @elseif ($linea['modo'] === 'logo')
                                                    <img src="{{ $linea['valor'] }}" alt="" class="h-14 w-14 object-contain">
                                                @elseif ($linea['modo'] === 'texto')
                                                    <p class="text-sm">{{ $linea['titulo'] }}</p>
                                                @else
                                                    <p class="text-sm"><span class="font-semibold text-slate-700">{{ $linea['titulo'] }}:</span> {{ $linea['valor'] }}</p>
                                                @endif
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="flex flex-col gap-1 text-sm">
                                            @foreach ($bloque['lineas'] as $linea)
                                                @if ($linea['modo'] === 'logo')
                                                    <img src="{{ $linea['valor'] }}" alt="" class="mx-auto h-14 w-14 object-contain">
                                                @elseif ($linea['modo'] === 'texto')
                                                    <p>{{ $linea['titulo'] }}</p>
                                                @else
                                                    <p><span class="font-semibold text-slate-700">{{ $linea['titulo'] }}:</span> {{ $linea['valor'] }}</p>
                                                @endif
                                            @endforeach
                                        </div>
                                    @endif
                                </section>
                            @endforeach
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
