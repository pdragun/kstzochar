<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Blog;
use App\Entity\SportType;
use App\Model\EventPlanRow;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One line of EventPlanType. No field is required in HTML, because an added row may stay empty; EventPlanRow validates.
 * @extends AbstractType<EventPlanRow>
 */
class EventPlanRowType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $year = $options['year'];
        $builder
            ->add('startDate', DateType::class, [
                'label' => 'form.eventPlanType.startDate',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'attr' => ['min' => $year . '-01-01', 'max' => $year . '-12-31'],
            ])
            ->add('endDate', DateType::class, [
                'label' => 'form.eventPlanType.endDate',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'required' => false,
                'attr' => ['min' => $year . '-01-01'],
            ])
            ->add('title', TextType::class, [
                'label' => 'form.eventPlanType.title',
                'empty_data' => '',
                'required' => false,
                'attr' => ['maxlength' => 255],
            ])
            ->add('sportTypes', EntityType::class, [
                'class' => SportType::class,
                'choice_label' => 'shortcut',
                'choice_attr' => static fn (SportType $sportType): array => ['title' => $sportType->getTitle()],
                'label' => 'form.eventPlanType.sportTypes',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ])
            ->add('blog', EntityType::class, [
                'class' => Blog::class,
                'choices' => $options['blogs'],
                'choice_label' => static fn (Blog $blog): string => sprintf(
                    '%s (%s)',
                    $blog->getTitle(),
                    ($blog->getStartDate() ?? $blog->getCreatedAt())->format('Y'),
                ),
                'label' => 'form.eventPlanType.blog',
                'placeholder' => 'form.eventPlanType.blogNone',
                'required' => false,
            ])
            ->add('remove', CheckboxType::class, [
                'label' => 'form.eventPlanType.remove',
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EventPlanRow::class,
            'empty_data' => static fn (FormInterface $form): EventPlanRow
                => new EventPlanRow($form->getConfig()->getOption('year')),
        ]);
        $resolver->setRequired(['year', 'blogs']);
        $resolver->setAllowedTypes('year', 'int');
        $resolver->setAllowedTypes('blogs', Blog::class . '[]');
    }
}
