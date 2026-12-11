<?php

namespace App\Enums;

enum BaseInforme: string
{
    case LibretaParcial = 'libreta_parcial';
    case LibretaQuimestral = 'libreta_quimestral';
    case CertificadoPromocion = 'certificado_promocion';
    case LibretaFinal = 'libreta_final';

    public function label(): string
    {
        return match ($this) {
            self::LibretaParcial => 'Libreta parcial',
            self::LibretaQuimestral => 'Libreta quimestral',
            self::CertificadoPromocion => 'Certificado de promoción',
            self::LibretaFinal => 'Libreta final',
        };
    }
}
