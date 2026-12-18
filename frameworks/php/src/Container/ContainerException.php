<?php

declare(strict_types=1);

namespace Framework\Container;

/**
 * Erreur de configuration du conteneur : classe introuvable, paramètre impossible
 * à deviner, dépendance circulaire…
 *
 * C'est une erreur de développeur, pas une erreur du client : le Kernel la
 * transformera en 500 sans en montrer le détail.
 */
final class ContainerException extends \LogicException
{
}
