<?php

declare(strict_types=1);

/**
 * Mini lanceur de tests, sans dépendance : php frameworks/php/tests/run.php
 *
 * Chaque fichier *Test.php renvoie un tableau « nom du test => fonction ».
 * Un test réussit s'il se termine sans exception ; une assertion ratée lance une exception.
 * Code de sortie 1 si au moins un test échoue (utile pour une future CI).
 */

require __DIR__ . '/../autoload.php';
require __DIR__ . '/assert.php';

$passed = 0;
$failed = 0;
$skipped = 0;

foreach (glob(__DIR__ . '/*Test.php') as $file) {
    $tests = require $file;
    echo basename($file) . PHP_EOL;

    foreach ($tests as $name => $test) {
        try {
            $test();
            $passed++;
            echo "  ✓ {$name}" . PHP_EOL;
        } catch (SkipTest $e) {
            $skipped++;
            echo "  - {$name} (ignoré : {$e->getMessage()})" . PHP_EOL;
        } catch (Throwable $e) {
            $failed++;
            echo "  ✗ {$name}" . PHP_EOL . '      ' . $e->getMessage() . PHP_EOL;
        }
    }
}

echo PHP_EOL . "{$passed} réussi(s), {$failed} échoué(s), {$skipped} ignoré(s)" . PHP_EOL;
exit($failed > 0 ? 1 : 0);
