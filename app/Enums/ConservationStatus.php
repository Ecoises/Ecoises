<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Categorías de la Lista Roja de la UICN, con sus etiquetas en español.
 */
enum ConservationStatus: string implements HasColor, HasLabel
{
    case LeastConcern = 'LC';
    case NearThreatened = 'NT';
    case Vulnerable = 'VU';
    case Endangered = 'EN';
    case CriticallyEndangered = 'CR';
    case ExtinctInTheWild = 'EW';
    case Extinct = 'EX';
    case DataDeficient = 'DD';
    case NotEvaluated = 'NE';

    public function getLabel(): string
    {
        return match ($this) {
            self::LeastConcern => 'Preocupación menor (LC)',
            self::NearThreatened => 'Casi amenazada (NT)',
            self::Vulnerable => 'Vulnerable (VU)',
            self::Endangered => 'En peligro (EN)',
            self::CriticallyEndangered => 'En peligro crítico (CR)',
            self::ExtinctInTheWild => 'Extinta en estado silvestre (EW)',
            self::Extinct => 'Extinta (EX)',
            self::DataDeficient => 'Datos insuficientes (DD)',
            self::NotEvaluated => 'No evaluada (NE)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::LeastConcern => 'success',
            self::NearThreatened => 'info',
            self::Vulnerable => 'warning',
            self::Endangered, self::CriticallyEndangered, self::ExtinctInTheWild, self::Extinct => 'danger',
            self::DataDeficient, self::NotEvaluated => 'gray',
        };
    }

    /** Amenazadas según la UICN: VU, EN y CR. */
    public static function threatened(): array
    {
        return [self::Vulnerable->value, self::Endangered->value, self::CriticallyEndangered->value];
    }
}
