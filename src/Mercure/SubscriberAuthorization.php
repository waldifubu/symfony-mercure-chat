<?php

namespace App\Mercure;

use App\Entity\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mercure\Authorization;
use Symfony\Component\Mercure\Jwt\Grant;

/**
 * Sets the HttpOnly cookie holding the subscriber JWT of the logged-in user.
 */
final class SubscriberAuthorization
{
    /** Lifetime of token and cookie in seconds */
    public const LIFETIME = 3600;

    public function __construct(
        private readonly Authorization $authorization,
        private readonly Topics $topics,
    ) {
    }

    public function authorize(Request $request, User $user): void
    {
        $this->authorization->setCookie(
            $request,
            // Read only, and only the own topic
            [new Grant([Grant::ACTION_SUBSCRIBE], [$this->topics->user($user)])],
            additionalClaims: [
                'sub' => 'user-'.$user->getId(),
                'exp' => new \DateTimeImmutable(\sprintf('+%d seconds', self::LIFETIME)),
            ],
        );
    }
}
