@if ($grafico['porciones'] === [])
    <p class="text-sm text-slate-500">No hay notas para armar este gráfico.</p>
@else
    <svg
        role="img"
        aria-label="{{ $grafico['titulo'] }} de alumnos y notas"
        viewBox="0 0 {{ $grafico['ancho'] }} {{ $grafico['alto'] }}"
        class="h-auto w-full"
    >
        @foreach ($grafico['porciones'] as $porcion)
            @if ($porcion['circulo'])
                <circle cx="{{ $porcion['cx'] }}" cy="{{ $porcion['cy'] }}" r="{{ $porcion['radio'] }}" fill="{{ $porcion['color'] }}">
                    <title>{{ $porcion['estudiante'] }}: {{ $porcion['etiqueta'] }}</title>
                </circle>
                @if ($porcion['radioInterno'] > 0)
                    <circle cx="{{ $porcion['cx'] }}" cy="{{ $porcion['cy'] }}" r="{{ $porcion['radioInterno'] }}" fill="#ffffff" />
                @endif
            @else
                <path d="{{ $porcion['d'] }}" fill="{{ $porcion['color'] }}">
                    <title>{{ $porcion['estudiante'] }}: {{ $porcion['etiqueta'] }}</title>
                </path>
            @endif
        @endforeach

        @foreach ($grafico['leyenda'] as $item)
            <circle cx="346" cy="{{ $item['y'] - 4 }}" r="6" fill="{{ $item['color'] }}" />
            <text x="360" y="{{ $item['y'] }}" font-size="13" fill="{{ $item['bajoMinimo'] ? '#b91c1c' : '#334155' }}">{{ $item['estudiante'] }} · {{ $item['etiqueta'] }}</text>
        @endforeach
    </svg>
@endif
