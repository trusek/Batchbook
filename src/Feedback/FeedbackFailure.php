<?php

namespace App\Feedback;

use Symfony\Component\Translation\TranslatableMessage;

enum FeedbackFailure
{
    case NotConfigured;
    case InvalidToken;
    case NoPermission;
    case GitHubUnavailable;

    public function message(): TranslatableMessage
    {
        return match ($this) {
            self::NotConfigured => new TranslatableMessage('Feedback is not configured: GITHUB_TOKEN is missing in .env, see README.'),
            self::InvalidToken => new TranslatableMessage('GitHub rejected the token: it is invalid or has expired. Generate a new token and replace GITHUB_TOKEN in .env (instructions in README).'),
            self::NoPermission => new TranslatableMessage('The token has no permission to create issues in %repository%. Generate a token with the "Issues: read and write" permission for that repository (instructions in README).', ['%repository%' => Feedback::REPOSITORY]),
            self::GitHubUnavailable => new TranslatableMessage('GitHub is not responding, try again later.'),
        };
    }
}
