<?php
// includes/config.php

// Wczytaj plik .env jeśli istnieje
$envPath = dirname(__DIR__) . '/.env';
if (file_exists($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        // Pomiń komentarze i puste linie
        if (strpos($line, '#') === 0 || empty($line)) {
            continue;
        }

        // Podział na klucz i wartość (pierwszy znak '=')
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $key = trim($parts[0]);
            $value = trim($parts[1]);
            
            // Usuń cudzysłowy/apostrofy jeśli występują
            if (preg_match('/^["\'](.*)["\']$/', $value, $matches)) {
                $value = $matches[1];
            }
            
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}

/**
 * Konfiguracja Cloudflare R2 Object Storage
 */

// Włącz/Wyłącz integrację z R2 (parsowanie jako bool)
$r2Enabled = isset($_ENV['R2_ENABLED']) ? filter_var($_ENV['R2_ENABLED'], FILTER_VALIDATE_BOOLEAN) : true;
define('R2_ENABLED', $r2Enabled);

// Identyfikator konta Cloudflare R2
define('R2_ACCOUNT_ID', $_ENV['R2_ACCOUNT_ID'] ?? 'f64750601b0a657b009230d2bb3444ef');

// R2 API Access Key ID
define('R2_ACCESS_KEY_ID', $_ENV['R2_ACCESS_KEY_ID'] ?? '');

// R2 API Secret Access Key
define('R2_SECRET_ACCESS_KEY', $_ENV['R2_SECRET_ACCESS_KEY'] ?? '');

// Nazwa kubełka R2
define('R2_BUCKET_NAME', $_ENV['R2_BUCKET_NAME'] ?? 'meme-elo');

// Publiczny URL kubełka lub własna domena
define('R2_PUBLIC_URL', $_ENV['R2_PUBLIC_URL'] ?? '');

// Region R2 (domyślnie 'auto')
define('R2_REGION', $_ENV['R2_REGION'] ?? 'auto');
