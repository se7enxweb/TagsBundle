<?php

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PhpCsFixer' => true,
        '@PhpCsFixer:risky' => true,

        // Overrides for rules included in PhpCsFixer rule sets
        'concat_space' => ['spacing' => 'one'],
        'method_chaining_indentation' => false,
        'multiline_whitespace_before_semicolons' => false,
        'native_function_invocation' => false,
        'no_superfluous_phpdoc_tags' => false,
        'php_unit_internal_class' => false,
        'php_unit_set_up_tear_down_visibility' => false,
        'php_unit_test_case_static_method_calls' => ['call_type' => 'self'],
        'php_unit_test_class_requires_covers' => false,
        'phpdoc_align' => false,
        'phpdoc_no_alias_tag' => false,
        'phpdoc_types_order' => ['null_adjustment' => 'always_last', 'sort_algorithm' => 'none'],
        'single_line_comment_style' => false,
        'visibility_required' => ['elements' => ['property', 'method']],
        'yoda_style' => false,

        // Rules added to the rule sets, or changed, after this line's code was written.
        // They are kept as the line had them, so the check guards the style the code follows.
        'fully_qualified_strict_types' => false,
        'global_namespace_import' => false,
        'nullable_type_declaration_for_default_null_value' => false,
        'ordered_imports' => ['imports_order' => null, 'sort_algorithm' => 'alpha'],
        'phpdoc_order' => ['order' => ['param', 'throws', 'return']],
        'phpdoc_separation' => false,
        'string_implicit_backslashes' => false,
        'single_line_empty_body' => false,
        'php_unit_data_provider_name' => false,
        'php_unit_data_provider_return_type' => false,
        'php_unit_data_provider_static' => false,

        // Additional rules
        'mb_str_functions' => true,
        'static_lambda' => true,
    ])
    ->setFinder(
        PhpCsFixer\Finder::create()
            ->exclude(['vendor', 'node_modules', 'var'])
            ->notPath('bootstrap.php')
            ->in(__DIR__)
    )
;
