<?php

declare(strict_types=1);

namespace Framework\Middleware;

/**
 * Compteurs de débit stockés dans des petits fichiers JSON.
 *
 * Pourquoi des fichiers ? PHP ne garde rien en mémoire d'une requête à l'autre,
 * et le serveur de développement lance plusieurs processus (PHP_CLI_SERVER_WORKERS).
 * Il faut donc un stockage partagé. Un fichier par clé, protégé par un verrou
 * (flock) pour que deux requêtes simultanées ne perdent pas un incrément.
 */
final class FileRateLimitStore implements RateLimitStore
{
    private readonly string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? sys_get_temp_dir() . '/framework-rate-limit';
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('Impossible de créer le dossier de limitation du débit');
        }
    }

    public function hit(string $key, int $windowSeconds, int $now): array
    {
        // Le nom de fichier est une empreinte : la clé (qui contient une IP) n'apparaît pas
        // en clair sur le disque, et aucun caractère spécial ne peut sortir du dossier.
        $file = $this->directory . '/' . hash('sha256', $key) . '.json';
        $handle = fopen($file, 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Impossible d\'ouvrir le compteur de débit');
        }

        try {
            flock($handle, LOCK_EX); // verrou exclusif : les autres processus attendent ici

            $data = json_decode((string) stream_get_contents($handle), true);
            if (!is_array($data) || ($data['reset_at'] ?? 0) <= $now) {
                $data = ['count' => 0, 'reset_at' => $now + $windowSeconds]; // nouvelle fenêtre
            }
            $data['count']++;

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($data, JSON_THROW_ON_ERROR));

            return ['count' => (int) $data['count'], 'reset_at' => (int) $data['reset_at']];
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
