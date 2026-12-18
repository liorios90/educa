<svg
    role="img"
    aria-label="Gráfico de barras horizontales de alumnos y notas"
    viewBox="0 0 {{ $grafico['ancho'] }} {{ $grafico['alto'] }}"
    class="h-auto w-full"
>
    <line x1="{{ $grafico['barras']->first()['x'] ?? 210 }}" y1="16" x2="{{ $grafico['barras']->first()['x'] ?? 210 }}" y2="{{ $grafico['alto'] - 8 }}" stroke="#94a3b8" stroke-width="1.5" />
    <line
        x1="{{ $grafico['lineaMinimaX'] }}"
        y1="16"
        x2="{{ $grafico['lineaMinimaX'] }}"
        y2="{{ $grafico['alto'] - 8 }}"
        stroke="#d97706"
        stroke-width="1.5"
        stroke-dasharray="6 4"
    />

    @foreach ($grafico['barras'] as $barra)
        <text x="{{ $barra['x'] - 8 }}" y="{{ $barra['y'] + 13 }}" text-anchor="end" font-size="12" fill="#475569">{{ $barra['nombre'] }}</text>
        @if ($barra['ancho'] > 0)
            <rect x="{{ $barra['x'] }}" y="{{ $barra['y'] }}" width="{{ $barra['ancho'] }}" height="{{ $barra['alto'] }}" fill="{{ $barra['color'] }}">
                <title>{{ $barra['estudiante'] }}: {{ $barra['etiqueta'] }}</title>
            </rect>
        @endif
        <text x="{{ $barra['x'] + $barra['ancho'] + 6 }}" y="{{ $barra['y'] + 13 }}" font-size="12" font-weight="600" fill="#334155">{{ $barra['etiqueta'] }}</text>
    @endforeach
</svg>
@include('docente.diagnostico._grafico-leyenda-notas')
