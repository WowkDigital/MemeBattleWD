<?php
/**
 * Skrypt migracji bazy danych - dodaje nowe tabele i kolumny dla systemu statystyk
 */

echo "=== Migracja bazy danych Meme Battle ===\n\n";

try {
    // Połączenie z bazą
    $db = new SQLite3(dirname(__DIR__) . '/memes.db');
    $db->enableExceptions(true);
    
    echo "✓ Połączono z bazą danych\n";
    
    // Sprawdź czy kolumna file_hash już istnieje
    $result = $db->query("PRAGMA table_info(memes)");
    $hasFileHash = false;
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        if ($row['name'] === 'file_hash') {
            $hasFileHash = true;
            break;
        }
    }
    
    // 1. Dodaj kolumnę file_hash do tabeli memes (jeśli nie istnieje)
    if (!$hasFileHash) {
        echo "\n[1/6] Dodawanie kolumny file_hash do tabeli memes...\n";
        $db->exec("ALTER TABLE memes ADD COLUMN file_hash TEXT");
        echo "✓ Dodano kolumnę file_hash\n";
        
        // Oblicz hashe dla istniejących plików
        echo "\n[2/6] Obliczanie hashów dla istniejących memów...\n";
        $memes = $db->query("SELECT id, filename FROM memes");
        $updated = 0;
        while ($meme = $memes->fetchArray(SQLITE3_ASSOC)) {
            $filepath = dirname(__DIR__) . '/meme/' . $meme['filename'];
            if (file_exists($filepath)) {
                $hash = hash_file('sha256', $filepath);
                $stmt = $db->prepare("UPDATE memes SET file_hash = :hash WHERE id = :id");
                $stmt->bindValue(':hash', $hash, SQLITE3_TEXT);
                $stmt->bindValue(':id', $meme['id'], SQLITE3_INTEGER);
                $stmt->execute();
                $updated++;
            }
        }
        echo "✓ Zaktualizowano hashe dla $updated memów\n";
        
        // Dodaj indeks na file_hash
        echo "\n[3/6] Dodawanie indeksu dla file_hash...\n";
        $db->exec("CREATE INDEX IF NOT EXISTS idx_memes_hash ON memes(file_hash)");
        echo "✓ Utworzono indeks idx_memes_hash\n";
    } else {
        echo "\n[1-3/6] Kolumna file_hash już istnieje - pomijam\n";
    }
    
    // 2. Utwórz tabelę battles
    echo "\n[4/6] Tworzenie tabeli battles (historia pojedynków)...\n";
    $db->exec("CREATE TABLE IF NOT EXISTS battles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        winner_id INTEGER NOT NULL,
        loser_id INTEGER NOT NULL,
        winner_rating_before INTEGER NOT NULL,
        winner_rating_after INTEGER NOT NULL,
        loser_rating_before INTEGER NOT NULL,
        loser_rating_after INTEGER NOT NULL,
        battle_date DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (winner_id) REFERENCES memes(id) ON DELETE CASCADE,
        FOREIGN KEY (loser_id) REFERENCES memes(id) ON DELETE CASCADE
    )");
    echo "✓ Utworzono tabelę battles\n";
    
    // Indeksy dla battles
    $db->exec("CREATE INDEX IF NOT EXISTS idx_battles_winner ON battles(winner_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_battles_loser ON battles(loser_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_battles_date ON battles(battle_date)");
    echo "✓ Utworzono indeksy dla battles\n";
    
    // 3. Utwórz tabelę rating_history
    echo "\n[5/6] Tworzenie tabeli rating_history (historia rankingu)...\n";
    $db->exec("CREATE TABLE IF NOT EXISTS rating_history (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        meme_id INTEGER NOT NULL,
        rating INTEGER NOT NULL,
        rank_position INTEGER,
        recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (meme_id) REFERENCES memes(id) ON DELETE CASCADE
    )");
    echo "✓ Utworzono tabelę rating_history\n";
    
    // Indeksy dla rating_history
    $db->exec("CREATE INDEX IF NOT EXISTS idx_rating_history_meme ON rating_history(meme_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_rating_history_date ON rating_history(recorded_at)");
    echo "✓ Utworzono indeksy dla rating_history\n";
    
    // 4. Dodaj początkowe wpisy do rating_history dla istniejących memów
    echo "\n[6/6] Inicjalizacja historii ratingu dla istniejących memów...\n";
    $memes = $db->query("SELECT id, rating FROM memes");
    $inserted = 0;
    while ($meme = $memes->fetchArray(SQLITE3_ASSOC)) {
        // Sprawdź czy nie ma już wpisu
        $stmt = $db->prepare("SELECT COUNT(*) as cnt FROM rating_history WHERE meme_id = :id");
        $stmt->bindValue(':id', $meme['id'], SQLITE3_INTEGER);
        $result = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
        
        if ($result['cnt'] == 0) {
            $stmt = $db->prepare("INSERT INTO rating_history (meme_id, rating) VALUES (:id, :rating)");
            $stmt->bindValue(':id', $meme['id'], SQLITE3_INTEGER);
            $stmt->bindValue(':rating', $meme['rating'], SQLITE3_INTEGER);
            $stmt->execute();
            $inserted++;
        }
    }
    echo "✓ Dodano $inserted wpisów do rating_history\n";
    
    echo "\n=== Migracja zakończona pomyślnie! ===\n";
    echo "\nNowe tabele:\n";
    echo "  - battles: przechowuje historię pojedynków\n";
    echo "  - rating_history: przechowuje zmiany ratingu w czasie\n";
    echo "\nNowe kolumny:\n";
    echo "  - memes.file_hash: SHA-256 hash pliku (zapobiega duplikatom)\n";
    
} catch (Exception $e) {
    echo "\n✗ BŁĄD: " . $e->getMessage() . "\n";
    exit(1);
}
?>
