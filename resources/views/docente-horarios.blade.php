<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-slate-800">Horarios</h2>
            <p class="mt-1 text-sm text-slate-500">Tus clases organizadas por día, hora y aula.</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            @if ($horariosDocente->isNotEmpty())
                @php
                    $diasSemana = [
                        1 => 'Lunes',
                        2 => 'Martes',
                        3 => 'Miércoles',
                        4 => 'Jueves',
                        5 => 'Viernes',
                        6 => 'Sábado',
                        //7 => 'Domingo',
                    ];
                    $minutoInicioHorario = 7 * 60;
                    $minutoFinHorario = 18 * 60;

                    foreach ($horariosDocente as $clase) {
                        [$horaInicio, $minutoInicio] = array_map('intval', explode(':', $clase['inicio']));
                        [$horaFin, $minutoFin] = array_map('intval', explode(':', $clase['fin']));
                        $minutoInicioHorario = min($minutoInicioHorario, intdiv($horaInicio * 60 + $minutoInicio, 60) * 60);
                        $minutoFinHorario = max($minutoFinHorario, (int) (ceil(($horaFin * 60 + $minutoFin) / 60) * 60));
                    }

                    $minutoFinHorario = min($minutoFinHorario, 24 * 60);
                    $tonosAula = [
                        'border-sky-300 bg-sky-50 text-sky-950 ring-sky-100',
                        'border-emerald-300 bg-emerald-50 text-emerald-950 ring-emerald-100',
                        'border-amber-300 bg-amber-50 text-amber-950 ring-amber-100',
                        'border-violet-300 bg-violet-50 text-violet-950 ring-violet-100',
                        'border-rose-300 bg-rose-50 text-rose-950 ring-rose-100',
                        'border-cyan-300 bg-cyan-50 text-cyan-950 ring-cyan-100',
                        'border-orange-300 bg-orange-50 text-orange-950 ring-orange-100',
                        'border-fuchsia-300 bg-fuchsia-50 text-fuchsia-950 ring-fuchsia-100',
                    ];
                    $tonoPorAula = [];

                    foreach ($horariosDocente->unique('aula_id')->sortBy(fn (array $clase): string => $clase['aula'].'-'.$clase['aula_id'])->values() as $indice => $clase) {
                        $tonoPorAula[$clase['aula_id']] = $tonosAula[$indice % count($tonosAula)];
                    }

                    $franjasHorario = [];

                    for ($minuto = $minutoInicioHorario; $minuto < $minutoFinHorario; $minuto += 15) {
                        $franjasHorario[] = [
                            'minuto' => $minuto,
                            'hora' => sprintf('%02d:%02d', intdiv($minuto, 60), $minuto % 60),
                        ];
                    }
                @endphp

                <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-lg shadow-slate-200/60">
                    <div class="flex flex-col gap-3 border-b border-slate-200 bg-gradient-to-r from-indigo-50 via-white to-cyan-50 px-5 py-5 sm:px-7">
                        <span class="w-fit rounded-full border border-indigo-100 bg-white/80 px-3 py-1 text-xs font-semibold uppercase tracking-wider text-indigo-700">Panel docente</span>
                        <div>
                            <h3 class="text-xl font-bold tracking-tight text-slate-900">Mi horario semanal</h3>
                            <p class="mt-1 text-sm text-slate-600">Consulta tus clases por día, hora, asignatura y aula.</p>
                        </div>
                    </div>

                    <div class="overflow-x-auto p-3 sm:p-5">
                        <div class="min-w-[1120px] rounded-2xl border border-slate-200 bg-slate-50/70 p-2">
                            <div
                                class="grid overflow-hidden rounded-xl bg-white"
                                style="grid-template-columns: 4.5rem repeat(7, minmax(9rem, 1fr)); grid-template-rows: 3.25rem repeat({{ count($franjasHorario) }}, 1.5rem);"
                            >
                                <div class="z-20 flex items-center justify-center border-b border-r border-slate-200 bg-slate-100 text-xs font-bold uppercase tracking-wide text-slate-500" style="grid-column: 1; grid-row: 1">Hora</div>
                                @foreach ($diasSemana as $numeroDia => $nombreDia)
                                    <div class="z-20 flex items-center justify-center border-b border-r border-slate-200 bg-slate-100 px-2 text-sm font-bold text-slate-700" style="grid-column: {{ $numeroDia + 1 }}; grid-row: 1">{{ $nombreDia }}</div>
                                @endforeach

                                @foreach ($franjasHorario as $indiceFranja => $franja)
                                    <div class="z-10 flex justify-center border-b border-r border-slate-200 bg-slate-50 pt-0.5 text-[10px] font-semibold text-slate-500" style="grid-column: 1; grid-row: {{ $indiceFranja + 2 }}">
                                        @if ($franja['minuto'] % 60 === 0)
                                            {{ $franja['hora'] }}
                                        @endif
                                    </div>
                                    @foreach ($diasSemana as $numeroDia => $nombreDia)
                                        <div class="border-b border-r border-slate-100 bg-white" style="grid-column: {{ $numeroDia + 1 }}; grid-row: {{ $indiceFranja + 2 }}"></div>
                                    @endforeach
                                @endforeach

                                @foreach ($horariosDocente as $clase)
                                    @php
                                        [$horaClaseInicio, $minutoClaseInicio] = array_map('intval', explode(':', $clase['inicio']));
                                        [$horaClaseFin, $minutoClaseFin] = array_map('intval', explode(':', $clase['fin']));
                                        $minutosClaseInicio = $horaClaseInicio * 60 + $minutoClaseInicio;
                                        $minutosClaseFin = $horaClaseFin * 60 + $minutoClaseFin;
                                        $filaClaseInicio = intdiv($minutosClaseInicio - $minutoInicioHorario, 15) + 2;
                                        $filasClase = max(1, (int) ceil(($minutosClaseFin - $minutosClaseInicio) / 15));
                                    @endphp
                                    @php $etiquetaClase = $menuInsumos ? 'a' : 'div'; @endphp
                                    <{{ $etiquetaClase }}
                                        @if ($menuInsumos) href="{{ route('navigation.hub', ['navigationItem' => $menuInsumos, 'aula' => $clase['aula_id'], 'asignatura' => $clase['asignatura_id']]) }}" @endif
                                        @class([
                                            'z-10 m-1 flex min-h-0 flex-col justify-center overflow-hidden rounded-xl border border-l-4 px-2.5 py-1.5 shadow-sm ring-1 transition hover:z-30 hover:shadow-md',
                                            'cursor-pointer no-underline' => $menuInsumos !== null,
                                            $tonoPorAula[$clase['aula_id']],
                                        ])
                                        style="grid-column: {{ $clase['dia'] + 1 }}; grid-row: {{ $filaClaseInicio }} / span {{ $filasClase }}"
                                        title="{{ ($diasSemana[$clase['dia']] ?? 'Día').' · '.$clase['inicio'].'–'.$clase['fin'].' · '.$clase['asignatura'].' · '.$clase['aula'].($clase['docente'] !== '' ? ' · '.$clase['docente'] : '') }}"
                                    >
                                        <span class="truncate text-xs font-semibold leading-tight opacity-80">{{ $clase['asignatura'] }}</span>
                                        <span class="mt-0.5 truncate text-sm font-bold leading-tight">{{ $clase['aula'] }}</span>
                                        <span class="mt-0.5 truncate text-[10px] font-medium opacity-75">{{ $clase['inicio'] }}–{{ $clase['fin'] }}</span>
                                    </{{ $etiquetaClase }}>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </section>
            @elseif ($asignaturasYAulasDocente->isNotEmpty())
                <section>
                    <div class="mb-5">
                        <h3 class="text-lg font-semibold text-slate-900">Mis asignaturas y aulas</h3>
                        <p class="mt-1 text-sm text-slate-500">Aún no tienes clases programadas. Estas son las asignaturas y aulas que tienes asignadas.</p>
                    </div>
                    @php
                        $tonosAula = [
                            'border-sky-300 bg-sky-50 text-sky-950',
                            'border-emerald-300 bg-emerald-50 text-emerald-950',
                            'border-amber-300 bg-amber-50 text-amber-950',
                            'border-violet-300 bg-violet-50 text-violet-950',
                            'border-rose-300 bg-rose-50 text-rose-950',
                            'border-cyan-300 bg-cyan-50 text-cyan-950',
                            'border-orange-300 bg-orange-50 text-orange-950',
                            'border-fuchsia-300 bg-fuchsia-50 text-fuchsia-950',
                        ];
                        $tonoPorAula = [];

                        foreach ($asignaturasYAulasDocente->unique('aula_id')->sortBy(fn (array $asignacion): string => $asignacion['aula'].'-'.$asignacion['aula_id'])->values() as $indice => $asignacion) {
                            $tonoPorAula[$asignacion['aula_id']] = $tonosAula[$indice % count($tonosAula)];
                        }
                    @endphp
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($asignaturasYAulasDocente as $asignacion)
                            <article class="rounded-2xl border border-l-4 p-5 shadow-sm {{ $tonoPorAula[$asignacion['aula_id']] }}">
                                <p class="text-xs font-semibold uppercase tracking-wide opacity-70">Asignatura</p>
                                <h4 class="mt-1 text-base font-semibold">{{ $asignacion['asignatura'] }}</h4>
                                <p class="mt-4 text-xs font-semibold uppercase tracking-wide opacity-70">Aula</p>
                                <p class="mt-1 text-lg font-bold">{{ $asignacion['aula'] }}</p>
                            </article>
                        @endforeach
                    </div>
                </section>
            @else
                <div class="rounded-2xl border border-slate-200 bg-white p-6 text-sm text-slate-600 shadow-sm">
                    Aún no tienes asignaturas ni aulas asignadas.
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
