<?php
/**
 * Autoloader for Wayfare dependencies (Symfony Mailer, Symfony Mime, PSR)
 */
spl_autoload_register(function ($class) {
    $prefixes = [
        'Symfony\\Component\\Mailer\\' => __DIR__ . '/symfony/mailer/',
        'Symfony\\Component\\Mime\\' => __DIR__ . '/symfony/mime/',
        'Symfony\\Contracts\\EventDispatcher\\' => __DIR__ . '/symfony/event-dispatcher-contracts/',
        'Psr\\EventDispatcher\\' => __DIR__ . '/psr/event-dispatcher/',
        'Psr\\Log\\' => __DIR__ . '/psr/log/',
    ];

    foreach ($prefixes as $prefix => $baseDir) {
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) !== 0) {
            continue;
        }

        $relativeClass = substr($class, $len);
        $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

        if (file_exists($file)) {
            require_once $file;
            return true;
        }
    }
    return false;
});
