<?php

namespace App\Enum;

enum RoomVisibility: string
{
    case Public = 'public';
    case Private = 'private';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Öffentlich – für alle angemeldeten Benutzer',
            self::Private => 'Privat – nur für eingeladene Mitglieder',
        };
    }
}
