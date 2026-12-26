<?php

namespace App\Twig;

use App\Feedback\Feedback;
use App\Feedback\FeedbackFormFactory;
use Symfony\Component\Form\FormView;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Functions for the "Report feedback" dialog (templates/feedback/_dialog.html.twig), so controllers do not have to
 * pass the form to every view.
 */
final class FeedbackExtension extends AbstractExtension
{
    public function __construct(
        private readonly Feedback $feedback,
        private readonly FeedbackFormFactory $forms,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('feedback_configured', $this->feedback->isConfigured(...)),
            new TwigFunction('feedback_form', $this->form(...)),
        ];
    }

    public function form(): FormView
    {
        return $this->forms->create()->createView();
    }
}
