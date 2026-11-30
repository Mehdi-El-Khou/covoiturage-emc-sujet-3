<?php

namespace App\Form;

use App\Entity\City;
use App\Entity\Stop;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<Stop>
 */
class StopType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $locale = $options['locale'];

        $builder
            ->add('city', EntityType::class, [
                'class' => City::class,
                'label' => 'form.stop_city',
                'placeholder' => 'form.stop_city_placeholder',
                'choice_label' => static fn (City $city): string => $city->getLabel($locale),
                'choice_translation_domain' => false,
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('c')
                    ->orderBy('c.name', 'ASC'),
            ])
            ->add('scheduledAt', DateTimeType::class, [
                'label' => 'form.stop_time',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('priceFromPrevious', IntegerType::class, [
                'label' => 'form.stop_price',
                'required' => false,
                'empty_data' => '0',
                'attr' => ['min' => 0, 'max' => 2000, 'inputmode' => 'numeric'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Stop::class,
            'locale' => 'fr',
        ]);
        $resolver->setAllowedTypes('locale', 'string');
    }
}
