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
 * Soft delete is guarded by SoftDeleteFilter, and find() bypasses it: when the entity is already in the identity map,
 * it is returned without a query, so also a deleted one. Forbids find() on repositories and the entity manager.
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
                    RuleErrorBuilder::message('find() takes the entity from the identity map, bypassing SoftDeleteFilter: use findOneBy([\'id\' => ...]) (docs/adr/0002-soft-delete-via-doctrine-filter.md).')
                        ->identifier('app.noFind')
                        ->build(),
                ];
            }
        }

        return [];
    }
}
