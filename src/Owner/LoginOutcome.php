<?php

namespace App\Owner;

enum LoginOutcome
{
    case LoggedIn;
    case WrongPassword;
    case Blocked;
    /** Pusty albo zniekształcony OWNER_PASSWORD_HASH: nikt się nie zaloguje. */
    case NotConfigured;
}
