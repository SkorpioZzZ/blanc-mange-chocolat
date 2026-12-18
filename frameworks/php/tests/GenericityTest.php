<?php

declare(strict_types=1);

/**
 * Test de généricité (règle d'or du CLAUDE.md, section 2) : le framework PHP ne
 * contient aucun terme propre à l'application. Même liste que le test du framework JS
 * (mots entiers, casse ignorée ; « main » et « round » exclus : faux positifs).
 */
const FORBIDDEN_TERMS = [
    'cartes?', 'juges?', 'manches?', 'rooms?', 'joueurs?', 'scores?', 'parties',
    'cards?', 'judges?', 'hands?', 'players?', 'games?',
];

return [
    'aucun terme métier dans frameworks/php' => function () {
        $pattern = '/\b(' . implode('|', FORBIDDEN_TERMS) . ')\b/iu';
        $root = dirname(__DIR__);
        $offenders = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!preg_match('/\.(php|md|json)$/', $file->getFilename()) || $file->getPathname() === __FILE__) {
                continue;
            }
            foreach (file($file->getPathname()) as $number => $line) {
                if (preg_match($pattern, $line, $m) === 1) {
                    $offenders[] = substr($file->getPathname(), strlen($root) + 1) . ':' . ($number + 1) . " « {$m[0]} »";
                }
            }
        }

        assertSame([], $offenders);
    },
];
