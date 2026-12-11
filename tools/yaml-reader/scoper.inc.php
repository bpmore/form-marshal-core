<?php

return [
    'prefix' => 'Bpmore\\FormMarshalCore\\Vendor',
    'php-version' => '7.4',
    'expose-global-functions' => false,
    'expose-global-classes' => false,
    'expose-global-constants' => false,
    'patchers' => [
        static function (string $file, string $prefix, string $contents): string {
            if (basename($file) !== 'Inline.php') {
                return $contents;
            }
            // PHP does not resolve unqualified functions in a parent namespace.
            $namespace = 'namespace ' . $prefix . '\\Symfony\\Component\\Yaml;';
            return str_replace($namespace, $namespace . "\n\nuse function " . $prefix . '\\trigger_deprecation;', $contents);
        },
    ],
];
