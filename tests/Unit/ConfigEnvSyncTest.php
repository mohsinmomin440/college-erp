<?php

declare(strict_types=1);

it('documents every env variable referenced in config files inside .env.example', function (): void {
    $root = dirname(__DIR__, 2);
    $configVars = [];

    foreach (glob($root.'/config/*.php') ?: [] as $file) {
        $src = (string) file_get_contents($file);

        if (preg_match_all('/\benv\(\s*[\'"]([A-Z0-9_]+)[\'"]/', $src, $matches)) {
            foreach ($matches[1] as $var) {
                $configVars[$var][] = basename($file);
            }
        }
    }

    $envLines = file($root.'/.env.example', FILE_IGNORE_NEW_LINES) ?: [];
    $declared = [];

    foreach ($envLines as $line) {
        if (preg_match('/^\s*#?\s*([A-Z][A-Z0-9_]+)\s*=/', $line, $m)) {
            $declared[$m[1]] = true;
        }
    }

    foreach ($configVars as $var => $files) {
        expect(array_key_exists($var, $declared))->toBeTrue(
            "Env variable {$var} (used in ".implode(', ', array_unique($files)).') is missing from .env.example.',
        );
    }

    expect((string) file_get_contents($root.'/.env.example'))->toContain('APP_FAKER_LOCALE=en_IN');
});
