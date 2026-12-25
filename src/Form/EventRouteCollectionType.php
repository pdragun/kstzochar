<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\EventRoute;
use App\Form\EventListener\RemoveEmptyRoutesSubscriber;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The routes of an invitation or a chronicle: a framed group whose routes can be added and removed
 * @extends AbstractType<iterable<EventRoute>>
 */
class EventRouteCollectionType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventSubscriber(new RemoveEmptyRoutesSubscriber());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'entry_type' => EventRouteType::class,
            'entry_options' => ['label' => false, 'row_attr' => ['class' => 'mb-3 form-group-item']],
            'allow_add' => true,
            'allow_delete' => true,
            'by_reference' => false,
            'row_attr' => ['class' => 'mb-3 form-group-box'],
            // read by assets/js/a2lixSfCollection.js; the form theme translates no data attributes
            'attr' => [
                'data-entry-add-label' => $this->translator->trans('form.eventRouteType.add'),
                'data-entry-remove-label' => $this->translator->trans('form.eventRouteType.remove'),
            ],
        ]);
    }

    public function getParent(): string
    {
        return CollectionType::class;
    }
}
