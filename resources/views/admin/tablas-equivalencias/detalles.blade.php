@php
    $erroresAlta = $errors->getBag('equivalencia-detalle-create');
    $ayudaExigeObservacion = 'Si la nota es negativa, hay que poner una observación que explique por qué se tiene esa nota.';
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold text-slate-800">Detalle de equivalencia</h2>
                <p class="mt-1 text-sm text-slate-500">{{ $equivalencia->nombre }}</p>
            </div>
            <a href="{{ route('Admin.tablas-equivalencias.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold">Volver a tablas</a>
        </div>
    </x-slot>

    <div class="py-8" x-data="{}">
        <div class="mx-auto max-w-7xl space-y-5 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <p class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">Detalle guardado correctamente.</p>
            @endif
            @if ($errors->any())
                <p class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</p>
            @endif

            @if ($equivalencia->esComportamiento())
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <p class="max-w-3xl rounded-xl border border-slate-200 bg-white px-5 py-4 text-sm leading-6 text-slate-600">Tabla de comportamiento. Cada calificación tiene un código, una descripción y un valor jerárquico: el número más alto es el mejor cumplimiento.</p>
                    <x-primary-button type="button" x-on:click="$dispatch('open-modal', 'equivalencia-detalle-create')">Agregar</x-primary-button>
                </div>

                <x-modal name="equivalencia-detalle-create" maxWidth="2xl" :show="$erroresAlta->isNotEmpty()" focusable>
                    <form method="POST" action="{{ route('Admin.tablas-equivalencias.detalles.store', $equivalencia) }}" class="p-6">
                        @csrf
                        <h3 class="text-lg font-semibold text-slate-900">Agregar calificación</h3>
                        <p class="mt-1 text-sm text-slate-500">Completa los datos y guarda la calificación en la tabla.</p>

                        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <x-input-label for="nuevo_valor" value="Código" />
                                <x-text-input id="nuevo_valor" name="valor" required maxlength="100" class="mt-1 block w-full" :value="old('valor')" />
                                <x-input-error class="mt-1" :messages="$erroresAlta->get('valor')" />
                            </div>
                            <div>
                                <x-input-label for="nuevo_nombre" value="Nombre" />
                                <x-text-input id="nuevo_nombre" name="nombre" required maxlength="255" class="mt-1 block w-full" :value="old('nombre')" />
                                <x-input-error class="mt-1" :messages="$erroresAlta->get('nombre')" />
                            </div>
                            <div>
                                <x-input-label for="nuevo_jerarquia" value="Valor jerárquico" />
                                <x-text-input id="nuevo_jerarquia" name="jerarquia" type="number" min="1" max="99" required class="mt-1 block w-full" :value="old('jerarquia')" />
                                <x-input-error class="mt-1" :messages="$erroresAlta->get('jerarquia')" />
                            </div>
                            <div class="flex flex-wrap items-center gap-4 self-end pb-2">
                                <label class="group relative flex cursor-help items-center gap-2 text-sm text-slate-700" title="{{ $ayudaExigeObservacion }}">
                                    <input type="hidden" name="exige_observacion" value="0">
                                    <input id="nuevo_exige" type="checkbox" name="exige_observacion" value="1" @checked(old('exige_observacion') == '1') class="rounded border-slate-300 text-indigo-600">
                                    Exige observación
                                    <span class="pointer-events-none absolute bottom-full left-0 z-10 mb-2 hidden w-64 rounded-lg bg-slate-800 px-3 py-2 text-xs font-normal leading-5 text-white shadow-lg group-hover:block">{{ $ayudaExigeObservacion }}</span>
                                </label>
                                <label class="flex items-center gap-2 text-sm text-slate-700">
                                    <input type="hidden" name="activo" value="0">
                                    <input id="nuevo_activo" type="checkbox" name="activo" value="1" @checked(old('activo', '1') == '1') class="rounded border-slate-300 text-indigo-600">
                                    Activo
                                </label>
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label for="nuevo_descripcion" value="Descripción" />
                                <textarea id="nuevo_descripcion" name="descripcion" rows="3" required class="mt-1 w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('descripcion') }}</textarea>
                                <x-input-error class="mt-1" :messages="$erroresAlta->get('descripcion')" />
                            </div>
                        </div>

                        <div class="mt-6 flex justify-end gap-2">
                            <x-secondary-button type="button" x-on:click="$dispatch('close-modal', 'equivalencia-detalle-create')">Cancelar</x-secondary-button>
                            <x-primary-button>Guardar</x-primary-button>
                        </div>
                    </form>
                </x-modal>

                <section class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-slate-600">
                            <tr>
                                <th class="px-4 py-3">Código</th>
                                <th class="px-4 py-3">Nombre</th>
                                <th class="px-4 py-3">Valor jerárquico</th>
                                <th class="px-4 py-3">Descripción</th>
                                <th class="px-4 py-3">Activo</th>
                                <th class="px-4 py-3">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($equivalencia->detalles as $detalle)
                                <tr>
                                    <td colspan="6" class="p-0">
                                        <form method="POST" action="{{ route('Admin.tablas-equivalencias.detalles.update', [$equivalencia, $detalle]) }}" class="grid grid-cols-1 gap-3 p-4 md:grid-cols-6 md:items-end">
                                            @csrf
                                            @method('patch')
                                            <input name="valor" required maxlength="100" value="{{ $detalle->valor }}" class="rounded-lg border-slate-300 text-sm"/>
                                            <input name="nombre" required maxlength="255" value="{{ $detalle->nombre }}" class="rounded-lg border-slate-300 text-sm"/>
                                            <input name="jerarquia" type="number" min="1" max="99" required value="{{ $detalle->jerarquia }}" class="rounded-lg border-slate-300 text-sm"/>
                                            <input name="descripcion" required value="{{ $detalle->descripcion }}" class="rounded-lg border-slate-300 text-sm"/>
                                            <label class="flex items-center gap-2"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" @checked($detalle->activo) class="rounded border-slate-300 text-indigo-600">Activo</label>
                                            <div class="flex flex-col items-start gap-2">
                                                <label class="group relative flex cursor-help items-center gap-2" title="{{ $ayudaExigeObservacion }}">
                                                    <input type="hidden" name="exige_observacion" value="0">
                                                    <input type="checkbox" name="exige_observacion" value="1" @checked($detalle->exige_observacion) class="rounded border-slate-300 text-indigo-600">
                                                    Exige observación
                                                    <span class="pointer-events-none absolute bottom-full left-0 z-10 mb-2 hidden w-64 rounded-lg bg-slate-800 px-3 py-2 text-xs font-normal leading-5 text-white shadow-lg group-hover:block">{{ $ayudaExigeObservacion }}</span>
                                                </label>
                                                <div class="flex gap-3">
                                                    <button class="text-indigo-600">Guardar</button>
                                                    <button form="delete-detalle-{{ $detalle->id }}" class="text-red-600" onclick="return confirm('¿Eliminar esta calificación?')">Eliminar</button>
                                                </div>
                                            </div>
                                        </form>
                                        <form id="delete-detalle-{{ $detalle->id }}" method="POST" action="{{ route('Admin.tablas-equivalencias.detalles.destroy', [$equivalencia, $detalle]) }}" class="hidden">
                                            @csrf
                                            @method('delete')
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">Aún no hay calificaciones.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </section>
            @else
                <div class="flex justify-end">
                    <x-primary-button type="button" x-on:click="$dispatch('open-modal', 'equivalencia-detalle-create')">Agregar</x-primary-button>
                </div>

                <x-modal name="equivalencia-detalle-create" maxWidth="2xl" :show="$erroresAlta->isNotEmpty()" focusable>
                    <form method="POST" action="{{ route('Admin.tablas-equivalencias.detalles.store', $equivalencia) }}" class="p-6">
                        @csrf
                        <h3 class="text-lg font-semibold text-slate-900">Agregar detalle</h3>
                        <p class="mt-1 text-sm text-slate-500">Completa los datos y guarda el detalle en la tabla.</p>

                        <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <x-input-label for="nuevo_nombre" value="Nombre" />
                                <x-text-input id="nuevo_nombre" name="nombre" required maxlength="255" class="mt-1 block w-full" :value="old('nombre')" />
                                <x-input-error class="mt-1" :messages="$erroresAlta->get('nombre')" />
                            </div>
                            <div>
                                <x-input-label for="nuevo_valor" value="Valor (texto)" />
                                <x-text-input id="nuevo_valor" name="valor" maxlength="100" class="mt-1 block w-full" :value="old('valor')" />
                                <x-input-error class="mt-1" :messages="$erroresAlta->get('valor')" />
                            </div>
                            <div>
                                <x-input-label for="nuevo_minimo" value="Mínimo" />
                                <x-text-input id="nuevo_minimo" name="minimo" type="number" step="0.01" class="mt-1 block w-full" :value="old('minimo')" />
                                <x-input-error class="mt-1" :messages="$erroresAlta->get('minimo')" />
                            </div>
                            <div>
                                <x-input-label for="nuevo_maximo" value="Máximo" />
                                <x-text-input id="nuevo_maximo" name="maximo" type="number" step="0.01" class="mt-1 block w-full" :value="old('maximo')" />
                                <x-input-error class="mt-1" :messages="$erroresAlta->get('maximo')" />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label for="nuevo_descripcion" value="Descripción" />
                                <textarea id="nuevo_descripcion" name="descripcion" rows="3" class="mt-1 w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('descripcion') }}</textarea>
                                <x-input-error class="mt-1" :messages="$erroresAlta->get('descripcion')" />
                            </div>
                            <label class="flex items-center gap-2 text-sm text-slate-700">
                                <input type="hidden" name="activo" value="0">
                                <input id="nuevo_activo" type="checkbox" name="activo" value="1" @checked(old('activo', '1') == '1') class="rounded border-slate-300 text-indigo-600">
                                Activo
                            </label>
                        </div>

                        <div class="mt-6 flex justify-end gap-2">
                            <x-secondary-button type="button" x-on:click="$dispatch('close-modal', 'equivalencia-detalle-create')">Cancelar</x-secondary-button>
                            <x-primary-button>Guardar</x-primary-button>
                        </div>
                    </form>
                </x-modal>

                <section class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-slate-600">
                            <tr>
                                <th class="px-4 py-3">Nombre</th>
                                <th class="px-4 py-3">Valor</th>
                                <th class="px-4 py-3">Mínimo</th>
                                <th class="px-4 py-3">Máximo</th>
                                <th class="px-4 py-3">Activo</th>
                                <th class="px-4 py-3">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($equivalencia->detalles as $detalle)
                                <tr>
                                    <td colspan="6" class="p-0">
                                        <form method="POST" action="{{ route('Admin.tablas-equivalencias.detalles.update', [$equivalencia, $detalle]) }}" class="grid grid-cols-1 gap-3 p-4 md:grid-cols-6 md:items-end">
                                            @csrf
                                            @method('patch')
                                            <input name="nombre" required maxlength="255" value="{{ $detalle->nombre }}" class="rounded-lg border-slate-300 text-sm"/>
                                            <input name="valor" maxlength="100" value="{{ $detalle->valor }}" class="rounded-lg border-slate-300 text-sm"/>
                                            <input name="minimo" type="number" step="0.01" value="{{ $detalle->minimo }}" class="rounded-lg border-slate-300 text-sm"/>
                                            <input name="maximo" type="number" step="0.01" value="{{ $detalle->maximo }}" class="rounded-lg border-slate-300 text-sm"/>
                                            <label class="flex items-center gap-2"><input type="hidden" name="activo" value="0"><input type="checkbox" name="activo" value="1" @checked($detalle->activo) class="rounded border-slate-300 text-indigo-600">Activo</label>
                                            <div class="flex gap-3">
                                                <button class="text-indigo-600">Guardar</button>
                                                <button form="delete-detalle-{{ $detalle->id }}" class="text-red-600" onclick="return confirm('¿Eliminar este detalle?')">Eliminar</button>
                                            </div>
                                            <div class="md:col-span-6">
                                                <label class="text-xs text-slate-500">Descripción</label>
                                                <input name="descripcion" value="{{ $detalle->descripcion }}" class="w-full rounded-lg border-slate-300 text-sm"/>
                                            </div>
                                        </form>
                                        <form id="delete-detalle-{{ $detalle->id }}" method="POST" action="{{ route('Admin.tablas-equivalencias.detalles.destroy', [$equivalencia, $detalle]) }}" class="hidden">
                                            @csrf
                                            @method('delete')
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">Aún no hay detalles.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
