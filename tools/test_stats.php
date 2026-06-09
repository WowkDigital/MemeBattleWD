<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Systemu Statystyk</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
            background: #1a1a2e;
            color: #eee;
        }
        h1, h2 { color: #fbbf24; }
        .test-section {
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 8px;
            padding: 20px;
            margin: 20px 0;
        }
        .success { color: #22c55e; }
        .error { color: #ef4444; }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0;
        }
        th, td {
            padding: 10px;
            border: 1px solid rgba(255,255,255,0.1);
            text-align: left;
        }
        th { background: rgba(251,191,36,0.2); }
        .btn {
            display: inline-block;
            padding: 10px 20px;
            background: #fbbf24;
            color: #000;
            text-decoration: none;
            border-radius: 6px;
            margin: 5px;
        }
        .btn:hover { background: #fcd34d; }
    </style>
</head>
<body>
    <h1>🧪 Test Systemu Statystyk - Meme Battle</h1>
    
    <?php
    require_once dirname(__DIR__) . '/includes/db.php';
    require_once dirname(__DIR__) . '/includes/functions.php';
    
    // Test 1: Sprawdź tabele
    echo '<div class="test-section">';
    echo '<h2>Test 1: Struktura Bazy Danych</h2>';
    
    $tables = ['memes', 'battles', 'rating_history'];
    foreach ($tables as $table) {
        $result = $db->query("SELECT COUNT(*) as cnt FROM $table");
        if ($result) {
            $count = $result->fetchArray(SQLITE3_ASSOC)['cnt'];
            echo "<p class='success'>✓ Tabela '$table' istnieje - rekordów: $count</p>";
        } else {
            echo "<p class='error'>✗ Tabela '$table' nie istnieje!</p>";
        }
    }
    echo '</div>';
    
    // Test 2: Kolumna file_hash
    echo '<div class="test-section">';
    echo '<h2>Test 2: Kolumna file_hash</h2>';
    
    $result = $db->query("PRAGMA table_info(memes)");
    $hasFileHash = false;
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        if ($row['name'] === 'file_hash') {
            $hasFileHash = true;
            break;
        }
    }
    
    if ($hasFileHash) {
        echo "<p class='success'>✓ Kolumna 'file_hash' istnieje w tabeli memes</p>";
        
        // Sprawdź ile memów ma hash
        $result = $db->query("SELECT COUNT(*) as total FROM memes");
        $total = $result->fetchArray(SQLITE3_ASSOC)['total'];
        
        $result = $db->query("SELECT COUNT(*) as cnt FROM memes WHERE file_hash IS NOT NULL AND file_hash != ''");
        $withHash = $result->fetchArray(SQLITE3_ASSOC)['cnt'];
        
        echo "<p>Memów z hashem: $withHash / $total</p>";
        
        if ($total > 0 && $withHash < $total) {
            echo "<p class='error'>⚠ Niektóre memy nie mają hashu. Uruchom: <a href='update_existing_db.php' class='btn'>update_existing_db.php</a></p>";
        } elseif ($total > 0) {
            echo "<p class='success'>✓ Wszystkie memy mają hashe</p>";
        }
    } else {
        echo "<p class='error'>✗ Kolumna 'file_hash' nie istnieje! Odśwież stronę aby utworzyć.</p>";
    }
    echo '</div>';
    
    // Test 3: Indeksy
    echo '<div class="test-section">';
    echo '<h2>Test 3: Indeksy</h2>';
    
    $expectedIndexes = [
        'idx_memes_hash',
        'idx_battles_winner',
        'idx_battles_loser',
        'idx_battles_date',
        'idx_rating_history_meme',
        'idx_rating_history_date'
    ];
    
    $result = $db->query("SELECT name FROM sqlite_master WHERE type='index'");
    $indexes = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $indexes[] = $row['name'];
    }
    
    foreach ($expectedIndexes as $idx) {
        if (in_array($idx, $indexes)) {
            echo "<p class='success'>✓ Indeks '$idx' istnieje</p>";
        } else {
            echo "<p class='error'>✗ Indeks '$idx' nie istnieje</p>";
        }
    }
    echo '</div>';
    
    // Test 4: Funkcje
    echo '<div class="test-section">';
    echo '<h2>Test 4: Nowe Funkcje PHP</h2>';
    
    $functions = [
        'calculateFileHash',
        'checkDuplicateByHash',
        'recordBattle',
        'updateRatingHistory',
        'getMemeHistory',
        'getMemeBattles'
    ];
    
    foreach ($functions as $func) {
        if (function_exists($func)) {
            echo "<p class='success'>✓ Funkcja '$func()' istnieje</p>";
        } else {
            echo "<p class='error'>✗ Funkcja '$func()' nie istnieje!</p>";
        }
    }
    echo '</div>';
    
    // Test 5: Statystyki
    echo '<div class="test-section">';
    echo '<h2>Test 5: Statystyki Ogólne</h2>';
    
    // Liczba pojedynków
    $result = $db->query("SELECT COUNT(*) as cnt FROM battles");
    $battlesCount = $result->fetchArray(SQLITE3_ASSOC)['cnt'];
    echo "<p>Zapisanych pojedynków: <strong>$battlesCount</strong></p>";
    
    // Liczba wpisów w rating_history
    $result = $db->query("SELECT COUNT(*) as cnt FROM rating_history");
    $historyCount = $result->fetchArray(SQLITE3_ASSOC)['cnt'];
    echo "<p>Wpisów w rating_history: <strong>$historyCount</strong></p>";
    
    // Top 5 najaktywniejszych memów
    echo "<h3>Top 5 Najaktywniejszych Memów:</h3>";
    $result = $db->query("SELECT id, filename, wins, losses, (wins+losses) as total FROM memes ORDER BY total DESC LIMIT 5");
    echo "<table>";
    echo "<tr><th>ID</th><th>Filename</th><th>Wygrane</th><th>Przegrane</th><th>Łącznie</th></tr>";
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        echo "<tr>";
        echo "<td>{$row['id']}</td>";
        echo "<td>{$row['filename']}</td>";
        echo "<td>{$row['wins']}</td>";
        echo "<td>{$row['losses']}</td>";
        echo "<td><strong>{$row['total']}</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
    echo '</div>';
    
    // Test 6: Ostatnie pojedynki
    if ($battlesCount > 0) {
        echo '<div class="test-section">';
        echo '<h2>Test 6: Ostatnie Pojedynki</h2>';
        
        $result = $db->query("SELECT 
            b.id,
            m1.filename as winner,
            m2.filename as loser,
            b.winner_rating_before,
            b.winner_rating_after,
            b.battle_date
            FROM battles b
            LEFT JOIN memes m1 ON b.winner_id = m1.id
            LEFT JOIN memes m2 ON b.loser_id = m2.id
            ORDER BY b.battle_date DESC
            LIMIT 5");
        
        echo "<table>";
        echo "<tr><th>ID</th><th>Zwycięzca</th><th>Przegrany</th><th>Rating Change</th><th>Data</th></tr>";
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $change = $row['winner_rating_after'] - $row['winner_rating_before'];
            echo "<tr>";
            echo "<td>{$row['id']}</td>";
            echo "<td>{$row['winner']}</td>";
            echo "<td>{$row['loser']}</td>";
            echo "<td class='success'>+{$change}</td>";
            echo "<td>" . date('d.m.Y H:i', strtotime($row['battle_date'])) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
        echo '</div>';
    }
    
    // Test 7: Integracja
    echo '<div class="test-section">';
    echo '<h2>Test 7: Integracja Danych</h2>';
    
    // Sprawdź czy każdy mem ma wpis w rating_history
    $result = $db->query("SELECT COUNT(*) as cnt FROM memes m WHERE NOT EXISTS (SELECT 1 FROM rating_history WHERE meme_id = m.id)");
    $missingHistory = $result->fetchArray(SQLITE3_ASSOC)['cnt'];
    
    if ($missingHistory == 0) {
        echo "<p class='success'>✓ Wszystkie memy mają wpisy w rating_history</p>";
    } else {
        echo "<p class='error'>✗ $missingHistory memów nie ma wpisów w rating_history</p>";
        echo "<p><a href='update_existing_db.php' class='btn'>Uruchom aktualizację</a></p>";
    }
    
    // Sprawdź orphaned battles
    $result = $db->query("SELECT COUNT(*) as cnt FROM battles b WHERE NOT EXISTS (SELECT 1 FROM memes WHERE id = b.winner_id) OR NOT EXISTS (SELECT 1 FROM memes WHERE id = b.loser_id)");
    $orphaned = $result->fetchArray(SQLITE3_ASSOC)['cnt'];
    
    if ($orphaned == 0) {
        echo "<p class='success'>✓ Brak osieroconych pojedynków</p>";
    } else {
        echo "<p class='error'>✗ $orphaned pojedynków odnosi się do nieistniejących memów</p>";
    }
    echo '</div>';
    ?>
    
    <div class="test-section">
        <h2>🔗 Linki Szybkie</h2>
        <a href="../index.php" class="btn">Głosowanie</a>
        <a href="../ranking.php" class="btn">Ranking</a>
        <a href="../upload.php" class="btn">Upload</a>
        <a href="update_existing_db.php" class="btn">Aktualizuj bazę</a>
        <br><br>
        <a href="../docs/STATS_DOCUMENTATION.md" class="btn">Dokumentacja</a>
        <a href="../docs/TESTING_GUIDE.md" class="btn">Przewodnik testowania</a>
        <a href="../docs/CHANGELOG.md" class="btn">Changelog</a>
    </div>
    
    <div style="text-align: center; margin-top: 40px; opacity: 0.6;">
        <p>Meme Battle - System Statystyk v2.0</p>
        <p>© 2026 - Powered by PHP & SQLite</p>
    </div>
</body>
</html>
