@if ($isSistemas)
    <section class="relative overflow-hidden rounded-3xl border border-slate-200/80 bg-white shadow-sm">
        <div class="landing-mesh pointer-events-none absolute inset-0 opacity-90"></div>
        <div class="landing-grid pointer-events-none absolute inset-0 opacity-40"></div>

        <div class="relative mx-auto flex w-full flex-col items-center justify-center gap-6 px-8 py-12 text-center md:px-12 md:py-16">
            <div class="mx-auto flex h-32 w-32 shrink-0 items-center justify-center overflow-hidden rounded-3xl bg-white shadow-xl shadow-slate-900/5 ring-1 ring-slate-200/80">
                @if ($logoUrl)
                    <img
                        src="{{ $logoUrl }}"
                        alt="Logo de Sistemas"
                        class="h-full w-full object-contain p-3"
                    >
                @else
                    <x-application-logo class="h-16 w-16 fill-current text-indigo-500" />
                @endif
            </div>

            <div class="w-full text-center">
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-indigo-500">Sistemas</p>
                <h1 class="mt-2 text-3xl font-semibold tracking-tight text-slate-900 sm:text-4xl">
                    {{ config('app.name', 'Educa') }}
                </h1>
            </div>
        </div>
    </section>
@elseif ($establecimiento)
    <section class="relative overflow-hidden rounded-3xl border border-slate-200/80 bg-white shadow-sm">
        <div class="landing-mesh pointer-events-none absolute inset-0 opacity-90"></div>
        <div class="landing-grid pointer-events-none absolute inset-0 opacity-40"></div>

        <div class="relative flex flex-col items-center gap-8 px-8 py-12 text-center md:flex-row md:px-12 md:py-16 md:text-left">
            <div class="flex h-32 w-32 shrink-0 items-center justify-center overflow-hidden rounded-3xl bg-white shadow-xl shadow-slate-900/5 ring-1 ring-slate-200/80">
                @if ($logoUrl)
                    <img
                        src="{{ $logoUrl }}"
                        alt="Logo de {{ $establecimiento->nombre }}"
                        class="h-full w-full object-contain p-3"
                    >
                @else
                    <span class="text-3xl font-semibold tracking-tight text-indigo-600">{{ $establecimiento->monograma() }}</span>
                @endif
            </div>

            <div class="min-w-0 flex-1">
                <p class="text-xs font-semibold uppercase tracking-[0.22em] text-indigo-500">Establecimiento</p>
                <h1 class="mt-2 text-3xl font-semibold tracking-tight text-slate-900 sm:text-4xl">
                    {{ $establecimiento->nombre }}
                </h1>
                <p class="mt-3 text-sm text-slate-500">
                    Código AMIE {{ $establecimiento->codigo_amie }}
                    @if (filled($establecimiento->regimen))
                        <span class="px-2 text-slate-300">·</span>
                        Régimen {{ $establecimiento->regimen }}
                    @endif
                </p>
                @if ($ofertaLabel)
                    <p class="mt-2 text-sm font-medium text-slate-600">{{ $ofertaLabel }}</p>
                @endif
                @if ($periodoLabel)
                    <p class="mt-1 text-sm text-slate-500">{{ $periodoLabel }}</p>
                @endif
            </div>
        </div>
    </section>
@else
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="p-6 text-slate-700">
            Bienvenido al panel. Usa el menú para acceder a las secciones de tu rol.
        </div>
    </div>
@endif

@if ($hijos !== null)
    <section class="mt-6">
        <h2 class="text-lg font-semibold text-slate-800">Mis hijos</h2>
        @if ($hijos->isEmpty())
            <p class="mt-3 rounded-2xl border border-slate-200 bg-white px-6 py-8 text-center text-slate-500">
                No encontramos un estudiante vinculado a tu cuenta. Comunícate con el colegio para revisar el registro.
            </p>
        @else
            <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($hijos as $hijo)
                    <article class="flex flex-col rounded-2xl border border-slate-200 bg-white px-5 py-6 shadow-sm">
                        <p class="text-base font-semibold text-slate-800">{{ $hijo['nombre'] }}</p>
                        @if (filled($hijo['aula']))
                            <p class="mt-1 text-sm text-slate-500">{{ $hijo['aula'] }}</p>
                        @endif
                        <div class="mt-4 flex flex-col gap-2">
                            <a href="{{ route('notas.index', ['alumno_id' => $hijo['id']]) }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">Ver notas</a>
                            <a href="{{ route('notas.comportamiento', ['alumno_id' => $hijo['id']]) }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">Comportamiento</a>
                            <a href="{{ route('notas.asistencia', ['alumno_id' => $hijo['id']]) }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">Asistencia</a>
                        </div>
                        <div class="mt-4 flex flex-col gap-2 border-t border-slate-100 pt-4">
                            <p class="text-sm font-medium text-slate-700">Tareas que vencen esta semana</p>
                            @if ($hijo['tareas'] === [])
                                <p class="text-sm text-slate-500">Sin tareas que venzan esta semana.</p>
                            @else
                                @foreach ($hijo['tareas'] as $tarea)
                                    <a href="{{ route('notas.tareas.show', ['tarea' => $tarea['id'], 'alumno_id' => $hijo['id']]) }}" class="flex flex-col gap-1 rounded-xl border border-slate-200 px-3 py-2 transition hover:border-indigo-300 hover:bg-indigo-50">
                                        <p class="text-sm font-semibold text-slate-800">{{ $tarea['nombre'] }}</p>
                                        <p class="text-sm text-slate-500">{{ $tarea['asignatura'] }} · Vence el {{ $tarea['vence'] }}</p>
                                    </a>
                                @endforeach
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
@endif

@if ($tareasSemana !== null)
    <section class="mt-6">
        <article class="rounded-2xl border border-slate-200 bg-white px-5 py-6 shadow-sm">
            <h2 class="text-lg font-semibold text-slate-800">Tareas de esta semana</h2>
            @if ($tareasSemana->isEmpty())
                <p class="mt-3 text-sm text-slate-500">No tienes tareas que venzan esta semana.</p>
            @else
                <ul class="mt-4 flex flex-col gap-3">
                    @foreach ($tareasSemana as $tarea)
                        <li>
                            <a href="{{ route('alumno.tareas.show', $tarea['id']) }}" class="block rounded-xl border border-slate-200 px-4 py-3 transition hover:border-indigo-300 hover:bg-indigo-50">
                                <p class="text-sm font-semibold text-slate-800">{{ $tarea['nombre'] }}</p>
                                <p class="mt-1 text-sm text-slate-500">{{ $tarea['asignatura'] }} · Vence el {{ $tarea['vence'] }}</p>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </article>
    </section>
@endif
