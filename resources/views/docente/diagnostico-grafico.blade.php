<x-documento-layout>
    <x-slot name="title">Gráfico de notas</x-slot>

    <div class="min-h-screen px-4 py-6 sm:px-6 lg:px-8">
        <div class="no-print mx-auto mb-4 flex max-w-6xl flex-wrap items-center justify-between gap-3">
            <a
                href="{{ route('Docente.diagnostico.index') }}"
                class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50"
            >
                Volver al diagnóstico
            </a>
            <form method="GET" action="{{ route('Docente.diagnostico.grafico') }}" class="flex items-center gap-2">
                <label for="tipo" class="text-sm font-medium text-slate-700">Tipo de gráfico</label>
                <select
                    id="tipo"
                    name="tipo"
                    class="rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    onchange="this.form.submit()"
                >
                    @foreach ($tipos as $opcion)
                        <option value="{{ $opcion->value }}" @selected($tipo === $opcion)>{{ $opcion->label() }}</option>
                    @endforeach
                </select>
            </form>
            @if ($errors->has('tipo'))
                <p class="w-full text-sm text-red-700">{{ $errors->first('tipo') }}</p>
            @endif
            <x-primary-button type="button" onclick="window.print()">
                Imprimir PDF
            </x-primary-button>
        </div>

        <div class="documento-imprimible mx-auto max-w-6xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h1 class="text-xl font-semibold text-slate-800">{{ $grafico['titulo'] }} · Alumnos vs notas</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $contexto->etiqueta() }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $escala->label() }} · Mínimo de aprobación: {{ number_format($notaMinima, 2, '.', '') }}</p>

            @if ($puntos->isEmpty())
                <p class="mt-6 text-sm text-slate-500">No hay alumnos matriculados en este aula o asignatura.</p>
            @else
                <div class="mt-6 overflow-x-auto">
                    @switch($tipo)
                        @case(\App\Enums\TipoGraficoNotas::Horizontales)
                            @include('docente.diagnostico._grafico-horizontales')
                            @break
                        @case(\App\Enums\TipoGraficoNotas::Pastel)
                        @case(\App\Enums\TipoGraficoNotas::Dona)
                            @include('docente.diagnostico._grafico-circular')
                            @break
                        @case(\App\Enums\TipoGraficoNotas::Piramide)
                            @include('docente.diagnostico._grafico-piramide')
                            @break
                        @case(\App\Enums\TipoGraficoNotas::Lineas)
                            @include('docente.diagnostico._grafico-lineas')
                            @break
                        @default
                            @include('docente.diagnostico._grafico-barras')
                    @endswitch
                </div>

                <div class="mt-8 overflow-x-auto rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead>
                            <tr>
                                <th scope="col" class="w-12 px-4 py-3 text-left font-semibold text-slate-700">Nº</th>
                                <th scope="col" class="px-4 py-3 text-left font-semibold text-slate-700">Estudiante</th>
                                <th scope="col" class="w-32 px-4 py-3 text-right font-semibold text-slate-700">Promedio</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($puntos as $indice => $punto)
                                <tr>
                                    <td class="px-4 py-2 text-slate-500">{{ $indice + 1 }}</td>
                                    <td class="px-4 py-2 text-slate-800">{{ $punto['estudiante'] }}</td>
                                    <td class="px-4 py-2 text-right {{ $punto['bajoMinimo'] ? 'font-semibold text-red-700' : 'text-slate-800' }}">
                                        {{ $punto['etiqueta'] }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-documento-layout>
