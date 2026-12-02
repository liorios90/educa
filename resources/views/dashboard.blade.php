<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-slate-800">
            Inicio
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-8 px-4 sm:px-6 lg:px-8">
            @if (session('status') === 'estructura-inicial-creada')
                <p class="rounded-2xl border border-green-200 bg-green-50 px-6 py-4 text-sm font-medium text-green-800">
                    La estructura institucional quedó guardada. Puede revisarla en Estructura Institucional.
                </p>
            @endif

            <x-asistente-estructura-inicial />
            <x-establecimiento-inicio />
        </div>
    </div>
</x-app-layout>
