<?php

namespace App\Tests\Tools\PHPStan;

use App\Tools\PHPStan\NoFindRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<NoFindRule>
 */
final class NoFindRuleTest extends RuleTestCase
{
    private const MESSAGE = 'find() takes the entity from the identity map, bypassing SoftDeleteFilter: use findOneBy([\'id\' => ...]) (docs/adr/0002-soft-delete-via-doctrine-filter.md).';

    protected function getRule(): Rule
    {
        return new NoFindRule();
    }

    public function testReportsFindOnRepositoriesAndEntityManager(): void
    {
        $this->analyse([__DIR__.'/data/find-bypassing-soft-delete.php'], [
            [self::MESSAGE, 20],
            [self::MESSAGE, 21],
            [self::MESSAGE, 22],
        ]);
    }
}
