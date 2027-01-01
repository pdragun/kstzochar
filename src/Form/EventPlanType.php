<?php

declare(strict_types=1);

namespace App\Form;

use App\Model\EventPlan;
use App\Repository\BlogRepository;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The whole plan of a year, one row per event
 * @extends AbstractType<EventPlan>
 */
class EventPlanType extends AbstractType
{
    public function __construct(private readonly BlogRepository $blogRepository)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('rows', CollectionType::class, [
                'label' => false,
                'entry_type' => EventPlanRowType::class,
                'entry_options' => [
                    'label' => false,
                    'year' => $options['year'],
                    'blogs' => $this->blogRepository->findForPlan($options['year']),
                ],
                'allow_add' => true,
                // a row missing from the request is left out of the plan, which EventPlanEditor takes as "unchanged"
                'allow_delete' => true,
            ])
            ->add('version', HiddenType::class)
            ->add('save', SubmitType::class, ['label' => 'form.eventPlanType.save'])
            ->add('publish', SubmitType::class, ['label' => 'form.eventPlanType.publish'])
            // after the save buttons, because Enter in a field uses the form's first button
            ->add('text', TextareaType::class, [
                'label' => 'form.eventPlanType.text',
                'help' => 'form.eventPlanType.textHelp',
                'mapped' => false,
                'required' => false,
                // a tab at the end is the last row's empty cell
                'trim' => false,
                'attr' => ['rows' => 8],
            ])
            ->add('fill', SubmitType::class, ['label' => 'form.eventPlanType.fill'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EventPlan::class]);
        $resolver->setRequired('year');
        $resolver->setAllowedTypes('year', 'int');
    }
}
