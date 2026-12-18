<?php

declare(strict_types=1);

namespace Framework\Auth;

/**
 * Lancée par un UserStore quand l'identifiant existe déjà (violation de la
 * contrainte UNIQUE). L'Authenticator la transforme en 409.
 */
final class IdentifierTakenException extends \RuntimeException
{
}
