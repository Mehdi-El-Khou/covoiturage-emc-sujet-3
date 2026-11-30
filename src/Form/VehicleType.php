<?php

namespace App\Form;

use App\Entity\Vehicle;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<Vehicle>
 */
class VehicleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $fileConstraints = [
            new Assert\NotBlank(message: 'vehicle.photo.required'),
            new Assert\File(
                maxSize: '3M',
                mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                mimeTypesMessage: 'vehicle.photo.type',
                maxSizeMessage: 'vehicle.photo.size',
            ),
        ];

        $builder
            ->add('brand', TextType::class, [
                'label' => 'form.vehicle_brand',
                'attr' => ['placeholder' => 'Dacia'],
            ])
            ->add('model', TextType::class, [
                'label' => 'form.vehicle_model',
                'attr' => ['placeholder' => 'Logan'],
            ])
            ->add('color', TextType::class, [
                'label' => 'form.vehicle_color',
                'required' => false,
            ])
            ->add('plate', TextType::class, [
                'label' => 'form.vehicle_plate',
                'attr' => ['placeholder' => '12345-A-33', 'dir' => 'ltr'],
            ])
            ->add('seats', IntegerType::class, [
                'label' => 'form.vehicle_seats',
                'help' => 'form.vehicle_seats_help',
                'attr' => ['min' => 1, 'max' => 8],
            ])
            ->add('photoFrontFile', FileType::class, [
                'label' => 'form.vehicle_photo_front',
                'help' => 'form.vehicle_photo_front_help',
                'mapped' => false,
                'required' => true,
                'constraints' => $fileConstraints,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
            ->add('photoRearFile', FileType::class, [
                'label' => 'form.vehicle_photo_rear',
                'help' => 'form.vehicle_photo_rear_help',
                'mapped' => false,
                'required' => true,
                'constraints' => $fileConstraints,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
            ->add('registrationCardRectoFile', FileType::class, [
                'label' => 'form.vehicle_card_recto',
                'help' => 'form.vehicle_card_recto_help',
                'mapped' => false,
                'required' => true,
                'constraints' => $fileConstraints,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
            ->add('registrationCardVersoFile', FileType::class, [
                'label' => 'form.vehicle_card_verso',
                'help' => 'form.vehicle_card_verso_help',
                'mapped' => false,
                'required' => true,
                'constraints' => $fileConstraints,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Vehicle::class,
        ]);
    }
}
