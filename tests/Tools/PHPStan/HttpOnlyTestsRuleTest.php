<?php

namespace App\Tests\Tools\PHPStan;

use App\Tools\PHPStan\HttpOnlyTestsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<HttpOnlyTestsRule>
 */
final class HttpOnlyTestsRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new HttpOnlyTestsRule();
    }

    public function testReportsTestReachingPastHttpToDatabase(): void
    {
        $this->analyse([__DIR__.'/data/test-bypassing-http.php'], [
            ['Tests go through HTTP only: do not use App\Repository\BatchRepository.', 6],
            ['Tests go through HTTP only: do not use Doctrine\DBAL\Connection.', 7],
            ['Tests go through HTTP only: do not use Doctrine\ORM\EntityManagerInterface.', 8],
            ['Tests go through HTTP only: do not use Doctrine\ORM\EntityManagerInterface.', 15],
        ]);
    }

    public function testIgnoresProductionCode(): void
    {
        $this->analyse([__DIR__.'/data/production-code-using-repository.php'], []);
    }
}
