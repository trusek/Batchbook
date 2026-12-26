<?php

namespace App\Health;

/**
 * The check of one service of Service Health (Service). Each service knows its own rules (what "works" means and
 * what to fix), and ServiceHealth only collects the results.
 */
interface ServiceCheck
{
    public function check(\DateTimeImmutable $now): CheckResult;
}
