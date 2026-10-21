<?php

/**
 * Autoloader for the classes of the garzelice/social plugin.
 *
 * Kirby does not autoload plugin classes on its own.
 */

spl_autoload_register(function (string $class): void {
    $prefix = 'Kirby\\Garzelice\\';

    if (str_starts_with($class, $prefix) === false) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    // namespaces map to directories, e.g.
    // `Kirby\Garzelice\Newsletter\Renderer` → `Newsletter/Renderer.php`
    $relative = str_replace('\\', '/', $relative);
    $file     = __DIR__ . '/classes/' . $relative . '.php';

    if (is_file($file) === true) {
        require_once $file;
    }
});
