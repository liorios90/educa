<?php

namespace App\Enums;

enum TipoGraficoNotas: string
{
    case Barras = 'barras';
    case Horizontales = 'horizontales';
    case Pastel = 'pastel';
    case Dona = 'dona';
    case Piramide = 'piramide';
    case Lineas = 'lineas';

    public function label(): string
    {
        return match ($this) {
            self::Barras => 'Barras',
            self::Horizontales => 'Barras horizontales',
            self::Pastel => 'Pastel',
            self::Dona => 'Dona',
            self::Piramide => 'Pirámide',
            self::Lineas => 'Líneas',
        };
    }

    public function titulo(): string
    {
        return match ($this) {
            self::Barras => 'Gráfico de barras',
            self::Horizontales => 'Gráfico de barras horizontales',
            self::Pastel => 'Gráfico de pastel',
            self::Dona => 'Gráfico de dona',
            self::Piramide => 'Gráfico de pirámide',
            self::Lineas => 'Gráfico de líneas',
        };
    }
}
