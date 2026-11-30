<?php

namespace App\Tests\Unit;

use App\Entity\ChatRoom;
use App\Entity\User;
use App\Enum\RoomVisibility;
use PHPUnit\Framework\TestCase;

final class ChatRoomEntityTest extends TestCase
{
    public function testMembershipRules(): void
    {
        $owner = new User('owner');
        $guest = new User('guest');
        $room = new ChatRoom($owner, 'Team', RoomVisibility::Private);

        self::assertTrue($room->isMember($owner));
        self::assertFalse($room->isMember($guest));
        self::assertTrue($room->addMember($guest));
        self::assertFalse($room->addMember($guest));
        self::assertCount(2, $room->getMembers());
        self::assertTrue($room->removeMember($guest));
        self::assertFalse($room->removeMember($guest));
    }

    public function testTheOwnerCannotBeRemoved(): void
    {
        $owner = new User('owner');
        $room = new ChatRoom($owner, 'Team', RoomVisibility::Private);

        $this->expectException(\LogicException::class);
        $room->removeMember($owner);
    }
}
