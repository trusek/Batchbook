<?php

namespace App\Controller;

use App\Feedback\Feedback;
use App\Feedback\FeedbackFailure;
use App\Feedback\FeedbackFormFactory;
use App\Feedback\FeedbackResult;
use App\Owner\OwnerAuthenticator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class FeedbackController extends AbstractController
{
    /**
     * Submission of the "Report feedback" form from the sidebar dialog. The form is in the Turbo frame
     * "feedback", so the response replaces only the dialog content; without JS it is a page with the dialog
     * open.
     */
    #[IsGranted(OwnerAuthenticator::ROLE)]
    #[Route('/feedback', name: 'feedback_report', methods: ['POST'])]
    public function report(Request $request, FeedbackFormFactory $forms, Feedback $feedback): Response
    {
        $form = $forms->create();
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->renderDialog($form, null, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $data = $form->getData();
        $path = (string) $data['path'];
        $result = $feedback->report((string) $data['title'], (string) $data['description'], $path);

        if ($result->isCreated()) {
            return $this->renderDialog($forms->create($path), $result, Response::HTTP_OK);
        }

        return $this->renderDialog($form, $result, FeedbackFailure::NotConfigured === $result->failure
            ? Response::HTTP_SERVICE_UNAVAILABLE
            : Response::HTTP_BAD_GATEWAY);
    }

    /**
     * The status is set by hand: render() itself sets 422 only for a form passed directly (as in
     * BatchController), and here a valid form also ends in an error, 502 (GitHub) or 503 (no configuration).
     *
     * @param FormInterface<array{title: ?string, description: ?string, path: ?string}> $form
     */
    private function renderDialog(FormInterface $form, ?FeedbackResult $result, int $status): Response
    {
        return $this->render('feedback/report.html.twig', [
            'feedback' => ['form' => $form->createView(), 'result' => $result],
        ], new Response(status: $status));
    }
}
