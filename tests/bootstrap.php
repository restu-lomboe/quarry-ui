<?php

// Uses Composer's autoloader when available, otherwise a tiny PSR-4 loader
// (the core classes only need plain PHP, no Laravel).
if (is_file(__DIR__.'/../vendor/autoload.php')) {
    require __DIR__.'/../vendor/autoload.php';

    return;
}

spl_autoload_register(function (string $class): void {
    $prefix = 'DeveloperAwam\\Quarry\\';

    if (str_starts_with($class, $prefix)) {
        $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

        if (is_file($file)) {
            require $file;
        }
    }
});
