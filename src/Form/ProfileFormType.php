<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<User>
 */
class ProfileFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $imageFile = [
            new Assert\File(
                maxSize: '3M',
                mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                mimeTypesMessage: 'user.photo.type',
                maxSizeMessage: 'user.photo.size',
            ),
        ];

        $builder
            ->add('photoFile', FileType::class, [
                'label' => 'form.profile_photo',
                'help' => 'form.profile_photo_help',
                'mapped' => false,
                'required' => false,
                'constraints' => $imageFile,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
            ->add('firstName', TextType::class, ['label' => 'form.first_name'])
            ->add('lastName', TextType::class, ['label' => 'form.last_name'])
            ->add('phone', TelType::class, [
                'label' => 'form.phone',
                'required' => false,
                'attr' => ['placeholder' => '+212 6 12 34 56 78', 'dir' => 'ltr'],
            ])
            ->add('nationalIdRectoFile', FileType::class, [
                'label' => 'form.national_id_recto',
                'help' => 'form.national_id_recto_help',
                'mapped' => false,
                'required' => false,
                'constraints' => $imageFile,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
            ->add('nationalIdVersoFile', FileType::class, [
                'label' => 'form.national_id_verso',
                'help' => 'form.national_id_verso_help',
                'mapped' => false,
                'required' => false,
                'constraints' => $imageFile,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
            ->add('licensePhotoRectoFile', FileType::class, [
                'label' => 'form.license_photo_recto',
                'help' => 'form.license_photo_recto_help',
                'mapped' => false,
                'required' => false,
                'constraints' => $imageFile,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
            ->add('licensePhotoVersoFile', FileType::class, [
                'label' => 'form.license_photo_verso',
                'help' => 'form.license_photo_verso_help',
                'mapped' => false,
                'required' => false,
                'constraints' => $imageFile,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
            ->add('bio', TextareaType::class, [
                'label' => 'form.bio',
                'help' => 'form.bio_help',
                'required' => false,
                'attr' => ['rows' => 4, 'maxlength' => 500],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
