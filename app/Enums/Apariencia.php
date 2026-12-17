<?php

namespace App\Enums;

enum Apariencia: string
{
    case Sistema = 'sistema';
    case Claro = 'claro';
    case Oscuro = 'oscuro';

    public function label(): string
    {
        return match ($this) {
            self::Sistema => 'Sistema',
            self::Claro => 'Claro',
            self::Oscuro => 'Oscuro',
        };
    }

    public function esOscuro(): bool
    {
        return $this === self::Oscuro;
    }
}
