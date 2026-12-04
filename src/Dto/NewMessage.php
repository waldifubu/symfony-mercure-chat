<?php

namespace App\Dto;

use App\Entity\Message;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class NewMessage
{
    public function __construct(
        #[Assert\NotBlank(message: 'The message is empty.', normalizer: 'trim')]
        #[Assert\Length(max: Message::MAX_LENGTH, maxMessage: 'The message must not be longer than {{ limit }} characters.')]
        public string $content = '',
    ) {
    }
}
