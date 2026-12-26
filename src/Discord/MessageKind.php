<?php

namespace App\Discord;

/**
 * The kind of a Discord message; the value goes into the context of the log record.
 */
enum MessageKind: string
{
    /** Reminder (GLOSSARY). */
    case Reminder = 'reminder';
    /** Service Health (GLOSSARY): a message about services that do not work. */
    case ServiceStatus = 'service_status';
}
