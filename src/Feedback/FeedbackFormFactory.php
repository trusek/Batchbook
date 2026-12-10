<?php

namespace App\Feedback;

use App\Form\FeedbackFormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tworzy pusty formularz „Zgłoś uwagę” (FeedbackFormType) wysyłany do FeedbackController,
 * z ukrytym polem ścieżki strony, z której się zgłasza.
 */
final class FeedbackFormFactory
{
    public function __construct(
        private readonly FormFactoryInterface $formFactory,
        private readonly RequestStack $requests,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @param string|null $path ścieżka strony zgłoszenia; domyślnie ścieżka bieżącego żądania
     *
     * @return FormInterface<array{title: ?string, description: ?string, path: ?string}>
     */
    public function create(?string $path = null): FormInterface
    {
        $path ??= $this->requests->getMainRequest()?->getPathInfo() ?? '/';

        return $this->formFactory->create(FeedbackFormType::class, ['title' => null, 'description' => null, 'path' => $path], [
            'action' => $this->urls->generate('feedback_report'),
        ]);
    }
}
