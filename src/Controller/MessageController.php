<?php

namespace App\Controller;

use App\Dto\NewMessage;
use App\Entity\ChatRoom;
use App\Entity\Message;
use App\Mercure\ChatPublisher;
use App\Repository\MessageRepository;
use App\Security\Voter\ChatRoomVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/chat/rooms/{id}/messages', requirements: ['id' => Requirement::POSITIVE_INT])]
#[IsGranted(ChatRoomVoter::VIEW, 'room', statusCode: 404)]
final class MessageController extends AbstractChatController
{
    private const int PAGE_SIZE = 100;

    #[Route('', name: 'chat_messages', methods: ['GET'])]
    public function list(
        #[MapEntity] ChatRoom $room,
        MessageRepository $messages,
        #[MapQueryParameter] int $after = 0,
    ): JsonResponse {
        $found = $after > 0
            ? $messages->findAfter($room, $after, self::PAGE_SIZE)
            : $messages->findLatest($room);

        return $this->json([
            'messages' => array_map(static fn (Message $message): array => $message->toArray(), $found),
            'hasMore' => $after > 0 && self::PAGE_SIZE === \count($found),
        ]);
    }

    #[Route('', name: 'chat_message_create', methods: ['POST'])]
    #[IsCsrfTokenValid('chat_message', tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    // Per user instead of per IP; exceeding it returns 429 with "Retry-After"
    #[RateLimit('chat_message', key: static function (array $args, Request $request, self $controller): string {
        return (string) $controller->getChatUser()->getId();
    })]
    public function create(
        #[MapEntity] ChatRoom $room,
        #[MapRequestPayload(acceptFormat: 'json')] NewMessage $payload,
        EntityManagerInterface $entityManager,
        ChatPublisher $publisher,
    ): JsonResponse {
        $message = new Message($room, $this->getChatUser(), trim($payload->content));
        $entityManager->persist($message);
        $entityManager->flush();

        $delivered = $publisher->messageCreated($message);

        return $this->json(['message' => $message->toArray(), 'delivered' => $delivered], Response::HTTP_CREATED);
    }
}
