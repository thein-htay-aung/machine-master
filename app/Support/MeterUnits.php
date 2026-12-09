<?php

namespace App\Support;

class MeterUnits
{
    public const LABELS = [
        'hour' => 'Hour',
        'oltc' => 'Count',
        'kwh' => 'kWh',
        'mwh' => 'MWh',
    ];

    public static function symbol(string $type): string
    {
        return match ($type) {
            'hour' => 'h',
            'oltc' => 'counts',
            'kwh' => 'kWh',
            'mwh' => 'MWh',
            default => '',
        };
    }
}
