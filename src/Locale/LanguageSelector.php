<?php

namespace App\Locale;

use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * The language each visitor chose in the sidebar, or APP_LOCALE when they have not chosen. Discord messages have no visitor,
 * so they are always in APP_LOCALE: those sent by cron and those updated after a click, because Discord sends no cookie.
 */
final class LanguageSelector
{
    public const COOKIE = 'locale';

    public function __construct(
        #[Autowire(env: 'APP_LOCALE')]
        private readonly string $defaultLocale,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * Before Symfony's LocaleAwareListener (priority 15), which passes the locale of the request to the translator.
     */
    #[AsEventListener(priority: 16)]
    public function onRequest(RequestEvent $event): void
    {
        $chosen = Language::tryFrom($event->getRequest()->cookies->getString(self::COOKIE));
        $event->getRequest()->setLocale(($chosen ?? $this->defaultLanguage())->value);
    }

    #[AsEventListener]
    public function onCommand(ConsoleCommandEvent $event): void
    {
        $this->localeSwitcher->setLocale($this->defaultLanguage()->value);
    }

    private function defaultLanguage(): Language
    {
        return Language::tryFrom(trim($this->defaultLocale)) ?? Language::English;
    }
}
