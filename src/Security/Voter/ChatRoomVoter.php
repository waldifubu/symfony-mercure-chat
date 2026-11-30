<?php

namespace App\Security\Voter;

use App\Entity\ChatRoom;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, ChatRoom>
 */
final class ChatRoomVoter extends Voter
{
    /** See the room, read and write messages */
    public const VIEW = 'ROOM_VIEW';
    /** Manage the members of a private room */
    public const MANAGE_MEMBERS = 'ROOM_MANAGE_MEMBERS';
    /** Delete the room including its messages */
    public const DELETE = 'ROOM_DELETE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof ChatRoom && \in_array($attribute, [self::VIEW, self::MANAGE_MEMBERS, self::DELETE], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        return match ($attribute) {
            self::VIEW => !$subject->isPrivate() || $subject->isMember($user),
            self::MANAGE_MEMBERS => $subject->isPrivate() && $subject->getOwner() === $user,
            self::DELETE => $subject->getOwner() === $user,
            default => false,
        };
    }
}
