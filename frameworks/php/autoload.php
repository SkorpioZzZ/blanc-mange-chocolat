<?php

declare(strict_types=1);

/**
 * Autoloader PSR-4 minimal du framework.
 *
 * Problème résolu : sans autoloader, il faudrait un `require` par classe.
 * Ici, quand PHP rencontre une classe inconnue (ex. Framework\Http\Request),
 * il appelle cette fonction, qui traduit le nom de la classe en chemin de fichier :
 *
 *   Framework\Http\Request  →  frameworks/php/src/Http/Request.php
 *
 * C'est la convention PSR-4 : un préfixe d'espace de noms correspond à un dossier.
 * Composer fait la même chose ; on l'écrit nous-mêmes pour ne dépendre d'aucun outil
 * à l'exécution et pouvoir l'expliquer ligne par ligne.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Framework\\';
    $baseDir = __DIR__ . '/src/';

    // La classe n'appartient pas au framework : on laisse un autre autoloader s'en charger.
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = $baseDir . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require $file;
    }
});
