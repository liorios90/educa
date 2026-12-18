<svg
    role="img"
    aria-label="Gráfico de líneas de alumnos y notas"
    viewBox="0 0 {{ $grafico['ancho'] }} {{ $grafico['alto'] }}"
    class="h-auto w-full"
>
    <line x1="48" y1="{{ $grafico['baseY'] }}" x2="{{ $grafico['ancho'] - 16 }}" y2="{{ $grafico['baseY'] }}" stroke="#94a3b8" stroke-width="1.5" />
    <line x1="48" y1="28" x2="48" y2="{{ $grafico['baseY'] }}" stroke="#94a3b8" stroke-width="1.5" />
    <line
        x1="48"
        y1="{{ $grafico['lineaMinimaY'] }}"
        x2="{{ $grafico['ancho'] - 16 }}"
        y2="{{ $grafico['lineaMinimaY'] }}"
        stroke="#d97706"
        stroke-width="1.5"
        stroke-dasharray="6 4"
    />

    @foreach ($grafico['ticks'] as $tick)
        <text x="40" y="{{ $tick['y'] + 4 }}" text-anchor="end" font-size="12" fill="#64748b">{{ $tick['etiqueta'] }}</text>
    @endforeach

    @foreach ($grafico['trazos'] as $trazo)
        <polyline points="{{ $trazo }}" fill="none" stroke="#4f46e5" stroke-width="2.5" />
    @endforeach

    @foreach ($grafico['marcas'] as $marca)
        <circle cx="{{ $marca['x'] }}" cy="{{ $marca['y'] }}" r="5" fill="{{ $marca['color'] }}">
            <title>{{ $marca['estudiante'] }}: {{ $marca['etiqueta'] }}</title>
        </circle>
        <text x="{{ $marca['x'] }}" y="{{ $marca['y'] - 10 }}" text-anchor="middle" font-size="11" font-weight="600" fill="#334155">{{ $marca['etiqueta'] }}</text>
        <text
            x="{{ $marca['x'] }}"
            y="{{ $grafico['baseY'] + 14 }}"
            text-anchor="end"
            font-size="11"
            fill="#475569"
            transform="rotate(-45 {{ $marca['x'] }} {{ $grafico['baseY'] + 14 }})"
        >{{ $marca['estudiante'] }}</text>
    @endforeach
</svg>
@include('docente.diagnostico._grafico-leyenda-notas')
