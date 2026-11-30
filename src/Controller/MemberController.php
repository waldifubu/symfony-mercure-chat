<?php

namespace App\Controller;

use App\Entity\ChatRoom;
use App\Entity\User;
use App\Mercure\ChatPublisher;
use App\Repository\UserRepository;
use App\Security\Voter\ChatRoomVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/chat/rooms/{id}/members', requirements: ['id' => Requirement::POSITIVE_INT])]
#[IsGranted(ChatRoomVoter::VIEW, 'room', statusCode: 404)]
final class MemberController extends AbstractChatController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ChatPublisher $publisher,
    ) {
    }

    /** HTML fragment the browser uses to update the member list */
    #[Route('', name: 'chat_members', methods: ['GET'])]
    public function list(#[MapEntity] ChatRoom $room): Response
    {
        $this->denyUnlessPrivate($room);

        return $this->render('chat/_members.html.twig', ['room' => $room]);
    }

    #[Route('', name: 'chat_member_add', methods: ['POST'])]
    #[IsCsrfTokenValid('room_members')]
    public function add(#[MapEntity] ChatRoom $room, Request $request, UserRepository $users): Response
    {
        $this->denyUnlessPrivate($room);
        $this->denyAccessUnlessGranted(ChatRoomVoter::MANAGE_MEMBERS, $room);

        $username = trim($request->request->getString('username'));
        $user = '' === $username ? null : $users->findOneBy(['username' => $username]);

        if (null === $user) {
            $this->addFlash('error', 'Diesen Benutzer gibt es nicht.');
        } elseif (!$room->addMember($user)) {
            $this->addFlash('error', \sprintf('%s ist bereits Mitglied.', $user->getUsername()));
        } else {
            $this->entityManager->flush();
            $this->publisher->memberAdded($room, $user);
            $this->publisher->membersChanged($room);
            $this->addFlash('success', \sprintf('%s wurde eingeladen.', $user->getUsername()));
        }

        return $this->redirectToRoute('chat_room', ['id' => $room->getId()]);
    }

    /** The owner removes a member, or a member leaves the room. */
    #[Route('/{userId}/remove', name: 'chat_member_remove', requirements: ['userId' => Requirement::POSITIVE_INT], methods: ['POST'])]
    #[IsCsrfTokenValid('room_members')]
    public function remove(
        #[MapEntity(id: 'id')] ChatRoom $room,
        #[MapEntity(id: 'userId')] User $user,
    ): Response {
        $this->denyUnlessPrivate($room);

        $leaving = $user === $this->getChatUser();
        if (!$leaving) {
            $this->denyAccessUnlessGranted(ChatRoomVoter::MANAGE_MEMBERS, $room);
        }

        if ($user === $room->getOwner()) {
            throw $this->createAccessDeniedException('Der Eigentümer kann den Raum nicht verlassen.');
        }

        if ($room->removeMember($user)) {
            $this->entityManager->flush();
            $this->publisher->memberRemoved($room, $user);
            $this->publisher->membersChanged($room);
            $this->addFlash('success', $leaving
                ? \sprintf('Du hast „%s“ verlassen.', $room->getName())
                : \sprintf('%s wurde entfernt.', $user->getUsername()));
        }

        return $leaving
            ? $this->redirectToRoute('chat_index')
            : $this->redirectToRoute('chat_room', ['id' => $room->getId()]);
    }

    private function denyUnlessPrivate(ChatRoom $room): void
    {
        if (!$room->isPrivate()) {
            throw $this->createNotFoundException('Öffentliche Räume haben keine Mitgliederliste.');
        }
    }
}
