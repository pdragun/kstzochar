<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\EventPlanType;
use App\Model\EventPlan;
use App\Repository\EventRepository;
use App\Service\EventPlanEditor;
use App\Service\EventPlanTextParser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\ClickableInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Planned Event
 */
class EventPlanController extends AbstractController
{
    /**
     * Show list of years
     * @return Response Show list of years
     */
    #[Route('/plan', name: 'plan', methods: ['GET'])]
    public function index(EventRepository $eventRepository): Response
    {
        $maxYear = $eventRepository->findMaxStartYear();
        if (!$this->isGranted('ROLE_ADMIN')) {
            if ($maxYear === null) {
                throw $this->createNotFoundException();
            }

            return $this->render('event_plan/showEvent.html.twig', ['maxYear' => $maxYear]);
        }

        $draftYears = $eventRepository->findDraftYears();
        $knownYears = array_filter([$maxYear, ...$draftYears]);

        return $this->render('event_plan/showEvent.html.twig', [
            'maxYear' => $maxYear,
            'draftYears' => $draftYears,
            'nextYear' => $knownYears === [] ? (int) date('Y') : max($knownYears) + 1,
        ]);
    }

    /**
     * Show list of events per year
     * @return Response Show list of events
     */
    #[Route(
        '/plan/{year}',
        name: 'plan_show_by_Year',
        requirements: ['year' => '\d+'],
        methods: ['GET'],
    )]
    public function showByYear(int $year, EventRepository $eventRepository): Response
    {
        $planYear = $eventRepository->getPreparedByYear($year);
        if ($planYear === []) {
            throw $this->createNotFoundException();
        }
        
        return $this->render('event_plan/showListByYear.html.twig', [
            'year' => $planYear,
            'yearInUrl' => $year,
        ]);
    }

    /** Edit the whole plan of a year at once; a year without events starts empty */
    #[Route(
        '/plan/{year}/upravit',
        name: 'plan_edit',
        requirements: ['year' => '20\d{2}'],
        methods: ['GET', 'POST'],
    )]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(
        int $year,
        Request $request,
        EventPlanEditor $editor,
        EventPlanTextParser $textParser,
        EventRepository $eventRepository,
        TranslatorInterface $translator,
        #[CurrentUser] User $user,
    ): RedirectResponse|Response {
        $plan = $editor->load($year);
        $form = $this->createForm(EventPlanType::class, $plan, ['year' => $year]);
        $form->handleRequest($request);

        // Rows from the pasted text only go into the table, for the admin to check and save. An error of the form itself
        // (an outdated page, a request without a token) is shown instead.
        if ($form->isSubmitted() && self::isClicked($form, 'fill') && count($form->getErrors()) === 0) {
            $parsed = $textParser->parse((string) $form->get('text')->getData(), $year);
            $added = $plan->addRows($parsed['rows']);
            $this->addFlash($added > 0 ? 'info' : 'warning', $translator->trans('templates.eventPlan.flash.filled', ['%count%' => $added]));
            if ($parsed['rest'] !== '') {
                $this->addFlash('warning', $translator->trans('templates.eventPlan.flash.unread'));
            }

            $form = $this->createForm(EventPlanType::class, $plan, ['year' => $year]);
            $form->get('text')->setData($parsed['rest']);

            return $this->render('event_plan/edit.html.twig', ['form' => $form, 'plan' => $plan]);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $editor->save($plan, $user, self::isClicked($form, 'publish'));

            $public = $eventRepository->findByYear($year) !== [];
            $this->addFlash('success', $translator->trans(
                $public ? 'templates.eventPlan.flash.saved' : 'templates.eventPlan.flash.draftSaved',
                ['%year%' => $year],
            ));

            return $this->redirectToRoute($public ? 'plan_show_by_Year' : 'plan_edit', ['year' => $year]);
        }

        return $this->render('event_plan/edit.html.twig', ['form' => $form, 'plan' => $plan]);
    }

    /** @param FormInterface<EventPlan> $form */
    private static function isClicked(FormInterface $form, string $button): bool
    {
        $field = $form->get($button);

        return $field instanceof ClickableInterface && $field->isClicked();
    }
}
