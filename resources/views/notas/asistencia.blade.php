<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-slate-800">Asistencia</h2>
            <p class="mt-1 text-sm text-slate-500">
                {{ $periodo?->nombre ?? 'Sin periodo activo' }}
                @if ($aula)
                    · {{ $aula->etiqueta() }}
                @endif
                @if ($alumno)
                    · {{ trim(($alumno->persona?->apellidos ?? '').' '.($alumno->persona?->nombres ?? '')) }}
                @endif
            </p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-screen-2xl px-4 sm:px-6 lg:px-8">
            @if ($alumnos->isEmpty())
                <p class="rounded-2xl border border-slate-200 bg-white px-6 py-8 text-center text-slate-500">
                    No encontramos un estudiante vinculado a tu cuenta. Comunícate con el colegio para revisar el registro.
                </p>
            @else
                @if ($puedeElegirAlumno)
                    <div class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <p class="text-sm font-medium text-slate-700">
                            {{ $alumno === null ? 'Selecciona el hijo cuya asistencia quieres ver' : 'Cambiar de hijo' }}
                        </p>
                        <div class="mt-3 flex flex-col gap-3">
                            @foreach ($alumnos as $opcion)
                                @php
                                    $nombreHijo = trim(($opcion->persona?->apellidos ?? '').' '.($opcion->persona?->nombres ?? ''));
                                    $hijoSeleccionado = (int) $alumno?->id === (int) $opcion->id;
                                @endphp
                                <a
                                    href="{{ route('notas.asistencia', array_filter(['alumno_id' => $opcion->id, 'estado' => $filtro])) }}"
                                    class="flex w-full items-center justify-between rounded-xl border bg-white px-4 py-3 text-left shadow-sm transition hover:border-indigo-300 hover:bg-indigo-50 {{ $hijoSeleccionado ? 'border-indigo-400 ring-1 ring-indigo-200' : 'border-slate-200' }}"
                                >
                                    <span class="text-sm font-semibold text-slate-800">{{ $nombreHijo }}</span>
                                    <span class="text-xs {{ $hijoSeleccionado ? 'font-medium text-indigo-600' : 'text-slate-400' }}">
                                        {{ $hijoSeleccionado ? 'Consultando' : 'Ver asistencia' }}
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($alumno === null)
                    @unless ($puedeElegirAlumno)
                        <p class="rounded-2xl border border-slate-200 bg-white px-6 py-8 text-center text-slate-500">
                            Selecciona el hijo cuya asistencia quieres ver.
                        </p>
                    @endunless
                @elseif ($aula === null)
                    <p class="rounded-2xl border border-slate-200 bg-white px-6 py-8 text-center text-slate-500">
                        {{ trim(($alumno->persona?->apellidos ?? '').' '.($alumno->persona?->nombres ?? '')) }} no tiene una matrícula en un periodo activo.
                    </p>
                @elseif (array_sum($asistencia['resumen']) === 0)
                    <p class="rounded-2xl border border-slate-200 bg-white px-6 py-8 text-center text-slate-500">
                        Todavía no hay asistencia registrada para este estudiante.
                    </p>
                @else
                    @php
                        $consultaAsistencia = fn (?string $estado = null): array => array_filter([
                            'alumno_id' => $alumno?->id,
                            'estado' => $estado,
                        ]);
                        $tarjeta = fn (string $estado): string => $filtro === $estado
                            ? 'border-indigo-400 ring-1 ring-indigo-200'
                            : 'border-slate-200 hover:border-indigo-300';
                        $textoFiltro = match ($filtro) {
                            'falta' => 'faltas injustificadas',
                            'justificada' => 'faltas justificadas',
                            'atraso' => 'atrasos',
                            default => '',
                        };
                        $vacioFiltro = match ($filtro) {
                            'falta' => 'No hay faltas injustificadas registradas.',
                            'justificada' => 'No hay faltas justificadas registradas.',
                            'atraso' => 'No hay atrasos registrados.',
                            default => '',
                        };
                    @endphp
                    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <div class="rounded-2xl border border-slate-200 bg-white px-4 py-4">
                            <p class="text-sm text-slate-500">Presentes</p>
                            <p class="mt-1 text-2xl font-semibold text-slate-800">{{ $asistencia['resumen']['presentes'] }}</p>
                        </div>
                        <a href="{{ route('notas.asistencia', $consultaAsistencia($filtro === 'falta' ? null : 'falta')) }}" class="rounded-2xl border bg-white px-4 py-4 {{ $tarjeta('falta') }}">
                            <p class="text-sm text-slate-500">Faltas injustificadas</p>
                            <p class="mt-1 text-2xl font-semibold text-slate-800">{{ $asistencia['resumen']['faltas'] }}</p>
                        </a>
                        <a href="{{ route('notas.asistencia', $consultaAsistencia($filtro === 'justificada' ? null : 'justificada')) }}" class="rounded-2xl border bg-white px-4 py-4 {{ $tarjeta('justificada') }}">
                            <p class="text-sm text-slate-500">Faltas justificadas</p>
                            <p class="mt-1 text-2xl font-semibold text-slate-800">{{ $asistencia['resumen']['justificadas'] }}</p>
                        </a>
                        <a href="{{ route('notas.asistencia', $consultaAsistencia($filtro === 'atraso' ? null : 'atraso')) }}" class="rounded-2xl border bg-white px-4 py-4 {{ $tarjeta('atraso') }}">
                            <p class="text-sm text-slate-500">Atrasos</p>
                            <p class="mt-1 text-2xl font-semibold text-slate-800">{{ $asistencia['resumen']['atrasos'] }}</p>
                        </a>
                    </div>

                    @if ($filtro !== null)
                        <p class="mb-4 text-sm text-slate-500">
                            Mostrando solo {{ $textoFiltro }}.
                            <a href="{{ route('notas.asistencia', $consultaAsistencia()) }}" class="font-medium text-indigo-700">Ver todas</a>
                        </p>
                    @endif

                    @if ($asistencia['filas'] === [])
                        <p class="rounded-2xl border border-slate-200 bg-white px-6 py-8 text-center text-slate-500">
                            {{ $vacioFiltro }}
                        </p>
                    @else
                    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                        <table class="min-w-full text-sm">
                            <thead class="bg-slate-50 text-left text-slate-500">
                                <tr>
                                    <th class="px-4 py-3 font-medium">Fecha</th>
                                    <th class="px-4 py-3 font-medium">Estado</th>
                                    <th class="px-4 py-3 font-medium">Clase</th>
                                    <th class="px-4 py-3 font-medium">Justificación</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($asistencia['filas'] as $fila)
                                    <tr>
                                        <td class="px-4 py-3 text-slate-700">{{ $fila['fecha'] }}</td>
                                        <td class="px-4 py-3 text-slate-800">{{ $fila['estado'] }}</td>
                                        <td class="px-4 py-3 text-slate-700">{{ $fila['lugar'] }}</td>
                                        <td class="px-4 py-3 text-slate-600">{{ $fila['justificacion'] ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
