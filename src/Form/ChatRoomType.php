<?php

namespace App\Form;

use App\Entity\ChatRoom;
use App\Enum\RoomVisibility;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ChatRoom>
 */
final class ChatRoomType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'Name', 'empty_data' => ''])
            ->add('visibility', EnumType::class, [
                'class' => RoomVisibility::class,
                'label' => 'Sichtbarkeit',
                'expanded' => true,
                'choice_label' => static fn (RoomVisibility $visibility): string => $visibility->label(),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ChatRoom::class]);
    }
}
