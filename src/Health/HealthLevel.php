<?php

namespace App\Health;

enum HealthLevel: string
{
    case AllWorking = 'ok';
    case SomeFailing = 'partial';
    case AllFailing = 'down';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::AllWorking => 'wszystkie usługi działają',
            self::SomeFailing => 'część usług nie działa',
            self::AllFailing => 'żadna usługa nie działa',
            self::Unknown => 'nieznany (brak aktualnego sprawdzenia)',
        };
    }
}
