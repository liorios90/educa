<svg
    role="img"
    aria-label="Gráfico de barras de alumnos y notas"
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

    @foreach ($grafico['barras'] as $barra)
        @if ($barra['alto'] > 0)
            <rect
                x="{{ $barra['x'] }}"
                y="{{ $barra['y'] }}"
                width="{{ $barra['ancho'] }}"
                height="{{ $barra['alto'] }}"
                fill="{{ $barra['color'] }}"
            >
                <title>{{ $barra['estudiante'] }}: {{ $barra['etiqueta'] }}</title>
            </rect>
        @endif
        <text
            x="{{ $barra['centroX'] }}"
            y="{{ $barra['alto'] > 0 ? $barra['y'] - 6 : $grafico['baseY'] - 6 }}"
            text-anchor="middle"
            font-size="11"
            font-weight="600"
            fill="#334155"
        >{{ $barra['etiqueta'] }}</text>
        <text
            x="{{ $barra['centroX'] }}"
            y="{{ $grafico['baseY'] + 14 }}"
            text-anchor="end"
            font-size="11"
            fill="#475569"
            transform="rotate(-45 {{ $barra['centroX'] }} {{ $grafico['baseY'] + 14 }})"
        >{{ $barra['estudiante'] }}</text>
    @endforeach
</svg>
@include('docente.diagnostico._grafico-leyenda-notas')
