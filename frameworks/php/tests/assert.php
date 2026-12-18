<?php

declare(strict_types=1);

/** Fonctions d'assertion minimales pour run.php. */

final class AssertionFailed extends RuntimeException
{
}

/** Lancée par un test qui ne peut pas s'exécuter ici (ex. pas de base de données). */
final class SkipTest extends RuntimeException
{
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new AssertionFailed(sprintf(
            '%sattendu %s, obtenu %s',
            $message === '' ? '' : $message . ' : ',
            var_export($expected, true),
            var_export($actual, true),
        ));
    }
}

/**
 * Vérifie que $fn lance une exception de la classe $class, et la renvoie
 * pour pouvoir tester son contenu.
 */
function assertThrows(string $class, callable $fn): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $class) {
            return $e;
        }
        throw new AssertionFailed("attendu {$class}, obtenu " . $e::class . ' : ' . $e->getMessage());
    }

    throw new AssertionFailed("attendu {$class}, aucune exception lancée");
}
