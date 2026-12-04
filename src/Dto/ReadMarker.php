<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ReadMarker
{
    public function __construct(
        #[Assert\Positive]
        public int $messageId = 0,
    ) {
    }
}
