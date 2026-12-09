<?php

namespace App\Support;

class MachineChartGroups
{
    public static function forMachine(object $machine): string
    {
        if (($machine->type ?? null) === 'oltc') {
            return 'oltc';
        }

        $name = mb_strtolower($machine->name);

        return match (true) {
            str_contains($name, 'generator') => 'generator',
            str_contains($name, 'compressor') => 'compressor',
            str_contains($name, 'boiler') => 'boiler',
            default => 'other',
        };
    }
}
