<?php

namespace App\Controller;

use App\Feedback\Feedback;
use App\Feedback\FeedbackDialog;
use App\Feedback\FeedbackFailure;
use App\Feedback\FeedbackResult;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class FeedbackController extends AbstractController
{
    /**
     * Wysyłka formularza „Zgłoś uwagę” z dialogu w pasku bocznym. Formularz jest w ramce Turbo "feedback",
     * więc odpowiedź podmienia tylko zawartość dialogu; bez JS to strona z otwartym dialogiem.
     * Sukces: 200 z numerem i linkiem do issue. Błąd walidacji: 422. Błąd GitHuba lub brak konfiguracji:
     * 502 / 503 z formularzem wypełnionym wpisaną treścią i komunikatem.
     */
    #[Route('/uwagi', name: 'feedback_report', methods: ['POST'])]
    public function report(Request $request, FeedbackDialog $dialog, Feedback $feedback): Response
    {
        $form = $dialog->form();
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('feedback/report.html.twig', [
                'feedback' => ['form' => $form->createView(), 'result' => null],
            ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $data = $form->getData();
        $result = $feedback->report((string) $data['title'], (string) $data['description'], (string) $data['path']);

        return $this->render('feedback/report.html.twig', [
            'feedback' => ['form' => $form->createView(), 'result' => $result],
        ], new Response(status: $this->status($result)));
    }

    private function status(FeedbackResult $result): int
    {
        return match ($result->failure) {
            null => Response::HTTP_OK,
            FeedbackFailure::NotConfigured => Response::HTTP_SERVICE_UNAVAILABLE,
            default => Response::HTTP_BAD_GATEWAY,
        };
    }
}
