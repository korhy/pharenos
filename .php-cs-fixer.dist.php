<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    // node_modules may ship PHP of its own, which is not ours to style.
    ->exclude(['var', 'node_modules'])
    ->notPath([
        'config/bundles.php',
        'config/reference.php',
    ])
;

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        // Global rule 5 (CLAUDE.md): strict typing in every PHP file.
        'declare_strict_types' => true,
    ])
    ->setFinder($finder)
;
