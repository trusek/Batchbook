<?php

// Tylko mechaniczna część zasady o komentarzach (CODING_STANDARDS.md); stylu kodu nie wymusza.
$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['var', 'tests/Tools/PHPStan/data'])
    // Pliki zarządzane przez Symfony (Flex, generowany reference.php): ręczne zmiany nadpisze framework.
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
