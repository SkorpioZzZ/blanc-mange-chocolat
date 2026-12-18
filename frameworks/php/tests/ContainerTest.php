<?php

declare(strict_types=1);

use Framework\Container\Container;
use Framework\Container\ContainerException;

// Petites classes de test : une chaîne de dépendances Horloge ← Journal ← Service.
interface HorlogeTest
{
    public function maintenant(): int;
}
final class HorlogeFixeTest implements HorlogeTest
{
    public function maintenant(): int
    {
        return 42;
    }
}
final class JournalTest
{
    public function __construct(public readonly HorlogeTest $horloge)
    {
    }
}
final class ServiceTest
{
    public function __construct(public readonly JournalTest $journal, public readonly int $limite = 10)
    {
    }
}
final class AvecScalaireTest
{
    public function __construct(public readonly string $dsn)
    {
    }
}
final class CycleATest
{
    public function __construct(CycleBTest $b)
    {
    }
}
final class CycleBTest
{
    public function __construct(CycleATest $a)
    {
    }
}

return [
    'autowiring : construit toute la chaîne de dépendances' => function () {
        $c = new Container();
        $c->bind(HorlogeTest::class, HorlogeFixeTest::class);

        $service = $c->get(ServiceTest::class);

        assertSame(42, $service->journal->horloge->maintenant());
        assertSame(10, $service->limite, 'la valeur par défaut est conservée');
    },

    'un service est partagé par défaut (même instance)' => function () {
        $c = new Container();
        $c->bind(HorlogeTest::class, HorlogeFixeTest::class);

        assertSame(true, $c->get(JournalTest::class) === $c->get(JournalTest::class));
    },

    'factory() crée une nouvelle instance à chaque appel' => function () {
        $c = new Container();
        $c->factory(HorlogeTest::class, fn () => new HorlogeFixeTest());

        assertSame(false, $c->get(HorlogeTest::class) === $c->get(HorlogeTest::class));
    },

    'une fabrique fournit les valeurs scalaires' => function () {
        $c = new Container();
        $c->set(AvecScalaireTest::class, fn () => new AvecScalaireTest('sqlite::memory:'));

        assertSame('sqlite::memory:', $c->get(AvecScalaireTest::class)->dsn);
    },

    'un paramètre scalaire sans valeur par défaut donne une erreur claire' => function () {
        $e = assertThrows(ContainerException::class, fn () => (new Container())->get(AvecScalaireTest::class));

        assertSame(true, str_contains($e->getMessage(), '$dsn'));
    },

    'une interface sans liaison donne une erreur claire' => function () {
        $e = assertThrows(ContainerException::class, fn () => (new Container())->get(JournalTest::class));

        assertSame(true, str_contains($e->getMessage(), 'bind'));
    },

    'une dépendance circulaire est détectée' => function () {
        $e = assertThrows(ContainerException::class, fn () => (new Container())->get(CycleATest::class));

        assertSame(true, str_contains($e->getMessage(), 'CycleATest → CycleBTest → CycleATest'));
    },

    'le conteneur se fournit lui-même' => function () {
        $c = new Container();

        assertSame(true, $c->get(Container::class) === $c);
    },
];
