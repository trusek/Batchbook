<?php

namespace App\Controller;

use App\Feedback\Feedback;
use App\Feedback\FeedbackFailure;
use App\Feedback\FeedbackFormFactory;
use App\Feedback\FeedbackResult;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class FeedbackController extends AbstractController
{
    /**
     * Wysyłka formularza „Zgłoś uwagę” z dialogu w pasku bocznym. Formularz jest w ramce Turbo "feedback",
     * więc odpowiedź podmienia tylko zawartość dialogu; bez JS to strona z otwartym dialogiem.
     * Sukces: 200 z numerem i linkiem do issue oraz ukrytym pustym formularzem na następne zgłoszenie.
     * Błąd walidacji: 422. Błąd GitHuba lub brak konfiguracji: 502 / 503 z formularzem wypełnionym
     * wpisaną treścią i komunikatem.
     */
    #[Route('/uwagi', name: 'feedback_report', methods: ['POST'])]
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
     * Status ustawiany ręcznie: render() sam ustawia 422 tylko dla formularza przekazanego wprost
     * (jak w BatchController), a tu poprawny formularz też kończy się błędem, 502 (GitHub) albo 503 (brak konfiguracji).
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
