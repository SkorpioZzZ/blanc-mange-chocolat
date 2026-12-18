<?php

declare(strict_types=1);

namespace Framework\Container;

use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * Conteneur d'injection de dépendances (patron « Dependency Injection Container »).
 *
 * Problème résolu : sans conteneur, chaque contrôleur ferait lui-même
 * « new Service(new Repository(new Database(...))) ». Le code serait couplé
 * aux classes concrètes et impossible à tester avec une fausse implémentation.
 *
 * Avec le conteneur, une classe se contente de DEMANDER ce dont elle a besoin
 * dans son constructeur :
 *
 *   final class InscriptionController {
 *       public function __construct(private Authenticator $auth) {}
 *   }
 *
 * et le conteneur construit l'objet tout seul (« autowiring ») en lisant les types
 * des paramètres grâce à l'API Reflection de PHP.
 *
 * Trois façons de déclarer un service :
 *   $c->set(Database::class, fn () => Database::fromEnvironment());   fabrique (valeurs scalaires, config…)
 *   $c->bind(TokenStore::class, DatabaseTokenStore::class);           interface → classe concrète
 *   (rien)                                                            autowiring pur pour une classe concrète
 *
 * Par défaut, chaque service est partagé : get() renvoie toujours la même instance
 * pendant la requête (une seule connexion PDO, par exemple). factory() crée au contraire
 * une nouvelle instance à chaque appel.
 */
final class Container
{
    /** @var array<string, callable(Container): mixed> fabriques des services partagés */
    private array $shared = [];

    /** @var array<string, callable(Container): mixed> fabriques des services non partagés */
    private array $factories = [];

    /** @var array<string, mixed> instances déjà construites (services partagés) */
    private array $instances = [];

    /**
     * Services en cours de construction, pour détecter les cycles
     * (A a besoin de B qui a besoin de A → boucle infinie sans cette garde).
     *
     * @var array<string, true>
     */
    private array $resolving = [];

    public function __construct()
    {
        // Le conteneur sait se fournir lui-même (utile pour le Router par exemple).
        $this->instances[self::class] = $this;
    }

    /**
     * Déclare un service partagé construit par une fabrique.
     *
     * @param callable(Container): mixed $factory
     */
    public function set(string $id, callable $factory): void
    {
        unset($this->instances[$id], $this->factories[$id]);
        $this->shared[$id] = $factory;
    }

    /**
     * Déclare un service NON partagé : une nouvelle instance à chaque get().
     *
     * @param callable(Container): mixed $factory
     */
    public function factory(string $id, callable $factory): void
    {
        unset($this->instances[$id], $this->shared[$id]);
        $this->factories[$id] = $factory;
    }

    /** Enregistre un objet déjà construit. */
    public function instance(string $id, mixed $value): void
    {
        unset($this->shared[$id], $this->factories[$id]);
        $this->instances[$id] = $value;
    }

    /**
     * Associe une interface (ou classe abstraite) à la classe concrète à utiliser.
     * C'est le « D » de SOLID : le code dépend de l'interface, le conteneur choisit l'implémentation.
     */
    public function bind(string $abstract, string $concrete): void
    {
        $this->set($abstract, fn (Container $c) => $c->build($concrete));
    }

    public function has(string $id): bool
    {
        return $this->isDeclared($id) || class_exists($id);
    }

    /** Le service a-t-il été déclaré explicitement (set, factory, instance, bind) ? */
    private function isDeclared(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->shared[$id]) || isset($this->factories[$id]);
    }

    /**
     * Renvoie le service demandé, en le construisant si besoin.
     *
     * @template T of object
     * @param class-string<T>|string $id
     * @return ($id is class-string<T> ? T : mixed)
     */
    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        if (isset($this->resolving[$id])) {
            $chain = implode(' → ', [...array_keys($this->resolving), $id]);
            throw new ContainerException("Dépendance circulaire : {$chain}");
        }

        $this->resolving[$id] = true;
        try {
            if (isset($this->factories[$id])) {
                return ($this->factories[$id])($this);
            }

            $value = isset($this->shared[$id]) ? ($this->shared[$id])($this) : $this->build($id);

            return $this->instances[$id] = $value;
        } finally {
            // finally : la garde est retirée même si la construction échoue.
            unset($this->resolving[$id]);
        }
    }

    /**
     * Construit une classe en résolvant les paramètres de son constructeur (autowiring).
     *
     * Pour chaque paramètre :
     *   - type classe ou interface → $this->get(type) (récursif) ;
     *   - sinon, valeur par défaut si elle existe ;
     *   - sinon, null si le paramètre l'accepte ;
     *   - sinon, erreur : le conteneur ne peut pas deviner une chaîne ou un entier.
     */
    public function build(string $class): object
    {
        if (!class_exists($class)) {
            $kind = interface_exists($class) ? 'Interface sans implémentation déclarée (bind)' : 'Classe introuvable';
            throw new ContainerException("{$kind} : {$class}");
        }

        $reflection = new ReflectionClass($class);
        if (!$reflection->isInstantiable()) {
            throw new ContainerException("Classe non instanciable (abstraite ou constructeur privé) : {$class}");
        }

        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            return new $class();
        }

        $arguments = array_map(
            fn (ReflectionParameter $parameter) => $this->resolveParameter($parameter, $class),
            $constructor->getParameters(),
        );

        return $reflection->newInstanceArgs($arguments);
    }

    private function resolveParameter(ReflectionParameter $parameter, string $class): mixed
    {
        $type = $parameter->getType();

        // ReflectionNamedType = un seul type (pas « A|B »). isBuiltin() = int, string, array…
        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            $name = $type->getName();
            // Paramètre optionnel : on n'utilise le conteneur que si le service a été déclaré
            // explicitement, sinon on garde la valeur par défaut choisie par l'auteur de la classe.
            if (!$parameter->isDefaultValueAvailable() || $this->isDeclared($name)) {
                return $this->get($name);
            }
        }

        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        if ($type !== null && $type->allowsNull()) {
            return null;
        }

        throw new ContainerException(sprintf(
            'Impossible de deviner le paramètre $%s de %s : déclarez une fabrique avec set()',
            $parameter->getName(),
            $class,
        ));
    }
}
