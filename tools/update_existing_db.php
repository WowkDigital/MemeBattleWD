<?php
/**
 * Skrypt do aktualizacji istniejącej bazy danych:
 * - Dodaje hashe do już istniejących memów
 * - Dodaje wpisy do rating_history dla memów które ich nie mają
 */

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';

echo "=== Aktualizacja bazy danych ===\n\n";

// 1. Aktualizuj hashe dla memów które ich nie mają
echo "[1/2] Aktualizacja hashów dla istniejących memów...\n";
$result = $db->query("SELECT id, filename FROM memes WHERE file_hash IS NULL OR file_hash = ''");
$updated = 0;
$errors = 0;

while ($meme = $result->fetchArray(SQLITE3_ASSOC)) {
    $filepath = dirname(__DIR__) . '/meme/' . $meme['filename'];
    if (file_exists($filepath)) {
        $hash = hash_file('sha256', $filepath);
        $stmt = $db->prepare("UPDATE memes SET file_hash = :hash WHERE id = :id");
        $stmt->bindValue(':hash', $hash, SQLITE3_TEXT);
        $stmt->bindValue(':id', $meme['id'], SQLITE3_INTEGER);
        $stmt->execute();
        $updated++;
        echo "  ✓ Zaktualizowano hash dla mema #{$meme['id']}\n";
    } else {
        echo "  ✗ Plik nie istnieje: {$meme['filename']}\n";
        $errors++;
    }
}

echo "Zaktualizowano: $updated memów\n";
if ($errors > 0) {
    echo "Błędy: $errors plików\n";
}

// 2. Dodaj wpisy do rating_history dla memów które ich nie mają
echo "\n[2/2] Inicjalizacja rating_history dla memów...\n";
$result = $db->query("SELECT id, rating FROM memes");
$inserted = 0;

while ($meme = $result->fetchArray(SQLITE3_ASSOC)) {
    // Sprawdź czy jest już wpis w rating_history
    $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM rating_history WHERE meme_id = :id");
    $stmt->bindValue(':id', $meme['id'], SQLITE3_INTEGER);
    $count = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    
    if ($count['cnt'] == 0) {
        updateRatingHistory($db, $meme['id'], $meme['rating']);
        $inserted++;
        echo "  ✓ Dodano wpis do rating_history dla mema #{$meme['id']}\n";
    }
}

echo "Dodano: $inserted wpisów do rating_history\n";

echo "\n=== Aktualizacja zakończona ===\n";
echo "\nStatystyki:\n";
echo "  - Hashów zaktualizowanych: $updated\n";
echo "  - Wpisów rating_history dodanych: $inserted\n";
?>
