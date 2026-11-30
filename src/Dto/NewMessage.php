<?php

namespace App\Dto;

use App\Entity\Message;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class NewMessage
{
    public function __construct(
        #[Assert\NotBlank(message: 'Die Nachricht ist leer.', normalizer: 'trim')]
        #[Assert\Length(max: Message::MAX_LENGTH, maxMessage: 'Die Nachricht darf höchstens {{ limit }} Zeichen lang sein.')]
        public string $content = '',
    ) {
    }
}
