<?php
// db.php
require_once __DIR__ . '/config.php';

try {
    // Create (or open) the SQLite database file
    $db = new SQLite3(dirname(__DIR__) . '/memes.db');
    
    // Set error mode to exceptions
    $db->enableExceptions(true);

    // Create memes table if it doesn't exist
    $query = "CREATE TABLE IF NOT EXISTS memes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        filename TEXT NOT NULL,
        file_hash TEXT,
        upload_ip TEXT,
        rating INTEGER DEFAULT 1200,
        wins INTEGER DEFAULT 0,
        losses INTEGER DEFAULT 0,
        is_approved INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )";
    $db->exec($query);

    // Check and limit migration for upload_ip
    $checkCols = $db->query("PRAGMA table_info(memes)");
    $hasIp = false;
    $hasApproved = false;
    while ($col = $checkCols->fetchArray(SQLITE3_ASSOC)) {
        if ($col['name'] === 'upload_ip') $hasIp = true;
        if ($col['name'] === 'is_approved') $hasApproved = true;
    }
    
    if (!$hasIp) {
        $db->exec("ALTER TABLE memes ADD COLUMN upload_ip TEXT");
    }
    
    if (!$hasApproved) {
        $db->exec("ALTER TABLE memes ADD COLUMN is_approved INTEGER DEFAULT 0");
        // Existing memes should be approved
        $db->exec("UPDATE memes SET is_approved = 1");
    }

    // Create battles table (historia pojedynków)
    $query = "CREATE TABLE IF NOT EXISTS battles (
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
    )";
    $db->exec($query);

    // Create rating_history table (historia zmian ratingu)
    $query = "CREATE TABLE IF NOT EXISTS rating_history (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        meme_id INTEGER NOT NULL,
        rating INTEGER NOT NULL,
        rank_position INTEGER,
        recorded_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (meme_id) REFERENCES memes(id) ON DELETE CASCADE
    )";
    $db->exec($query);

    // Create indexes for performance
    $db->exec("CREATE INDEX IF NOT EXISTS idx_memes_hash ON memes(file_hash)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_battles_winner ON battles(winner_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_battles_loser ON battles(loser_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_battles_date ON battles(battle_date)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_rating_history_meme ON rating_history(meme_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_rating_history_date ON rating_history(recorded_at)");

    // Create tags table
    $db->exec("CREATE TABLE IF NOT EXISTS tags (
        name TEXT PRIMARY KEY
    )");

    // Seed default tags if table is empty
    $tagCount = $db->querySingle("SELECT COUNT(*) FROM tags");
    if ($tagCount === 0) {
        $defaultTags = ['XD', 'IT', 'Culture', 'PL'];
        foreach ($defaultTags as $dt) {
            $stmt = $db->prepare("INSERT OR IGNORE INTO tags (name) VALUES (:name)");
            $stmt->bindValue(':name', $dt, SQLITE3_TEXT);
            $stmt->execute();
        }
    }

    // Create meme_tags table
    $db->exec("CREATE TABLE IF NOT EXISTS meme_tags (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        meme_id INTEGER NOT NULL,
        tag_name TEXT NOT NULL,
        click_count INTEGER DEFAULT 0,
        UNIQUE(meme_id, tag_name),
        FOREIGN KEY (meme_id) REFERENCES memes(id) ON DELETE CASCADE
    )");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_meme_tags_meme ON meme_tags(meme_id)");

} catch (Exception $e) {
    die("Błąd połączenia z bazą danych: " . $e->getMessage());
}
?>
