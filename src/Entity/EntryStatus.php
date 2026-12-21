<?php

namespace App\Entity;

enum EntryStatus: string
{
    case Planned = 'planned';
    case Done = 'done';
    case Cancelled = 'cancelled';
}
