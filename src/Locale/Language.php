<?php

namespace App\Locale;

enum Language: string
{
    case English = 'en';
    case Polish = 'pl';

    /**
     * In the language itself, so that someone who does not read the current one can find it.
     */
    public function nativeName(): string
    {
        return match ($this) {
            self::English => 'English',
            self::Polish => 'Polski',
        };
    }
}
