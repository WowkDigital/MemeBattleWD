<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Handle fetching a new pair via AJAX
if (isset($_GET['action']) && $_GET['action'] === 'get_pair') {
    $pair = getRandomPair($db);
    if ($pair) {
        $dataPair = [];
        foreach ($pair as $m) {
            $dataPair[] = [
                'id' => $m['id'],
                'filename' => $m['filename'],
                'image_url' => 'serve_image.php?f=' . rawurlencode($m['filename']),
                'tags' => getMemeTags($db, $m['id'])
            ];
        }
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'pair' => $dataPair]);
        exit;
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'No memes found']);
        exit;
    }
}

// Handle Tag Click
if (isset($_GET['tag_click'])) {
    if (session_status() === PHP_SESSION_NONE) session_start();
    
    $memeId = (int)$_GET['meme_id'];
    $tagName = $_GET['tag_name'];
    $allowedTags = ['XD', 'IT', 'Culture', 'PL'];
    
    if (in_array($tagName, $allowedTags)) {
        if (!isset($_SESSION['voted_tags'])) $_SESSION['voted_tags'] = [];
        if (!isset($_SESSION['voted_tags'][$memeId])) $_SESSION['voted_tags'][$memeId] = [];
        
        $isRemoving = isset($_SESSION['voted_tags'][$memeId][$tagName]);
        $change = $isRemoving ? -1 : 1;
        
        // Ensure record exists
        $db->exec("INSERT OR IGNORE INTO meme_tags (meme_id, tag_name, click_count) VALUES ($memeId, '$tagName', 0)");
        
        // Update DB immediately
        $stmtUpdate = $db->prepare("UPDATE meme_tags SET click_count = MAX(0, click_count + :change) WHERE meme_id = :mid AND tag_name = :tname");
        $stmtUpdate->bindValue(':change', $change, SQLITE3_INTEGER);
        $stmtUpdate->bindValue(':mid', $memeId, SQLITE3_INTEGER);
        $stmtUpdate->bindValue(':tname', $tagName, SQLITE3_TEXT);
        $stmtUpdate->execute();
        
        // Update session state for the current view
        if ($isRemoving) {
            unset($_SESSION['voted_tags'][$memeId][$tagName]);
        } else {
            $_SESSION['voted_tags'][$memeId][$tagName] = true;
        }
        
        $newCount = $db->querySingle("SELECT click_count FROM meme_tags WHERE meme_id = $memeId AND tag_name = '$tagName'");
        
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'new_count' => $newCount, 'active' => !$isRemoving]);
        exit;
    }
}

// Validate input for voting
if (!isset($_GET['winner']) || !isset($_GET['loser'])) {
    header('Location: index.php');
    exit;
}

$winnerId = (int)$_GET['winner'];
$loserId = (int)$_GET['loser'];

if ($winnerId === $loserId) {
    header('Location: index.php');
    exit;
}

// Fetch current data using prepared statements for security
$stmt = $db->prepare('SELECT * FROM memes WHERE id = :id');

$stmt->bindValue(':id', $winnerId, SQLITE3_INTEGER);
$resWinner = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

$stmt->reset(); // Reset statement for reuse
$stmt->bindValue(':id', $loserId, SQLITE3_INTEGER);
$resLoser = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

if ($resWinner && $resLoser) {
    $ratingW = $resWinner['rating'];
    $ratingL = $resLoser['rating'];

    // Calculate new ratings
    $newRatingW = calculateElo($ratingW, $ratingL, 1); // Winner score = 1
    $newRatingL = calculateElo($ratingL, $ratingW, 0); // Loser score = 0

    // Update database
    $updateStmt = $db->prepare('UPDATE memes SET rating = :rating, wins = wins + 1 WHERE id = :id');
    $updateStmt->bindValue(':rating', $newRatingW, SQLITE3_INTEGER);
    $updateStmt->bindValue(':id', $winnerId, SQLITE3_INTEGER);
    $updateStmt->execute();

    $updateStmt->reset(); // Update Loser
    // Note: For loser we only increment losses (not wins) and update rating
    $updateStmt = $db->prepare('UPDATE memes SET rating = :rating, losses = losses + 1 WHERE id = :id');
    $updateStmt->bindValue(':rating', $newRatingL, SQLITE3_INTEGER);
    $updateStmt->bindValue(':id', $loserId, SQLITE3_INTEGER);
    $updateStmt->execute();

    // ===== NOWE: Zapisz pojedynek do tabeli battles =====
    recordBattle($db, $winnerId, $loserId, $ratingW, $newRatingW, $ratingL, $newRatingL);

    // ===== NOWE: Zaktualizuj historię ratingu dla obu memów =====
    updateRatingHistory($db, $winnerId, $newRatingW);
    updateRatingHistory($db, $loserId, $newRatingL);

    // Zapisz w sesji dla "Ostatnie głosowanie"
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['last_vote'] = [
        'winner_id' => $winnerId,
        'loser_id' => $loserId,
        'timestamp' => time()
    ];
    
    // Clear tag session for current pair after voting
    unset($_SESSION['voted_tags']);

    // Check availability of Ajax
    if (isset($_GET['ajax']) && $_GET['ajax'] == 1) {
        $totalGames = ($resWinner['wins'] + 1) + $resWinner['losses'];
        $winRate = round((($resWinner['wins'] + 1) / $totalGames) * 100, 1);
        
        $fetchStmt = $db->prepare('SELECT id, filename, wins, losses, rating FROM memes WHERE id = :id');
        $fetchStmt->bindValue(':id', $winnerId, SQLITE3_INTEGER);
        $winnerRow = $fetchStmt->execute()->fetchArray(SQLITE3_ASSOC);
        
        $fetchStmt->reset();
        $fetchStmt->bindValue(':id', $loserId, SQLITE3_INTEGER);
        $loserRow = $fetchStmt->execute()->fetchArray(SQLITE3_ASSOC);
        
        if ($winnerRow) {
            $winnerRow['image_url'] = 'serve_image.php?f=' . htmlspecialchars($winnerRow['filename']);
        }
        if ($loserRow) {
            $loserRow['image_url'] = 'serve_image.php?f=' . htmlspecialchars($loserRow['filename']);
        }
        
        $headToHead = getHeadToHeadStats($db, $winnerId, $loserId);
        
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'new_rating' => $newRatingW,
            'win_rate' => $winRate,
            'last_vote' => [
                'winner' => $winnerRow,
                'loser' => $loserRow,
                'stats' => $headToHead
            ]
        ]);
        exit;
    }
}

// Return to arena (Fallback)
header('Location: index.php');
exit;
?>
