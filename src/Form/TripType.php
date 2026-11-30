<?php

namespace App\Form;

use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<Trip>
 */
class TripType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var User $driver */
        $driver = $options['driver'];

        $builder
            ->add('vehicle', EntityType::class, [
                'class' => Vehicle::class,
                'label' => 'form.trip_vehicle',
                'choice_label' => static fn (Vehicle $vehicle): string => sprintf('%s · %s', $vehicle->getLabel(), $vehicle->getPlate()),
                'choice_translation_domain' => false,
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('v')
                    ->andWhere('v.owner = :owner')
                    ->setParameter('owner', $driver)
                    ->orderBy('v.id', 'ASC'),
            ])
            ->add('seatsTotal', IntegerType::class, [
                'label' => 'form.trip_seats',
                'help' => 'form.trip_seats_help',
                'attr' => ['min' => 1, 'max' => 8],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'form.trip_description',
                'help' => 'form.trip_description_help',
                'required' => false,
                'attr' => ['rows' => 3, 'maxlength' => 600],
            ])
            ->add('stops', CollectionType::class, [
                'entry_type' => StopType::class,
                'entry_options' => ['locale' => $options['locale'], 'label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'label' => false,
                'error_bubbling' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Trip::class,
            'locale' => 'fr',
        ]);
        $resolver->setRequired('driver');
        $resolver->setAllowedTypes('driver', User::class);
        $resolver->setAllowedTypes('locale', 'string');
    }
}
