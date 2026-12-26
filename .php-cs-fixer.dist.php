<?php

// Only the mechanical part of the comments rule (CODING_STANDARDS.md); it does not enforce code style.
$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['var', 'tests/Tools/PHPStan/data'])
    // Files managed by Symfony (Flex, the generated reference.php): the framework will overwrite manual changes.
    ->notPath([
        'config/bundles.php',
        'config/reference.php',
    ])
;

return (new PhpCsFixer\Config())
    ->setRules([
        'no_superfluous_phpdoc_tags' => true,
        'no_empty_phpdoc' => true,
        'phpdoc_trim' => true,
    ])
    ->setFinder($finder)
;
