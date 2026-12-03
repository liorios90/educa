<x-app-layout>
    <x-slot name="header">
        <div>
            <a href="{{ route('dashboard') }}" class="text-sm font-medium text-indigo-700 hover:text-indigo-900">← Inicio</a>
            <h2 class="mt-1 text-xl font-semibold leading-tight text-slate-800">{{ $tarea->nombre }}</h2>
            <p class="mt-1 text-sm text-slate-500">
                {{ trim(($alumno->persona?->apellidos ?? '').' '.($alumno->persona?->nombres ?? '')) }}
                · {{ $tarea->asignatura?->nombre() }}
                · Vence el {{ $tarea->fecha_fin?->format('d/m/Y') }}
            </p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <article class="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <p class="text-sm text-slate-500">Del {{ $tarea->fecha_inicio?->format('d/m/Y') }} al {{ $tarea->fecha_fin?->format('d/m/Y') }}</p>
                <div class="prose max-w-none text-sm text-slate-800">{!! $tarea->descripcion !!}</div>
                @if ($tarea->contenido_tipo === \App\Enums\TipoContenidoTarea::Texto && $tarea->contenido_texto)
                    <p class="whitespace-pre-wrap rounded-lg bg-slate-50 p-4 text-sm text-slate-700">{{ $tarea->contenido_texto }}</p>
                @elseif ($tarea->contenido_tipo === \App\Enums\TipoContenidoTarea::Url && $tarea->contenido_url)
                    <p class="text-sm">
                        <a class="font-medium text-indigo-700 hover:text-indigo-900" href="{{ $tarea->contenido_url }}" target="_blank" rel="noopener noreferrer">{{ $tarea->contenido_url }}</a>
                    </p>
                @elseif ($tarea->contenido_path)
                    <p class="text-sm">
                        <a class="font-medium text-indigo-700 hover:text-indigo-900" href="{{ route('notas.tareas.archivo', ['tarea' => $tarea, 'alumno_id' => $alumno->id]) }}">Ver {{ $tarea->contenido_nombre }}</a>
                    </p>
                @endif
            </article>
        </div>
    </div>
</x-app-layout>
