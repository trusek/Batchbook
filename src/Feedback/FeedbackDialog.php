<?php

namespace App\Feedback;

use App\Form\FeedbackFormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Stan dialogu „Zgłoś uwagę” (templates/feedback/_dialog.html.twig) w pasku bocznym każdej strony.
 * Domyślnie pusty formularz ze ścieżką bieżącej strony; po wysłaniu FeedbackController
 * przekazuje do szablonu wysłany formularz i wynik zgłoszenia (zmienna `feedback`).
 */
final class FeedbackDialog
{
    public function __construct(
        private readonly Feedback $feedback,
        private readonly FormFactoryInterface $formFactory,
        private readonly RequestStack $requests,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->feedback->isConfigured();
    }

    /**
     * @return FormInterface<array{title: ?string, description: ?string, path: ?string}>
     */
    public function form(): FormInterface
    {
        $path = $this->requests->getMainRequest()?->getPathInfo() ?? '/';

        return $this->formFactory->create(FeedbackFormType::class, ['title' => null, 'description' => null, 'path' => $path], [
            'action' => $this->urls->generate('feedback_report'),
        ]);
    }
}
