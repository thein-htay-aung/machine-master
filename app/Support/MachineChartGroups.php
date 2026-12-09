<?php

namespace App\Support;

class MachineChartGroups
{
    public const LABELS = [
        'generator' => 'Generator',
        'compressor' => 'Compressor',
        'electrical' => 'Electrical',
        'water' => 'Water',
        'boiler' => 'Boiler',
    ];

    public static function forMachine(object $machine): string
    {
        if (isset($machine->usage_group) && array_key_exists($machine->usage_group, self::LABELS)) {
            return $machine->usage_group;
        }
        if (($machine->type ?? null) === 'oltc') {
            return 'electrical';
        }

        $name = mb_strtolower($machine->name);

        return match (true) {
            str_contains($name, 'generator') => 'generator',
            str_contains($name, 'compressor') => 'compressor',
            str_contains($name, 'boiler') => 'boiler',
            str_contains($name, 'transformer'), str_contains($name, 'electrical') => 'electrical',
            str_contains($name, 'water') => 'water',
            default => 'other',
        };
    }
}
