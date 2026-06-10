<?php
/**
 * Skrypt do bezpiecznego serwowania obrazków z kontrolą cache
 */

// Wyłącz raportowanie błędów, które mogą popsuć binarny strumień obrazka
error_reporting(0);
ini_set('display_errors', 0);

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

$filename = isset($_GET['f']) ? $_GET['f'] : '';

// Podstawowe zabezpieczenie przed Directory Traversal
$filename = basename($filename);

if (defined('R2_ENABLED') && R2_ENABLED) {
    if ($filename) {
        $url = getMemeUrl($filename);
        
        // Keszowanie samego przekierowania 302 w przeglądarce
        if (defined('R2_PUBLIC_URL') && R2_PUBLIC_URL !== '') {
            // Stała domena - keszujemy na rok
            header('Cache-Control: public, max-age=31536000, immutable');
            header('Expires: ' . gmdate('D, d M Y H:i:s \G\M\T', time() + 31536000));
        } else {
            // Pre-signed URL - keszujemy maksymalnie 1 godzinę, aby zapobiec wygaśnięciu podpisu w pamięci podręcznej przeglądarki
            header('Cache-Control: public, max-age=3600');
            header('Expires: ' . gmdate('D, d M Y H:i:s \G\M\T', time() + 3600));
        }
        
        header("Location: " . $url, true, 302);
        exit;
    }
}

$filepath = __DIR__ . '/meme/' . $filename;

if ($filename && file_exists($filepath)) {
    // MIME type detection fallback
    $mime = 'image/jpeg'; // domyślny
    if (function_exists('mime_content_type')) {
        $detected = mime_content_type($filepath);
        if ($detected) $mime = $detected;
    } else {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mimes = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'webp' => 'image/webp'
        ];
        if (isset($mimes[$ext])) {
            $mime = $mimes[$ext];
        }
    }
    
    // Wyczyść bufor wyjściowy, aby uniknąć spacji na początku pliku
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    // Ustawienie nagłówków cache (1 rok)
    header('Cache-Control: public, max-age=31536000, immutable');
    header('Expires: ' . gmdate('D, d M Y H:i:s \G\M\T', time() + 31536000));
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($filepath));
    
    // ETag
    $etag = md5_file($filepath);
    header("ETag: $etag");
    
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
        header("HTTP/1.1 304 Not Modified");
        exit;
    }

    readfile($filepath);
    exit;
} else {
    header("HTTP/1.0 404 Not Found");
    echo "Image not found.";
}
