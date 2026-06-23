<?php
// functions.php

function calculateElo($ratingA, $ratingB, $scoreA, $k = 32) {
    // ScoreA is 1 if A won, 0 if A lost
    
    // Expected score for A
    $expectedA = 1 / (1 + pow(10, ($ratingB - $ratingA) / 400));
    
    // New rating for A
    $newRatingA = $ratingA + $k * ($scoreA - $expectedA);
    
    return round($newRatingA);
}

/**
 * Oblicza SHA-256 hash pliku
 */
function calculateFileHash($filepath) {
    if (!file_exists($filepath)) {
        return false;
    }
    return hash_file('sha256', $filepath);
}

/**
 * Sprawdza czy mem o danym hashu już istnieje w bazie
 */
function checkDuplicateByHash($db, $hash) {
    $stmt = $db->prepare("SELECT id, filename FROM memes WHERE file_hash = :hash LIMIT 1");
    $stmt->bindValue(':hash', $hash, SQLITE3_TEXT);
    $result = $stmt->execute();
    return $result->fetchArray(SQLITE3_ASSOC);
}

/**
 * Zapisuje pojedynek do tabeli battles
 */
function recordBattle($db, $winnerId, $loserId, $oldRatingW, $newRatingW, $oldRatingL, $newRatingL) {
    $stmt = $db->prepare("INSERT INTO battles 
        (winner_id, loser_id, winner_rating_before, winner_rating_after, loser_rating_before, loser_rating_after) 
        VALUES (:winner_id, :loser_id, :wr_before, :wr_after, :lr_before, :lr_after)");
    
    $stmt->bindValue(':winner_id', $winnerId, SQLITE3_INTEGER);
    $stmt->bindValue(':loser_id', $loserId, SQLITE3_INTEGER);
    $stmt->bindValue(':wr_before', $oldRatingW, SQLITE3_INTEGER);
    $stmt->bindValue(':wr_after', $newRatingW, SQLITE3_INTEGER);
    $stmt->bindValue(':lr_before', $oldRatingL, SQLITE3_INTEGER);
    $stmt->bindValue(':lr_after', $newRatingL, SQLITE3_INTEGER);
    
    return $stmt->execute();
}

/**
 * Aktualizuje historię ratingu dla danego mema
 */
function updateRatingHistory($db, $memeId, $newRating, $rankPosition = null) {
    $stmt = $db->prepare("INSERT INTO rating_history (meme_id, rating, rank_position) 
        VALUES (:meme_id, :rating, :rank_position)");
    
    $stmt->bindValue(':meme_id', $memeId, SQLITE3_INTEGER);
    $stmt->bindValue(':rating', $newRating, SQLITE3_INTEGER);
    $stmt->bindValue(':rank_position', $rankPosition, SQLITE3_INTEGER);
    
    return $stmt->execute();
}

/**
 * Pobiera historię ratingu dla danego mema
 */
function getMemeHistory($db, $memeId, $limit = 50) {
    $stmt = $db->prepare("SELECT rating, rank_position, recorded_at 
        FROM rating_history 
        WHERE meme_id = :meme_id 
        ORDER BY recorded_at DESC 
        LIMIT :limit");
    
    $stmt->bindValue(':meme_id', $memeId, SQLITE3_INTEGER);
    $stmt->bindValue(':limit', $limit, SQLITE3_INTEGER);
    
    $result = $stmt->execute();
    $history = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $history[] = $row;
    }
    return $history;
}

/**
 * Pobiera historię pojedynków dla danego mema
 */
function getMemeBattles($db, $memeId, $limit = 20) {
    $stmt = $db->prepare("SELECT 
        b.*,
        CASE 
            WHEN b.winner_id = :meme_id THEN 'won'
            ELSE 'lost'
        END as result,
        CASE 
            WHEN b.winner_id = :meme_id THEN b.loser_id
            ELSE b.winner_id
        END as opponent_id,
        CASE 
            WHEN b.winner_id = :meme_id THEN m2.filename
            ELSE m1.filename
        END as opponent_filename
        FROM battles b
        LEFT JOIN memes m1 ON b.winner_id = m1.id
        LEFT JOIN memes m2 ON b.loser_id = m2.id
        WHERE b.winner_id = :meme_id OR b.loser_id = :meme_id
        ORDER BY b.battle_date DESC
        LIMIT :limit");
    
    $stmt->bindValue(':meme_id', $memeId, SQLITE3_INTEGER);
    $stmt->bindValue(':limit', $limit, SQLITE3_INTEGER);
    
    $result = $stmt->execute();
    $battles = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $battles[] = $row;
    }
    return $battles;
}

/**
 * Pobiera statystyki bezpośrednich starć między dwoma memami
 */
function getHeadToHeadStats($db, $memeA, $memeB) {
    // Policz ile razy walczyli ze sobą
    $stmt = $db->prepare("SELECT 
            COUNT(*) as total_battles,
            SUM(CASE WHEN winner_id = :memeA THEN 1 ELSE 0 END) as wins_a
        FROM battles 
        WHERE (winner_id = :memeA AND loser_id = :memeB) 
           OR (winner_id = :memeB AND loser_id = :memeA)");
    
    $stmt->bindValue(':memeA', $memeA, SQLITE3_INTEGER);
    $stmt->bindValue(':memeB', $memeB, SQLITE3_INTEGER);
    
    $result = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    
    return [
        'total' => $result['total_battles'],
        'wins_a' => $result['wins_a'],
        'wins_b' => $result['total_battles'] - $result['wins_a']
    ];
}

function getRandomPair($db) {
    // Ensure session is started to access history
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['seen_memes'])) {
        $_SESSION['seen_memes'] = [];
    }

    $excludedIds = $_SESSION['seen_memes'];
    
    // First attempt: Get memes excluding the ones we've already seen
    $query = "SELECT * FROM memes WHERE is_approved = 1";
    if (!empty($excludedIds)) {
        $idList = implode(',', array_map('intval', $excludedIds));
        $query .= " AND id NOT IN ($idList)";
    }
    $query .= " ORDER BY RANDOM() LIMIT 2";
    
    $result = $db->query($query);
    $memes = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $memes[] = $row;
    }
    
    // If we found less than 2 memes, it means we've seen almost everything.
    // Reset the history and try again from the full pool.
    if (count($memes) < 2) {
        $_SESSION['seen_memes'] = []; // Reset history
        // You might want to keep the 1 partial meme found, but it complicates pairing. 
        // Simpler to just fetch a fresh pair from the full deck.
        
        $result = $db->query("SELECT * FROM memes WHERE is_approved = 1 ORDER BY RANDOM() LIMIT 2");
        $memes = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $memes[] = $row;
        }
    }
    
    // Determine the result
    if (count($memes) < 2) {
        return false; // Still not enough memes in the entire DB
    }
    
    // Add the new pair to the history
    foreach ($memes as $meme) {
        if (!in_array($meme['id'], $_SESSION['seen_memes'])) {
            $_SESSION['seen_memes'][] = $meme['id'];
        }
    }
    
    return $memes;
}

function getLeaderboard($db, $limit = 50) {
    $stmt = $db->prepare("SELECT * FROM memes WHERE is_approved = 1 ORDER BY rating DESC LIMIT :limit");
    $stmt->bindValue(':limit', $limit, SQLITE3_INTEGER);
    $result = $stmt->execute();
    
    $memes = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $memes[] = $row;
    }
    return $memes;
}

/**
 * Renderuje HTML dla modala podglądu mema
 */
function renderMemeModal() {
    ?>
    <!-- Image Modal -->
    <div id="memeModal" class="modal">
        <span class="close-modal">&times;</span>
        <img class="modal-content" id="modalImg">
        <div id="modalStatsLink" class="modal-footer-action" style="display: none;">
            <a href="#" id="viewStatsBtn" class="btn" style="padding: 0.6rem 1.5rem; font-size: 0.9rem;">
                <i class="fas fa-chart-bar"></i> Zobacz Statystyki
            </a>
        </div>
    </div>
    <script src="assets/js/modal.js"></script>
    <?php
}

/**
 * Renderuje stopke WowkDigitalFooter
 */
function renderFooter() {
    ?>
    <script src="https://cdn.jsdelivr.net/gh/WowkDigital/WowkDigitalFooter@latest/wowk-digital-footer.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            WowkDigitalFooter.init({
                siteName: 'Meme Battle Arena',
                container: 'body',
                brandName: 'Wowk Digital',
                brandUrl: 'https://github.com/WowkDigital',
                showHubLink: true,
                hubUrl: 'https://wowkdigital.github.io/WD_HUB/'
            });
            
            // Dodaj link do Panelu Admina pod stopką
            const wowkFooter = document.querySelector('.wowk-footer');
            if (wowkFooter) {
                const adminDiv = document.createElement('div');
                adminDiv.style.marginTop = '10px';
                adminDiv.innerHTML = '<a href="admin.php" class="admin-login-link" style="opacity: 0.6; text-decoration: none; font-size: 0.8rem; color: var(--text-muted); display: inline-flex; align-items: center; gap: 5px; transition: opacity 0.2s;"><i class="fas fa-lock"></i> Panel Admina</a>';
                
                const adminLink = adminDiv.querySelector('a');
                adminLink.addEventListener('mouseenter', () => adminLink.style.opacity = '1');
                adminLink.addEventListener('mouseleave', () => adminLink.style.opacity = '0.6');
                
                wowkFooter.appendChild(adminDiv);
            }
        });
    </script>
    <?php
}
/**
 * Pobiera listę wszystkich dostępnych tagów z bazy danych
 */
function getAllTags($db) {
    $tags = [];
    $res = $db->query("SELECT name FROM tags ORDER BY name ASC");
    if ($res) {
        while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
            $tags[] = $row['name'];
        }
    }
    return $tags;
}

/**
 * Pobiera tagi dla danego mema i ich liczniki
 */
function getMemeTags($db, $memeId) {
    $tags = getAllTags($db);
    $stmt = $db->prepare("SELECT tag_name, click_count FROM meme_tags WHERE meme_id = :id");
    $stmt->bindValue(':id', $memeId, SQLITE3_INTEGER);
    $res = $stmt->execute();
    
    $result = [];
    foreach ($tags as $t) {
        $result[$t] = 0;
    }
    
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        if (isset($result[$row['tag_name']])) {
            $result[$row['tag_name']] = $row['click_count'];
        }
    }
    return $result;
}


/**
 * Helper to get the R2Client instance (singleton)
 */
function getR2Client() {
    static $client = null;
    if ($client === null) {
        require_once __DIR__ . '/r2.php';
        $client = new R2Client(R2_ACCOUNT_ID, R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY, R2_BUCKET_NAME, R2_REGION);
    }
    return $client;
}

/**
 * Upload a file to Cloudflare R2 if enabled
 */
function r2_upload($filename, $filepath, $mimeType) {
    if (!defined('R2_ENABLED') || !R2_ENABLED) {
        return false;
    }
    return getR2Client()->uploadFile($filename, $filepath, $mimeType);
}

/**
 * Delete a file from Cloudflare R2 if enabled
 */
function r2_delete($filename) {
    if (!defined('R2_ENABLED') || !R2_ENABLED) {
        return false;
    }
    return getR2Client()->deleteObject($filename);
}

/**
 * Get the URL of a meme, depending on whether R2 is enabled or not
 */
function getMemeUrl($filename) {
    if (defined('R2_ENABLED') && R2_ENABLED) {
        if (defined('R2_PUBLIC_URL') && R2_PUBLIC_URL !== '') {
            return rtrim(R2_PUBLIC_URL, '/') . '/' . rawurlencode($filename);
        }
        // Fallback to generating a 24-hour pre-signed URL
        return getR2Client()->getPresignedUrl($filename, 86400);
    }
    return 'meme/' . $filename;
}

/**
 * Waliduje czy przesłany plik jest bezpiecznym obrazkiem.
 * Zapobiega atakom typu Unrestricted File Upload / Remote Code Execution (RCE).
 */
function validateUploadedImage($fileTmp, $fileName) {
    if (!file_exists($fileTmp)) {
        return ['success' => false, 'error' => 'Plik tymczasowy nie istnieje.'];
    }
    
    // 1. Sprawdzenie rozszerzenia (whitelist)
    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    if (!in_array($ext, $allowedExts)) {
        return ['success' => false, 'error' => 'Niedozwolone rozszerzenie pliku. Dozwolone: ' . implode(', ', $allowedExts)];
    }
    
    // 2. Sprawdzenie typu MIME po stronie serwera
    $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $detectedMime = false;
    if (function_exists('mime_content_type')) {
        $detectedMime = mime_content_type($fileTmp);
    }
    
    if (!$detectedMime) {
        $imgInfo = @getimagesize($fileTmp);
        if ($imgInfo) {
            $detectedMime = $imgInfo['mime'];
        }
    }
    
    if (!$detectedMime || !in_array($detectedMime, $allowedMimes)) {
        return ['success' => false, 'error' => 'Nieprawidłowy lub niebezpieczny typ zawartości pliku (MIME).'];
    }
    
    // 3. Dopasowanie rozszerzenia do typu MIME (zapobiega podszywaniu się pod inne rozszerzenia)
    $mimeToExt = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/gif' => ['gif'],
        'image/webp' => ['webp']
    ];
    
    if (!isset($mimeToExt[$detectedMime]) || !in_array($ext, $mimeToExt[$detectedMime])) {
        // Wymuś bezpieczne rozszerzenie na podstawie faktycznego MIME
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp'
        ];
        $ext = $map[$detectedMime];
    }
    
    return [
        'success' => true,
        'ext' => $ext,
        'mime' => $detectedMime
    ];
}
?>
