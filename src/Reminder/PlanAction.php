<?php

namespace App\Reminder;

/**
 * Akcja przycisku w Przypomnieniu. Wartości są w przyciskach wysłanych już wiadomości, które mają działać bezterminowo,
 * więc nie wolno ich zmieniać.
 */
enum PlanAction: string
{
    case Done = 'done';
    case Cancel = 'cancel';

    public function label(): string
    {
        return match ($this) {
            self::Done => 'Zrobione',
            self::Cancel => 'Anuluj',
        };
    }

    public function question(): string
    {
        return match ($this) {
            self::Done => 'Oznaczyć jako zrobione?',
            self::Cancel => 'Anulować plan?',
        };
    }
}
