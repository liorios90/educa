<svg
    role="img"
    aria-label="Gráfico de pirámide de alumnos y notas"
    viewBox="0 0 {{ $grafico['ancho'] }} {{ $grafico['alto'] }}"
    class="h-auto w-full"
>
    <line x1="{{ $grafico['minimoIzquierda'] }}" y1="12" x2="{{ $grafico['minimoIzquierda'] }}" y2="{{ $grafico['alto'] - 8 }}" stroke="#d97706" stroke-width="1.5" stroke-dasharray="6 4" />
    <line x1="{{ $grafico['minimoDerecha'] }}" y1="12" x2="{{ $grafico['minimoDerecha'] }}" y2="{{ $grafico['alto'] - 8 }}" stroke="#d97706" stroke-width="1.5" stroke-dasharray="6 4" />
    @foreach ($grafico['barras'] as $barra)
        <text x="16" y="{{ $barra['y'] + 15 }}" font-size="12" fill="#475569">{{ $barra['nombre'] }}</text>
        @if ($barra['ancho'] > 0)
            <rect x="{{ $barra['x'] }}" y="{{ $barra['y'] }}" width="{{ $barra['ancho'] }}" height="{{ $barra['alto'] }}" fill="{{ $barra['color'] }}">
                <title>{{ $barra['estudiante'] }}: {{ $barra['etiqueta'] }}</title>
            </rect>
        @endif
        <text x="{{ $barra['x'] + $barra['ancho'] + 8 }}" y="{{ $barra['y'] + 15 }}" font-size="12" font-weight="600" fill="#334155">{{ $barra['etiqueta'] }}</text>
    @endforeach
</svg>
@include('docente.diagnostico._grafico-leyenda-notas')
