<?php

namespace App\Controller;

use App\Dto\ReadMarker;
use App\Entity\ChatRoom;
use App\Form\ChatRoomType;
use App\Mercure\ChatPublisher;
use App\Mercure\SubscriberAuthorization;
use App\Mercure\Topics;
use App\Repository\ChatRoomRepository;
use App\Repository\MessageRepository;
use App\Repository\RoomReadStateRepository;
use App\Security\Voter\ChatRoomVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/chat')]
final class ChatController extends AbstractChatController
{
    public function __construct(
        private readonly ChatRoomRepository $rooms,
        private readonly SubscriberAuthorization $subscriberAuthorization,
        private readonly Topics $topics,
        private readonly HubInterface $hub,
        private readonly RoomReadStateRepository $readStates,
    ) {
    }

    #[Route('', name: 'chat_index', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $entityManager, ChatPublisher $publisher): Response
    {
        $user = $this->getChatUser();
        $form = $this->createForm(ChatRoomType::class, new ChatRoom($user));
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $room = $form->getData();
            $entityManager->persist($room);
            $entityManager->flush();
            $publisher->roomCreated($room);

            return $this->redirectToRoute('chat_room', ['id' => $room->getId()]);
        }

        $this->subscriberAuthorization->authorize($request, $user);

        return $this->render('chat/index.html.twig', [
            'form' => $form,
            'chat_config' => $this->createClientConfig(),
        ] + $this->roomLists());
    }

    #[Route('/rooms/{id}', name: 'chat_room', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['GET'])]
    // Private rooms of others answer with 404, not 403
    #[IsGranted(ChatRoomVoter::VIEW, 'room', statusCode: 404)]
    public function room(
        Request $request,
        #[MapEntity] ChatRoom $room,
        MessageRepository $messages,
    ): Response {
        $this->subscriberAuthorization->authorize($request, $this->getChatUser());
        $latest = $messages->findLatest($room);
        // Before the room list is built, so that this room has no unread messages
        $this->readStates->markRead($this->getChatUser(), $room, array_last($latest)?->getId() ?? 0);

        return $this->render('chat/room.html.twig', [
            'room' => $room,
            'messages' => $latest,
            'chat_config' => $this->createClientConfig($room),
        ] + $this->roomLists());
    }

    /** The browser reports messages that arrived while the room was open */
    #[Route('/rooms/{id}/read', name: 'chat_room_read', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    #[IsGranted(ChatRoomVoter::VIEW, 'room', statusCode: 404)]
    #[IsCsrfTokenValid('chat_message', tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function markRead(
        #[MapEntity] ChatRoom $room,
        #[MapRequestPayload(acceptFormat: 'json')] ReadMarker $marker,
    ): Response {
        $this->readStates->markRead($this->getChatUser(), $room, $marker->messageId);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/rooms/{id}/delete', name: 'chat_room_delete', requirements: ['id' => Requirement::POSITIVE_INT], methods: ['POST'])]
    #[IsGranted(ChatRoomVoter::VIEW, 'room', statusCode: 404)]
    #[IsGranted(ChatRoomVoter::DELETE, 'room')]
    #[IsCsrfTokenValid('room_delete')]
    public function delete(
        #[MapEntity] ChatRoom $room,
        EntityManagerInterface $entityManager,
        ChatPublisher $publisher,
    ): Response {
        $announcement = $publisher->createRoomDeletedUpdate($room);
        $this->addFlash('success', \sprintf('“%s” has been deleted.', $room->getName()));

        // Memberships and messages are deleted as well (ON DELETE CASCADE)
        $entityManager->remove($room);
        $entityManager->flush();
        $publisher->publish($announcement);

        return $this->redirectToRoute('chat_index');
    }

    /** HTML fragment the browser uses to update the room list */
    #[Route('/sidebar', name: 'chat_sidebar', methods: ['GET'])]
    public function sidebar(Request $request): Response
    {
        return $this->render('chat/_sidebar.html.twig', [
            'active_room_id' => $request->query->getInt('active'),
        ] + $this->roomLists());
    }

    /** Renews the subscriber cookie before the token expires */
    #[Route('/mercure-auth', name: 'chat_mercure_auth', methods: ['GET'])]
    public function mercureAuth(Request $request): JsonResponse
    {
        $this->subscriberAuthorization->authorize($request, $this->getChatUser());

        return $this->json(['expiresIn' => SubscriberAuthorization::LIFETIME]);
    }

    /**
     * @return array{public_rooms: list<ChatRoom>, private_rooms: list<ChatRoom>, unread_counts: array<int, int>}
     */
    private function roomLists(): array
    {
        $public = $this->rooms->findPublic();
        $private = $this->rooms->findPrivateFor($this->getChatUser());

        return [
            'public_rooms' => $public,
            'private_rooms' => $private,
            'unread_counts' => $this->readStates->countUnread($this->getChatUser(), [...$public, ...$private]),
        ];
    }

    /**
     * Everything assets/chat.js needs to know.
     */
    private function createClientConfig(?ChatRoom $room = null): array
    {
        $user = $this->getChatUser();
        $roomTopics = null === $room ? [] : [$this->topics->room($room)];

        $config = [
            'hubUrl' => $this->hub->getPublicUrl(),
            'topics' => [$this->topics->user($user), $this->topics->publicRoomList(), ...$roomTopics],
            'tokenLifetime' => SubscriberAuthorization::LIFETIME,
            'authUrl' => $this->generateUrl('chat_mercure_auth'),
            'loginUrl' => $this->generateUrl('app_login'),
            'indexUrl' => $this->generateUrl('chat_index'),
            'sidebarUrl' => $this->generateUrl('chat_sidebar', ['active' => $room?->getId() ?? 0]),
            'userId' => $user->getId(),
            'room' => null,
        ];

        if (null !== $room) {
            $config['room'] = [
                'id' => $room->getId(),
                'messagesUrl' => $this->generateUrl('chat_messages', ['id' => $room->getId()]),
                'readUrl' => $this->generateUrl('chat_room_read', ['id' => $room->getId()]),
                'membersUrl' => $room->isPrivate() ? $this->generateUrl('chat_members', ['id' => $room->getId()]) : null,
            ];
        }

        return $config;
    }
}
