<?php

namespace App\Tests;

use App\Tests\Fake\DiscordBotApi;

/**
 * Przypomnienie od bota z przyciskami: wysłanie i odczyt wiadomości Components V2.
 *
 * @phpstan-require-extends AppWebTestCase
 */
trait ReminderMessages
{
    private const ACTION_ROW = 1;
    private const BUTTON = 2;
    private const TEXT_DISPLAY = 10;

    /**
     * Zegar cofnięty na czas dodawania, bo wpis z datą do dziś włącznie byłby od razu zrobiony, a nie zaległy.
     *
     * @param list<array{string, string}> $plans data (od 02.03.2026) i notatka
     *
     * @return string ścieżka strony nastawu, np. /nastawy/7
     */
    private function addPlans(string $batch, array $plans): string
    {
        $this->setNow('2026-03-01 12:00');
        $this->addBatch($batch);
        $this->openBatch($batch);
        $path = $this->client->getRequest()->getPathInfo();
        foreach ($plans as [$date, $note]) {
            $this->addEntry($note, $date);
            self::assertResponseIsSuccessful();
        }
        $this->setNow(self::DEFAULT_NOW);

        return $path;
    }

    /**
     * @return array<string, mixed> wiadomość wysłana przez bota, tak jak Discord odsyła ją potem w kliknięciu
     */
    private function sendReminder(): array
    {
        $this->withDiscordBot();
        $this->withDiscordClicks();
        $result = $this->console(['command' => 'app:reminders:send']);
        self::assertSame(0, $result['exitCode'], $result['errorOutput']);

        return $this->lastBotMessage();
    }

    /**
     * @return array<string, mixed>
     */
    private function lastBotMessage(): array
    {
        $requests = DiscordBotApi::requests();
        self::assertNotEmpty($requests, 'Bot niczego nie wysłał.');
        $body = $requests[array_key_last($requests)]['options']['body'] ?? '';
        self::assertIsString($body);
        $message = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($message);

        return $this->withComponentIds($message);
    }

    /**
     * Discord nadaje kolejne wolne id komponentom, które wysłano bez niego (dokumentacja: Component Reference).
     *
     * @param array<string, mixed> $message
     *
     * @return array<string, mixed>
     */
    private function withComponentIds(array $message): array
    {
        $used = [];
        array_walk_recursive($message, static function (mixed $value, int|string $key) use (&$used): void {
            if ('id' === $key) {
                $used[] = $value;
            }
        });
        self::assertSame($used, array_unique($used), 'Id komponentów są unikalne w wiadomości.');
        $next = 0;
        $assign = static function (array $components) use (&$assign, &$next, $used): array {
            foreach ($components as &$component) {
                if (!isset($component['id'])) {
                    do {
                        ++$next;
                    } while (\in_array($next, $used, true));
                    $component['id'] = $next;
                }
                if (isset($component['components'])) {
                    $component['components'] = $assign($component['components']);
                }
            }

            return $components;
        };
        if (isset($message['components'])) {
            $message['components'] = $assign($message['components']);
        }

        return $message;
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return list<string> teksty i wiersze przycisków („[Zrobione] [Anuluj]”) po kolei
     */
    private function lines(array $message): array
    {
        return array_map(static fn (array $component): string => match ($component['type']) {
            self::TEXT_DISPLAY => $component['content'],
            self::ACTION_ROW => implode(' ', array_map(static fn (array $button): string => sprintf('[%s]', $button['label']), $component['components'])),
            default => self::fail(sprintf('Nieznany komponent %s.', json_encode($component))),
        }, array_values($message['components'] ?? []));
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return list<string>
     */
    private function linesWithoutLinks(array $message): array
    {
        return array_map(static fn (string $line): string => (string) preg_replace('/ → \S+$/u', '', $line), $this->lines($message));
    }

    /**
     * @param array<string, mixed> $message
     */
    private function textLength(array $message): int
    {
        return mb_strlen(implode('', array_column($message['components'], 'content')));
    }

    /**
     * @param array<string, mixed> $message
     *
     * @return list<array<string, mixed>>
     */
    private function buttons(array $message): array
    {
        return array_merge(...array_map(
            static fn (array $component): array => array_values(array_filter(
                $component['components'] ?? [],
                static fn (array $child): bool => self::BUTTON === $child['type'],
            )),
            $message['components'] ?? [],
        ));
    }
}
