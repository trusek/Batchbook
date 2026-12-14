<?php

namespace App\Discord;

/**
 * Rodzaj wiadomości na Discorda; wartość trafia do kontekstu wpisu w logu.
 */
enum MessageKind: string
{
    /** Przypomnienie (GLOSSARY). */
    case Reminder = 'reminder';
    /** Stan usług (GLOSSARY): wiadomość o niedziałających usługach. */
    case ServiceStatus = 'service_status';
}
