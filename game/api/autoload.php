<?php

declare(strict_types=1);

/**
 * Autoloader PSR-4 du code du jeu : Game\Compte\JoueurRepository → game/api/src/Compte/JoueurRepository.php
 *
 * Même principe que frameworks/php/autoload.php, avec un autre préfixe. Les deux
 * autoloaders cohabitent : chacun ignore les classes qui ne sont pas les siennes.
 */
require __DIR__ . '/../../frameworks/php/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Game\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
