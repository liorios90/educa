<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold leading-tight text-slate-800">Informes del plantel</h2>
                <p class="mt-1 text-sm text-slate-500">Diseños propios a partir de los reportes que ya existen.</p>
            </div>
            <a href="{{ route('Admin.informes.create') }}" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Nuevo informe</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            @if (session('status') === 'informes-created')
                <p class="mb-4 text-sm font-medium text-green-700">Informe guardado. Los reportes originales no se modificaron.</p>
            @elseif (session('status') === 'informes-updated')
                <p class="mb-4 text-sm font-medium text-green-700">Informe actualizado.</p>
            @elseif (session('status') === 'informes-deleted')
                <p class="mb-4 text-sm font-medium text-green-700">Informe eliminado.</p>
            @endif

            <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-6 py-3 font-medium">Nombre</th>
                            <th class="px-6 py-3 font-medium">Basado en</th>
                            <th class="px-6 py-3 font-medium">Activo</th>
                            <th class="px-6 py-3 font-medium">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-800">
                        @forelse ($informes as $informe)
                            <tr>
                                <td class="px-6 py-3 font-medium">{{ $informe->nombre }}</td>
                                <td class="px-6 py-3">{{ $informe->base->label() }}</td>
                                <td class="px-6 py-3">{{ $informe->activo ? 'Sí' : 'No' }}</td>
                                <td class="px-6 py-3">
                                    <div class="flex items-center gap-3">
                                        <a href="{{ route('Admin.informes.edit', $informe) }}" class="font-medium text-indigo-600 hover:text-indigo-800">Modificar</a>
                                        <form method="POST" action="{{ route('Admin.informes.destroy', $informe) }}" onsubmit="return confirm('¿Eliminar este informe? Los reportes originales no se tocan.')">
                                            @csrf
                                            @method('delete')
                                            <button type="submit" class="font-medium text-red-600 hover:text-red-800">Eliminar</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-8 text-center text-slate-500">Aún no hay informes propios. Los reportes originales siguen disponibles.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
