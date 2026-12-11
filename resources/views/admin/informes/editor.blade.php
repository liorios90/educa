<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-xl font-semibold leading-tight text-slate-800">{{ $informe ? 'Modificar informe' : 'Nuevo informe' }}</h2>
            <p class="mt-1 text-sm text-slate-500">Oculta, muestra y mueve los campos. La presentación de la derecha se actualiza al momento.</p>
        </div>
    </x-slot>

    <div class="py-8 print:py-0">
        <div class="mx-auto max-w-screen-2xl px-4 sm:px-6 lg:px-8 print:max-w-none print:px-0">
            <form
                method="POST"
                action="{{ $informe ? route('Admin.informes.update', $informe) : route('Admin.informes.store') }}"
                class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2"
                x-data="editorInforme(@js($config))"
                x-on:submit="prepararEnvio()"
            >
                @csrf
                @if ($informe)
                    @method('put')
                @endif

                <div class="flex flex-col gap-6 print:hidden">
                    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <label for="nombre" class="block text-sm font-medium text-slate-700">Nombre del informe</label>
                        <input
                            id="nombre"
                            name="nombre"
                            type="text"
                            required
                            maxlength="120"
                            x-model="nombre"
                            class="mt-2 block w-full rounded-lg border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                        <x-input-error class="mt-2" :messages="$errors->get('nombre')" />
                        <p class="mt-2 text-xs text-slate-500">Se guarda con este nombre. La libreta parcial, la libreta quimestral, el certificado de promoción y la libreta final no se modifican.</p>
                        <label class="mt-4 flex items-center gap-2 text-sm text-slate-700">
                            <input type="hidden" name="activo" value="0">
                            <input
                                type="checkbox"
                                name="activo"
                                value="1"
                                class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                x-model="activo"
                            >
                            Activo. Si está marcado, Secretaría lo ve en Reportes.
                        </label>
                    </section>

                    <fieldset class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                        <legend class="text-sm font-medium text-slate-700">Basado en</legend>
                        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <template x-for="opcion in bases" :key="opcion.value">
                                <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700">
                                    <input
                                        type="radio"
                                        name="base"
                                        class="border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                        :value="opcion.value"
                                        :checked="base === opcion.value"
                                        :disabled="fijo"
                                        @change="cambiarBase(opcion.value)"
                                    >
                                    <span x-text="opcion.label"></span>
                                </label>
                            </template>
                        </div>
                        <p class="mt-2 text-xs text-slate-500" x-show="fijo" x-cloak>La base no cambia después de guardar. Crea otro informe si necesitas partir de un reporte distinto.</p>
                        <x-input-error class="mt-2" :messages="$errors->get('base')" />
                    </fieldset>

                    <div class="flex flex-col gap-4">
                        <template x-for="(bloque, indiceBloque) in bloques" :key="bloque.clave">
                            <section
                                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                                @dragover.prevent
                                @drop.prevent="soltarBloque(indiceBloque)"
                            >
                                <div class="flex flex-wrap items-center gap-3">
                                    <button
                                        type="button"
                                        draggable="true"
                                        class="cursor-grab rounded-lg border border-slate-300 px-2 py-1 text-xs font-medium text-slate-600"
                                        title="Mover sección"
                                        @dragstart.stop="iniciarBloque(indiceBloque, $event)"
                                    >Mover</button>
                                    <h3 class="text-sm font-semibold text-slate-800" x-text="bloque.editor"></h3>
                                    <label class="ml-auto flex items-center gap-2 text-sm text-slate-700">
                                        <input type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" x-model="bloque.visible">
                                        Mostrar
                                    </label>
                                </div>
                                <p class="mt-2 text-xs text-slate-500" x-text="ayuda(bloque)"></p>
                                <label class="mt-3 block text-xs font-medium text-slate-600" x-show="bloque.muestra_titulo" x-cloak>
                                    Título de la sección
                                    <input type="text" maxlength="500" x-model="bloque.titulo" class="mt-1 block w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                </label>

                                <div class="mt-4 flex flex-col gap-2">
                                    <template x-for="(campo, indiceCampo) in bloque.campos" :key="campo.clave">
                                        <div
                                            class="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 px-3 py-2"
                                            :class="campo.visible ? 'bg-white' : 'bg-slate-50'"
                                            @dragover.prevent
                                            @drop.prevent.stop="soltarCampo(indiceBloque, indiceCampo)"
                                        >
                                            <button
                                                type="button"
                                                draggable="true"
                                                class="cursor-grab rounded-md border border-slate-300 px-2 py-1 text-xs font-medium text-slate-600"
                                                title="Mover campo"
                                                @dragstart.stop="iniciarCampo(indiceBloque, indiceCampo, $event)"
                                            >Mover</button>
                                            <input type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" x-model="campo.visible" :aria-label="'Mostrar ' + campo.titulo">
                                            <input type="text" maxlength="500" x-model="campo.titulo" class="min-w-0 flex-1 rounded-lg border-slate-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                            <span class="text-xs text-slate-400" x-show="! campo.visible" x-cloak>Oculto</span>
                                        </div>
                                    </template>
                                </div>
                            </section>
                        </template>
                    </div>

                    <x-input-error class="mt-2" :messages="$errors->get('bloques')" />

                    <input type="hidden" name="bloques" x-ref="diseno">

                    <div class="flex items-center gap-3">
                        <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Guardar informe</button>
                        <a href="{{ route('Admin.informes.index') }}" class="text-sm text-slate-600 hover:text-slate-900">Cancelar</a>
                        <button type="button" class="text-sm font-medium text-slate-700 hover:text-slate-900" onclick="window.print()">Imprimir presentación</button>
                    </div>
                </div>

                <aside class="lg:sticky lg:top-4 print:static">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500 print:hidden">Presentación preliminar</p>
                    <article class="rounded-2xl border border-slate-300 bg-white p-6 shadow-sm print:rounded-none print:border-0 print:shadow-none">
                        <template x-for="bloque in bloques" :key="'vista-' + bloque.clave">
                            <section class="mt-4 first:mt-0" x-show="bloque.visible" x-cloak>
                                <h3 class="mb-2 text-sm font-semibold text-slate-800" x-show="bloque.muestra_titulo" x-text="bloque.titulo"></h3>

                                <div x-show="bloque.disposicion === 'lista'" class="flex flex-col gap-1 text-sm" :class="bloque.clave === 'encabezado' ? 'text-center' : ''">
                                    <template x-for="campo in bloque.campos" :key="bloque.clave + '-' + campo.clave">
                                        <div x-show="campo.visible">
                                            <div x-show="campo.modo === 'logo'" class="mx-auto flex h-14 w-14 items-center justify-center rounded border border-dashed border-slate-300 text-[10px] uppercase text-slate-400">Logo</div>
                                            <p x-show="campo.modo === 'texto'" x-text="campo.titulo"></p>
                                            <p x-show="campo.modo === 'etiqueta'"><span class="font-semibold text-slate-700" x-text="campo.titulo + ':'"></span> <span x-text="campo.ejemplo"></span></p>
                                        </div>
                                    </template>
                                </div>

                                <div
                                    x-show="bloque.disposicion === 'grid'"
                                    class="grid grid-cols-1 gap-3"
                                    :class="bloque.columnas === 3 ? 'sm:grid-cols-3' : 'sm:grid-cols-2'"
                                >
                                    <template x-for="campo in bloque.campos" :key="bloque.clave + '-g-' + campo.clave">
                                        <div x-show="campo.visible">
                                            <p x-show="campo.firma" class="border-t border-slate-400 pt-2 text-center text-xs text-slate-600" x-text="campo.titulo"></p>
                                            <p x-show="! campo.firma && campo.modo === 'texto'" class="text-sm" x-text="campo.titulo"></p>
                                            <p x-show="! campo.firma && campo.modo !== 'texto'" class="text-sm"><span class="font-semibold text-slate-700" x-text="campo.titulo + ':'"></span> <span x-text="campo.ejemplo"></span></p>
                                        </div>
                                    </template>
                                </div>

                                <div x-show="bloque.disposicion === 'tabla'" class="overflow-x-auto">
                                    <p class="text-sm text-slate-500" x-show="visibles(bloque).length === 0">Sin columnas visibles</p>
                                    <table x-show="visibles(bloque).length > 0" class="min-w-full divide-y divide-slate-200 text-sm">
                                        <thead class="bg-slate-50">
                                            <tr>
                                                <template x-for="campo in visibles(bloque)" :key="bloque.clave + '-h-' + campo.clave">
                                                    <th class="px-2 py-2 text-left font-semibold text-slate-700" x-text="campo.titulo"></th>
                                                </template>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <tr>
                                                <template x-for="campo in visibles(bloque)" :key="bloque.clave + '-a-' + campo.clave">
                                                    <td class="px-2 py-2 text-slate-800" x-text="campo.ejemplo"></td>
                                                </template>
                                            </tr>
                                            <tr x-show="tieneSegundaFila(bloque)">
                                                <template x-for="campo in visibles(bloque)" :key="bloque.clave + '-b-' + campo.clave">
                                                    <td class="px-2 py-2 text-slate-800" x-text="campo.ejemplo_2"></td>
                                                </template>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        </template>
                    </article>
                </aside>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('editorInforme', (config) => ({
                nombre: config.nombre,
                activo: config.activo,
                base: config.base,
                fijo: config.fijo,
                bases: config.bases,
                catalogo: config.catalogo,
                bloques: config.bloques,
                arrastre: null,
                cambiarBase(valor) {
                    if (this.fijo) {
                        return;
                    }

                    this.base = valor;
                    this.bloques = JSON.parse(JSON.stringify(this.catalogo[valor]));
                },
                ayuda(bloque) {
                    if (bloque.disposicion === 'grid') {
                        return 'Cuadrícula de ' + bloque.columnas + ' columnas. El orden va de izquierda a derecha y de arriba hacia abajo.';
                    }

                    if (bloque.disposicion === 'tabla') {
                        return 'Tabla. El orden de los campos es el orden de las columnas.';
                    }

                    return 'Lista. El orden es de arriba hacia abajo.';
                },
                visibles(bloque) {
                    return bloque.campos.filter((campo) => campo.visible);
                },
                tieneSegundaFila(bloque) {
                    return this.visibles(bloque).some((campo) => campo.ejemplo_2);
                },
                iniciarBloque(indice, evento) {
                    this.arrastre = { tipo: 'bloque', indice };
                    evento.dataTransfer.effectAllowed = 'move';
                },
                iniciarCampo(bloque, campo, evento) {
                    this.arrastre = { tipo: 'campo', bloque, campo };
                    evento.dataTransfer.effectAllowed = 'move';
                },
                soltarBloque(destino) {
                    if (! this.arrastre || this.arrastre.tipo !== 'bloque') {
                        return;
                    }

                    this.mover(this.bloques, this.arrastre.indice, destino);
                    this.arrastre = null;
                },
                soltarCampo(bloque, destino) {
                    if (! this.arrastre || this.arrastre.tipo !== 'campo' || this.arrastre.bloque !== bloque) {
                        return;
                    }

                    this.mover(this.bloques[bloque].campos, this.arrastre.campo, destino);
                    this.arrastre = null;
                },
                mover(lista, origen, destino) {
                    if (origen === destino) {
                        return;
                    }

                    const [item] = lista.splice(origen, 1);
                    lista.splice(origen < destino ? destino - 1 : destino, 0, item);
                },
                prepararEnvio() {
                    this.$refs.diseno.value = JSON.stringify(this.bloques.map((bloque) => ({
                        clave: bloque.clave,
                        titulo: bloque.titulo,
                        visible: bloque.visible,
                        campos: bloque.campos.map((campo) => ({
                            clave: campo.clave,
                            titulo: campo.titulo,
                            visible: campo.visible,
                        })),
                    })));
                },
            }));
        });
    </script>
</x-app-layout>
