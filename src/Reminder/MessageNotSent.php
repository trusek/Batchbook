<?php

namespace App\Reminder;

/**
 * Discord nie przyjął wiadomości; komunikat nadaje się do logu (bez URL-a webhooka).
 */
final class MessageNotSent extends \RuntimeException
{
}
