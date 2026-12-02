<section class="overflow-hidden rounded-3xl border border-slate-200/80 bg-white shadow-sm">
    <div class="border-b border-slate-100 bg-slate-50/80 px-6 py-5 sm:px-8">
        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-indigo-500">Primer ingreso</p>
        <h2 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Asistente de estructura</h2>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-600">
            Esta jornada todavía no tiene estructura institucional.
            @if ($ofertaEtiqueta !== '')
                Recorra los pasos para dejar lista la oferta {{ $ofertaEtiqueta }}.
            @endif
            Después podrá ajustarla desde el menú Estructura Institucional.
        </p>
    </div>

    @if ($catalogo === [])
        <p class="px-6 py-8 text-sm text-slate-500 sm:px-8">
            Sistemas aún no ha definido el catálogo nacional de niveles, subniveles y grados.
        </p>
    @else
        <form
            method="POST"
            action="{{ route('Admin.asistente-estructura.store') }}"
            class="px-6 py-6 sm:px-8"
            x-data="asistenteEstructuraInicial(@js($estado))"
            x-on:submit="enviar($event)"
        >
            @csrf
            <input type="hidden" name="paso" x-bind:value="paso">

            <div class="hidden">
                @foreach ($catalogo as $nivel)
                    @foreach ($nivel['subniveles'] as $subnivel)
                        <span
                            data-marker="subnivel"
                            data-id="{{ $subnivel['id'] }}"
                            data-nivel-id="{{ $nivel['id'] }}"
                            data-usa-ambitos="{{ $subnivel['usa_ambitos'] ? '1' : '0' }}"
                            data-tiene-catalogo="{{ $subnivel['tiene_catalogo'] ? '1' : '0' }}"
                        ></span>
                        @foreach ($subnivel['grados'] as $grado)
                            <span data-marker="grado" data-id="{{ $grado['id'] }}" data-subnivel-id="{{ $subnivel['id'] }}"></span>
                        @endforeach
                        @foreach ($subnivel['areas'] as $area)
                            <span data-marker="area" data-id="{{ $area['id'] }}" data-subnivel-id="{{ $subnivel['id'] }}"></span>
                            @foreach ($area['asignaturas'] as $asignatura)
                                <span data-marker="asignatura" data-id="{{ $asignatura['id'] }}" data-subnivel-id="{{ $subnivel['id'] }}"></span>
                            @endforeach
                        @endforeach
                    @endforeach
                @endforeach
            </div>

            @if ($errors->any())
                <div class="mb-5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    <ul class="space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-slate-500">
                    Paso <span x-text="pasos().findIndex((item) => item.id === paso) + 1"></span>
                    de <span x-text="pasos().length"></span>
                </p>
                <ol class="flex flex-wrap gap-2">
                    <template x-for="(item, index) in pasos()" :key="item.id">
                        <li>
                            <button
                                type="button"
                                class="rounded-full px-3 py-1 text-xs font-semibold"
                                x-bind:class="paso === item.id ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600'"
                                x-on:click="ir(item.id)"
                                x-text="(index + 1) + '. ' + item.titulo"
                            ></button>
                        </li>
                    </template>
                </ol>
            </div>

            <p class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" x-show="aviso" x-text="aviso" x-cloak></p>

            <div class="mt-6" x-show="paso === 'nivel'" x-cloak>
                <h3 class="text-lg font-semibold text-slate-900">Elija el nivel</h3>
                <p class="mt-2 text-sm leading-6 text-slate-600">
                    Elija los niveles que ofrece esta jornada. Puede marcar más de uno.
                    El listado sale del catálogo ministerial; aquí indica cuáles tiene su establecimiento.
                </p>
                <div class="mt-4 grid gap-3">
                    @foreach ($catalogo as $nivel)
                        <label class="flex cursor-pointer gap-3 rounded-2xl border border-slate-200 p-4 hover:border-slate-300">
                            <input
                                type="checkbox"
                                class="mt-1 rounded border-slate-300 text-slate-900"
                                value="{{ $nivel['id'] }}"
                                x-model="niveles"
                                x-on:change="podar()"
                            >
                            <span>
                                <span class="block font-semibold text-slate-900">{{ $nivel['nombre'] }}</span>
                                @if (filled($nivel['siglas']))
                                    <span class="mt-1 block text-xs font-medium uppercase tracking-wide text-slate-400">{{ $nivel['siglas'] }}</span>
                                @endif
                                @if (filled($nivel['descripcion']))
                                    <span class="mt-1 block text-sm text-slate-500">{{ $nivel['descripcion'] }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="mt-6" x-show="paso === 'subnivel'" x-cloak>
                <h3 class="text-lg font-semibold text-slate-900">Elija el subnivel</h3>
                <p class="mt-2 text-sm leading-6 text-slate-600">
                    Elija los subniveles de los niveles marcados. Si el subnivel está organizado por áreas,
                    el asistente continúa en Áreas y asignaturas. Si está organizado por ámbitos,
                    continúa en Ámbitos y destrezas.
                </p>
                <div class="mt-4 flex flex-col gap-5">
                    @foreach ($catalogo as $nivel)
                        <div x-show="seleccionado(niveles, '{{ $nivel['id'] }}')" x-cloak>
                            <p class="text-sm font-semibold text-slate-800">{{ $nivel['nombre'] }}</p>
                            <div class="mt-2 grid gap-3">
                                @foreach ($nivel['subniveles'] as $subnivel)
                                    <label class="flex cursor-pointer gap-3 rounded-2xl border border-slate-200 p-4">
                                        <input
                                            type="checkbox"
                                            class="mt-1 rounded border-slate-300 text-slate-900"
                                            value="{{ $subnivel['id'] }}"
                                            x-model="subniveles"
                                            x-on:change="podar()"
                                        >
                                        <span>
                                            <span class="flex flex-wrap items-center gap-2">
                                                <span class="font-semibold text-slate-900">{{ $subnivel['nombre'] }}</span>
                                                <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $subnivel['usa_ambitos'] ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600' }}">
                                                    {{ $subnivel['usa_ambitos'] ? 'Por ámbitos' : 'Por áreas' }}
                                                </span>
                                            </span>
                                            @if (filled($subnivel['descripcion']))
                                                <span class="mt-1 block text-sm text-slate-500">{{ $subnivel['descripcion'] }}</span>
                                            @endif
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="mt-6" x-show="paso === 'grado'" x-cloak>
                <h3 class="text-lg font-semibold text-slate-900">Elija el grado</h3>
                <p class="mt-2 text-sm leading-6 text-slate-600">
                    Marque los grados que ofrece cada subnivel. El nombre oficial se usa en los reportes.
                    Si en el plantel usan otro nombre, escríbalo en Nombre en el establecimiento.
                    Puede hacer lo mismo con el subnivel.
                </p>
                <div class="mt-4 flex flex-col gap-5">
                    @foreach ($catalogo as $nivel)
                        @foreach ($nivel['subniveles'] as $subnivel)
                            <section class="rounded-2xl border border-slate-200 p-4" x-show="seleccionado(subniveles, '{{ $subnivel['id'] }}')" x-cloak>
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                                    <div>
                                        <p class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ $nivel['nombre'] }}</p>
                                        <h4 class="font-semibold text-slate-900">{{ $subnivel['nombre'] }}</h4>
                                    </div>
                                    <div class="w-full sm:max-w-xs" x-show="seleccionado(subniveles, '{{ $subnivel['id'] }}')">
                                        <label class="block text-xs text-slate-500" for="nombre-subnivel-{{ $subnivel['id'] }}">Nombre en el establecimiento</label>
                                        <input
                                            id="nombre-subnivel-{{ $subnivel['id'] }}"
                                            type="text"
                                            maxlength="150"
                                            class="mt-1 block w-full rounded-md border-slate-300 text-sm"
                                            x-bind:name="seleccionado(subniveles, '{{ $subnivel['id'] }}') ? 'nombre_subniveles[{{ $subnivel['id'] }}]' : null"
                                            x-model="nombresSubniveles['{{ $subnivel['id'] }}']"
                                        >
                                    </div>
                                </div>
                                <div class="mt-4 grid gap-3">
                                    @foreach ($subnivel['grados'] as $grado)
                                        <div class="rounded-xl bg-slate-50 p-3">
                                            <label class="flex cursor-pointer gap-3">
                                                <input
                                                    type="checkbox"
                                                    class="mt-1 rounded border-slate-300 text-slate-900"
                                                    name="grados[]"
                                                    value="{{ $grado['id'] }}"
                                                    x-model="grados"
                                                    x-on:change="podar()"
                                                >
                                                <span>
                                                    <span class="font-medium text-slate-900">{{ $grado['nombre'] }}</span>
                                                    @if (filled($grado['descripcion']))
                                                        <span class="mt-1 block text-sm text-slate-500">{{ $grado['descripcion'] }}</span>
                                                    @endif
                                                </span>
                                            </label>
                                            <div class="mt-3 pl-7" x-show="seleccionado(grados, '{{ $grado['id'] }}')" x-cloak>
                                                <label class="block text-xs text-slate-500" for="nombre-grado-{{ $grado['id'] }}">Nombre en el establecimiento</label>
                                                <input
                                                    id="nombre-grado-{{ $grado['id'] }}"
                                                    type="text"
                                                    maxlength="150"
                                                    class="mt-1 block w-full rounded-md border-slate-300 text-sm"
                                                    x-bind:name="seleccionado(grados, '{{ $grado['id'] }}') ? 'nombre_grados[{{ $grado['id'] }}]' : null"
                                                    x-model="nombresGrados['{{ $grado['id'] }}']"
                                                >
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach
                    @endforeach
                </div>
            </div>

            @foreach ([false, true] as $porAmbitos)
                <div class="mt-6" x-show="paso === '{{ $porAmbitos ? 'ambitos' : 'areas' }}'" x-cloak>
                    <h3 class="text-lg font-semibold text-slate-900">
                        {{ $porAmbitos ? 'Ámbitos y destrezas' : 'Áreas y asignaturas' }}
                    </h3>
                    @if ($porAmbitos)
                        <p class="mt-2 text-sm leading-6 text-slate-600">
                            Estos subniveles se organizan por ámbitos. Marque los ámbitos del catálogo ministerial
                            y los grados en los que se trabajan. Las destrezas del catálogo quedan disponibles al marcar el ámbito.
                            Si su establecimiento necesita un ámbito que no está en el catálogo, créelo aquí.
                        </p>
                    @else
                        <p class="mt-2 text-sm leading-6 text-slate-600">
                            Marque las asignaturas del catálogo ministerial y los grados en los que se dictan.
                            Si su establecimiento necesita una materia que no está en el catálogo, créela dentro del área.
                        </p>
                        @if ($bachilleratoTecnico)
                            <p class="mt-2 text-sm text-slate-500">
                                Las áreas técnicas del bachillerato se activan después, en Áreas y asignaturas.
                            </p>
                        @endif
                    @endif

                    <div class="mt-4 flex flex-col gap-5">
                        @foreach ($catalogo as $nivel)
                            @foreach ($nivel['subniveles'] as $subnivel)
                                @continue ($subnivel['usa_ambitos'] !== $porAmbitos)
                                <section class="rounded-2xl border border-slate-200 p-4" x-show="seleccionado(subniveles, '{{ $subnivel['id'] }}')" x-cloak>
                                    <h4 class="font-semibold text-slate-900">{{ $subnivel['nombre'] }}</h4>
                                    @if ($subnivel['areas'] === [])
                                        <p class="mt-2 text-sm text-slate-500">
                                            El catálogo ministerial no tiene {{ $porAmbitos ? 'ámbitos' : 'áreas' }} para este subnivel. Puede continuar.
                                        </p>
                                    @endif
                                    <div class="mt-4 flex flex-col gap-4">
                                        @foreach ($subnivel['areas'] as $area)
                                            <div class="rounded-xl bg-slate-50 p-4">
                                                <p class="font-medium text-slate-800">{{ $area['nombre'] }}</p>
                                                @if ($area['asignaturas'] === [])
                                                    <p class="mt-2 text-sm text-slate-500">Este catálogo no tiene asignaturas en esta área.</p>
                                                @endif
                                                <div class="mt-3 flex flex-col gap-3">
                                                    @foreach ($area['asignaturas'] as $asignatura)
                                                        <div class="rounded-lg border border-slate-200 bg-white p-3" x-init="asignaturas['{{ $asignatura['id'] }}'] = asignaturas['{{ $asignatura['id'] }}'] || []">
                                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                                <p class="font-medium text-slate-900">
                                                                    {{ $asignatura['nombre'] }}
                                                                    @if (filled($asignatura['codigo']))
                                                                        <span class="text-xs font-normal text-slate-400">{{ $asignatura['codigo'] }}</span>
                                                                    @endif
                                                                </p>
                                                                <button
                                                                    type="button"
                                                                    class="text-xs font-semibold text-indigo-700"
                                                                    x-on:click="marcarAsignatura('{{ $asignatura['id'] }}', @js(array_column($subnivel['grados'], 'id')))"
                                                                >
                                                                    Marcar en los grados elegidos
                                                                </button>
                                                            </div>
                                                            <div class="mt-3 flex flex-wrap gap-3">
                                                                @foreach ($subnivel['grados'] as $grado)
                                                                    <label class="flex items-center gap-2 text-sm text-slate-700" x-show="seleccionado(grados, '{{ $grado['id'] }}')" x-cloak>
                                                                        <input
                                                                            type="checkbox"
                                                                            class="rounded border-slate-300 text-slate-900"
                                                                            name="asignaturas[{{ $asignatura['id'] }}][]"
                                                                            value="{{ $grado['id'] }}"
                                                                            x-model="asignaturas['{{ $asignatura['id'] }}']"
                                                                        >
                                                                        {{ $grado['nombre'] }}
                                                                    </label>
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>

                                                <template x-for="propia in propiasDelArea('{{ $area['id'] }}')" :key="propia.clave">
                                                    <div class="mt-3 rounded-lg border border-indigo-200 bg-white p-3">
                                                        <div class="grid gap-3 sm:grid-cols-2">
                                                            <div>
                                                                <label class="block text-xs text-slate-500">Nombre</label>
                                                                <input type="text" maxlength="150" class="mt-1 block w-full rounded-md border-slate-300 text-sm" x-model="propia.nombre" x-bind:name="`propias[${propia.clave}][nombre]`">
                                                            </div>
                                                            <div>
                                                                <label class="block text-xs text-slate-500">Tipo</label>
                                                                <select class="mt-1 block w-full rounded-md border-slate-300 text-sm" x-model="propia.tipo" x-bind:name="`propias[${propia.clave}][tipo]`">
                                                                    @foreach ($tiposAsignatura as $tipo)
                                                                        <option value="{{ $tipo['value'] }}">{{ $tipo['label'] }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <input type="hidden" x-bind:name="`propias[${propia.clave}][area_id]`" value="{{ $area['id'] }}">
                                                        <div class="mt-3 flex flex-wrap gap-3">
                                                            @foreach ($subnivel['grados'] as $grado)
                                                                <label class="flex items-center gap-2 text-sm text-slate-700" x-show="seleccionado(grados, '{{ $grado['id'] }}')" x-cloak>
                                                                    <input type="checkbox" class="rounded border-slate-300 text-slate-900" value="{{ $grado['id'] }}" x-model="propia.grados" x-bind:name="`propias[${propia.clave}][grados][]`">
                                                                    {{ $grado['nombre'] }}
                                                                </label>
                                                            @endforeach
                                                        </div>
                                                        <button type="button" class="mt-3 text-xs font-semibold text-red-700" x-on:click="quitarPropia(propia.clave)">Quitar</button>
                                                    </div>
                                                </template>

                                                <button
                                                    type="button"
                                                    class="mt-3 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-white"
                                                    x-on:click="agregarPropia('{{ $area['id'] }}', @js(array_column($subnivel['grados'], 'id')))"
                                                >
                                                    {{ $porAmbitos ? 'Crear ámbito del establecimiento' : 'Crear asignatura del establecimiento' }}
                                                </button>
                                            </div>
                                        @endforeach
                                    </div>
                                </section>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            @endforeach

            <div class="mt-6 flex items-center justify-between gap-3">
                <button type="button" class="rounded-xl px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100" x-show="paso !== 'nivel'" x-cloak x-on:click="anterior()">
                    Anterior
                </button>
                <span x-show="paso === 'nivel'"></span>
                <button type="button" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800" x-show="!esUltimo()" x-cloak x-on:click="siguiente()">
                    Siguiente
                </button>
                <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800" x-show="esUltimo()" x-cloak>
                    Guardar estructura
                </button>
            </div>
        </form>
        <script>
            function asistenteEstructuraInicial(estado) {
                return {
                    paso: estado.paso,
                    niveles: estado.niveles,
                    subniveles: estado.subniveles,
                    grados: estado.grados,
                    nombresGrados: estado.nombresGrados,
                    nombresSubniveles: estado.nombresSubniveles,
                    asignaturas: estado.asignaturas,
                    propias: estado.propias,
                    aviso: '',
                    init() {
                        this.podar()
                    },
                    seleccionado(lista, id) {
                        return lista.map(String).includes(String(id))
                    },
                    nodos(marker) {
                        return [...this.$root.querySelectorAll(`[data-marker="${marker}"]`)]
                    },
                    podar() {
                        const niveles = this.niveles.map(String)
                        const subnivelesValidos = this.nodos('subnivel')
                            .filter((node) => niveles.includes(node.dataset.nivelId))
                            .map((node) => node.dataset.id)
                        this.subniveles = this.subniveles.map(String).filter((id) => subnivelesValidos.includes(id))

                        const gradosValidos = this.nodos('grado')
                            .filter((node) => this.subniveles.includes(node.dataset.subnivelId))
                            .map((node) => node.dataset.id)
                        this.grados = this.grados.map(String).filter((id) => gradosValidos.includes(id))

                        Object.keys(this.asignaturas).forEach((id) => {
                            this.asignaturas[id] = (this.asignaturas[id] || []).map(String).filter((gradoId) => this.grados.includes(gradoId))
                        })

                        this.propias.forEach((propia) => {
                            const area = this.nodos('area').find((node) => node.dataset.id === String(propia.area_id))
                            const subnivelId = area ? area.dataset.subnivelId : ''
                            propia.grados = (propia.grados || []).map(String).filter((gradoId) => {
                                const grado = this.nodos('grado').find((node) => node.dataset.id === gradoId)

                                return this.grados.includes(gradoId) && grado && grado.dataset.subnivelId === subnivelId
                            })
                        })

                        const pasos = this.pasos()

                        if (!pasos.some((item) => item.id === this.paso)) {
                            this.paso = pasos[pasos.length - 1].id
                        }
                    },
                    tieneOrganizacion(usaAmbitos) {
                        return this.nodos('subnivel').some((node) => this.seleccionado(this.subniveles, node.dataset.id) && (node.dataset.usaAmbitos === '1') === usaAmbitos)
                    },
                    pasos() {
                        const pasos = [
                            { id: 'nivel', titulo: 'Nivel' },
                            { id: 'subnivel', titulo: 'Subnivel' },
                            { id: 'grado', titulo: 'Grado' },
                        ]

                        if (this.tieneOrganizacion(false)) {
                            pasos.push({ id: 'areas', titulo: 'Áreas y asignaturas' })
                        }

                        if (this.tieneOrganizacion(true)) {
                            pasos.push({ id: 'ambitos', titulo: 'Ámbitos y destrezas' })
                        }

                        return pasos
                    },
                    esUltimo() {
                        const pasos = this.pasos()

                        return pasos[pasos.length - 1].id === this.paso
                    },
                    organizacionCubierta(usaAmbitos) {
                        const subniveles = this.nodos('subnivel').filter((node) => this.seleccionado(this.subniveles, node.dataset.id) && (node.dataset.usaAmbitos === '1') === usaAmbitos)
                        const exige = subniveles.some((node) => node.dataset.tieneCatalogo === '1')

                        if (!exige) {
                            return true
                        }

                        const ids = subniveles.map((node) => node.dataset.id)
                        const hayCatalogo = this.nodos('asignatura').some((node) => ids.includes(node.dataset.subnivelId) && (this.asignaturas[node.dataset.id] || []).length > 0)
                        const hayPropia = this.propias.some((propia) => {
                            const area = this.nodos('area').find((node) => node.dataset.id === String(propia.area_id))

                            return area && ids.includes(area.dataset.subnivelId) && propia.nombre.trim() !== '' && propia.grados.length > 0
                        })

                        return hayCatalogo || hayPropia
                    },
                    valido() {
                        this.aviso = ''

                        if (this.paso === 'nivel' && this.niveles.length === 0) {
                            this.aviso = 'Elija al menos un nivel.'

                            return false
                        }

                        if (this.paso === 'subnivel' && this.subniveles.length === 0) {
                            this.aviso = 'Elija al menos un subnivel.'

                            return false
                        }

                        if (this.paso === 'grado' && this.grados.length === 0) {
                            this.aviso = 'Elija al menos un grado.'

                            return false
                        }

                        if (this.paso === 'areas' && !this.organizacionCubierta(false)) {
                            this.aviso = 'Elija al menos una asignatura del catálogo o cree una del establecimiento.'

                            return false
                        }

                        if (this.paso === 'ambitos' && !this.organizacionCubierta(true)) {
                            this.aviso = 'Elija al menos un ámbito del catálogo o cree uno del establecimiento.'

                            return false
                        }

                        if (this.propias.some((propia) => propia.nombre.trim() === '')) {
                            this.aviso = 'Escriba el nombre de cada asignatura nueva o quítela.'

                            return false
                        }

                        return true
                    },
                    siguiente() {
                        if (!this.valido()) {
                            return
                        }

                        const pasos = this.pasos()
                        const indice = pasos.findIndex((item) => item.id === this.paso)
                        this.paso = pasos[Math.min(indice + 1, pasos.length - 1)].id
                    },
                    anterior() {
                        const pasos = this.pasos()
                        const indice = pasos.findIndex((item) => item.id === this.paso)
                        this.paso = pasos[Math.max(indice - 1, 0)].id
                        this.aviso = ''
                    },
                    ir(id) {
                        const pasos = this.pasos()
                        const destino = pasos.findIndex((item) => item.id === id)
                        const actual = pasos.findIndex((item) => item.id === this.paso)

                        if (destino > actual && !this.valido()) {
                            return
                        }

                        if (destino >= 0 && destino <= actual) {
                            this.paso = id
                            this.aviso = ''
                        }
                    },
                    agregarPropia(areaId, gradoIds) {
                        this.propias.push({
                            clave: 'new_' + areaId + '_' + Date.now(),
                            nombre: '',
                            area_id: String(areaId),
                            tipo: 'optativa',
                            grados: gradoIds.map(String).filter((id) => this.seleccionado(this.grados, id)),
                        })
                    },
                    quitarPropia(clave) {
                        this.propias = this.propias.filter((propia) => propia.clave !== clave)
                    },
                    propiasDelArea(areaId) {
                        return this.propias.filter((propia) => String(propia.area_id) === String(areaId))
                    },
                    marcarAsignatura(id, gradoIds) {
                        const clave = String(id)
                        const actuales = this.asignaturas[clave] || []
                        const visibles = gradoIds.map(String).filter((gradoId) => this.seleccionado(this.grados, gradoId))
                        this.asignaturas[clave] = actuales.length > 0 ? [] : visibles
                    },
                    enviar(event) {
                        if (!this.esUltimo() || !this.valido()) {
                            event.preventDefault()
                        }
                    },
                }
            }
        </script>
    @endif
</section>
