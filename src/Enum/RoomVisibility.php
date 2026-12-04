<?php

namespace App\Enum;

enum RoomVisibility: string
{
    case Public = 'public';
    case Private = 'private';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Public: for all logged-in users',
            self::Private => 'Private: for invited members only',
        };
    }
}
