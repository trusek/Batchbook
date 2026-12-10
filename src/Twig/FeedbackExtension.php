<?php

namespace App\Twig;

use App\Feedback\FeedbackDialog;
use Symfony\Component\Form\FormView;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Funkcje dialogu „Zgłoś uwagę” (templates/feedback/_dialog.html.twig), żeby kontrolery
 * nie musiały przekazywać formularza do każdego widoku.
 */
final class FeedbackExtension extends AbstractExtension
{
    public function __construct(private readonly FeedbackDialog $dialog)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('feedback_configured', $this->dialog->isConfigured(...)),
            new TwigFunction('feedback_form', $this->form(...)),
        ];
    }

    public function form(): FormView
    {
        return $this->dialog->form()->createView();
    }
}
