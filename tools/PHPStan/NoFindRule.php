<?php

namespace App\Tools\PHPStan;

use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Miękkie usuwanie pilnuje SoftDeleteFilter, a find() go omija: gdy encja jest już w mapie tożsamości,
 * wraca bez zapytania, więc także usunięta. Zakazuje find() na repozytoriach i menedżerze encji.
 *
 * @implements Rule<Node\Expr\MethodCall>
 */
final class NoFindRule implements Rule
{
    private const RECEIVERS = [ObjectRepository::class, ObjectManager::class];

    public function getNodeType(): string
    {
        return Node\Expr\MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Node\Identifier || 'find' !== $node->name->toLowerString()) {
            return [];
        }

        $receiver = $scope->getType($node->var);
        foreach (self::RECEIVERS as $class) {
            if ((new ObjectType($class))->isSuperTypeOf($receiver)->yes()) {
                return [
                    RuleErrorBuilder::message('find() bierze encję z mapy tożsamości z pominięciem SoftDeleteFilter: użyj findOneBy([\'id\' => …]) (docs/adr/0002-miekkie-usuwanie-przez-filtr-doctrine.md).')
                        ->identifier('app.noFind')
                        ->build(),
                ];
            }
        }

        return [];
    }
}
