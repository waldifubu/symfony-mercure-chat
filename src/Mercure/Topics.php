<?php

namespace App\Mercure;

use App\Entity\ChatRoom;
use App\Entity\User;

/**
 * All Mercure topics of the application. Topics are mere identifiers (IRIs),
 * nothing has to be reachable at these URLs.
 */
final class Topics
{
    private const BASE = 'https://mercure-chat.localhost';

    /** Public topic: changes to the list of public rooms and their new messages */
    public function publicRoomList(): string
    {
        return self::BASE.'/rooms';
    }

    public function room(ChatRoom $room): string
    {
        return self::BASE.'/rooms/'.$room->getId();
    }

    /**
     * Personal topic of a user. Only that user's subscriber token is
     * authorized for it; all private updates go through it.
     */
    public function user(User $user): string
    {
        return self::BASE.'/users/'.$user->getId();
    }
}
