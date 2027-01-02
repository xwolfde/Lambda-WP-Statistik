<?php

declare(strict_types=1);

namespace Xwolf\Lambda;

/** Load only our namespace. Leave unrelated or unknown names to other loaders. */
function autoload(string $className): void {
    $prefix = __NAMESPACE__ . '\\';
    if (strncmp($className, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $parts = explode('\\', substr($className, strlen($prefix)));
    foreach ($parts as $part) {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $part)) {
            return;
        }
    }

    $file = __DIR__ . '/' . implode('/', $parts) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
}

spl_autoload_register(__NAMESPACE__ . '\\autoload');
