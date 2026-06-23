<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Generowanie tokenu CSRF
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Wczytanie hasła z .env (wspiera getenv i $_ENV)
$admin_password = getenv('ADMIN_PASSWORD') ?: ($_ENV['ADMIN_PASSWORD'] ?? 'admin#');
$error = '';

if (isset($_POST['login'])) {
    if ($_POST['password'] === $admin_password) {
        $_SESSION['is_admin'] = true;
        // Regeneracja ID sesji po zalogowaniu chroni przed Session Fixation
        session_regenerate_id(true);
    } else {
        $error = "Nieprawidłowe hasło!";
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: admin.php");
    exit;
}

// Handle Delete
if (isset($_POST['delete_id']) && isset($_SESSION['is_admin']) && $_SESSION['is_admin']) {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        header('HTTP/1.1 403 Forbidden');
        echo json_encode(['success' => false, 'message' => 'CSRF validation failed']);
        exit;
    }

    $id = (int)$_POST['delete_id'];
    $success = false;
    
    // Get filename to delete file
    $stmt = $db->prepare("SELECT filename FROM memes WHERE id = :id");
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    $result = $stmt->execute();
    $row = $result->fetchArray(SQLITE3_ASSOC);
    
    if ($row) {
        // Delete from DB
        $del = $db->prepare("DELETE FROM memes WHERE id = :id");
        $del->bindValue(':id', $id, SQLITE3_INTEGER);
        if($del->execute()) {
            // Delete file
            $filepath = __DIR__ . '/meme/' . $row['filename'];
            if (file_exists($filepath)) {
                unlink($filepath);
            }
            if (defined('R2_ENABLED') && R2_ENABLED) {
                r2_delete($row['filename']);
            }
            $success = true;
        }
    }

    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => $success]);
        exit;
    }
}

// Handle Approve
if (isset($_POST['approve_id']) && isset($_SESSION['is_admin']) && $_SESSION['is_admin']) {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        header('HTTP/1.1 403 Forbidden');
        echo json_encode(['success' => false, 'message' => 'CSRF validation failed']);
        exit;
    }

    $id = (int)$_POST['approve_id'];
    $stmt = $db->prepare("UPDATE memes SET is_approved = 1 WHERE id = :id");
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
    $success = $stmt->execute();

    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => (bool)$success]);
        exit;
    }
}

// Handle Tag Update
if (isset($_POST['update_tag']) && isset($_SESSION['is_admin']) && $_SESSION['is_admin']) {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        header('HTTP/1.1 403 Forbidden');
        echo json_encode(['success' => false, 'message' => 'CSRF validation failed']);
        exit;
    }

    $memeId = (int)$_POST['meme_id'];
    $tagName = $_POST['tag_name'];
    $clickCount = (int)$_POST['click_count'];
    $allowedTags = getAllTags($db);

    if (in_array($tagName, $allowedTags) && $clickCount >= 0) {
        // Ensure record exists
        $db->exec("INSERT OR IGNORE INTO meme_tags (meme_id, tag_name, click_count) VALUES ($memeId, '$tagName', 0)");
        
        // Update DB
        $stmt = $db->prepare("UPDATE meme_tags SET click_count = :count WHERE meme_id = :mid AND tag_name = :tname");
        $stmt->bindValue(':count', $clickCount, SQLITE3_INTEGER);
        $stmt->bindValue(':mid', $memeId, SQLITE3_INTEGER);
        $stmt->bindValue(':tname', $tagName, SQLITE3_TEXT);
        $success = $stmt->execute();
        
        header('Content-Type: application/json');
        echo json_encode(['success' => (bool)$success]);
        exit;
    } else {
        header('HTTP/1.1 400 Bad Request');
        echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
        exit;
    }
}

// Handle Load More
if (isset($_GET['load_more']) && isset($_SESSION['is_admin']) && $_SESSION['is_admin']) {
    $offset = (int)$_GET['offset'];
    $limit = 50;
    
    $stmt = $db->prepare("SELECT * FROM memes WHERE is_approved = 1 ORDER BY created_at DESC LIMIT :limit OFFSET :offset");
    $stmt->bindValue(':limit', $limit, SQLITE3_INTEGER);
    $stmt->bindValue(':offset', $offset, SQLITE3_INTEGER);
    $result = $stmt->execute();
    
    $memes = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $row['tags'] = getMemeTags($db, $row['id']);
        $memes[] = $row;
    }
    
    header('Content-Type: application/json');
    echo json_encode($memes);
    exit;
}

// Handle Reset App
if (isset($_POST['reset_app']) && isset($_SESSION['is_admin'])) {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die('Błąd: Nieprawidłowy token CSRF.');
    }

    if (defined('R2_ENABLED') && R2_ENABLED) {
        $res = $db->query("SELECT filename FROM memes");
        while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
            r2_delete($row['filename']);
        }
    }
    $db->exec("DELETE FROM rating_history");
    $db->exec("DELETE FROM battles");
    $db->exec("DELETE FROM memes");
    $db->exec("DELETE FROM sqlite_sequence WHERE name IN ('memes', 'battles', 'rating_history')");
    $files = glob(__DIR__ . '/meme/*');
    foreach ($files as $file) {
        if (is_file($file)) unlink($file);
    }
    $upload_message = "Aplikacja została zresetowana.";
}

// Handle Upload ...
$upload_message = '';
if (isset($_POST['upload']) && isset($_SESSION['is_admin'])) {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $upload_message = "Błąd: Nieprawidłowy token CSRF.";
    } elseif (isset($_FILES['meme_image'])) {
        $files = $_FILES['meme_image'];
        $uploadedCount = 0;
        $fileCount = is_array($files['name']) ? count($files['name']) : 1;
        $errors = [];
        
        for ($i = 0; $i < $fileCount; $i++) {
            $fileName = is_array($files['name']) ? $files['name'][$i] : $files['name'];
            $fileTmp = is_array($files['tmp_name']) ? $files['tmp_name'][$i] : $files['tmp_name'];
            $fileError = is_array($files['error']) ? $files['error'][$i] : $files['error'];

            if ($fileError === UPLOAD_ERR_OK) {
                // ===== BEZPIECZEŃSTWO: Server-side validation =====
                $validation = validateUploadedImage($fileTmp, $fileName);
                if (!$validation['success']) {
                    $errors[] = htmlspecialchars($fileName) . ': ' . $validation['error'];
                    continue;
                }
                $ext = $validation['ext'];
                $mimeType = $validation['mime'];

                // Oblicz hash i sprawdź duplikaty
                $fileHash = hash_file('sha256', $fileTmp);
                $duplicate = checkDuplicateByHash($db, $fileHash);
                if ($duplicate) {
                    $errors[] = "Plik '" . htmlspecialchars($fileName) . "' już istnieje w bazie (duplikat: " . htmlspecialchars($duplicate['filename']) . ")";
                    continue;
                }

                $newFilename = uniqid('meme_') . '.' . $ext;
                $destination = __DIR__ . '/meme/' . $newFilename;
                
                if (move_uploaded_file($fileTmp, $destination)) {
                    $uploadedToStorage = true;
                    if (defined('R2_ENABLED') && R2_ENABLED) {
                        $uploadedToStorage = r2_upload($newFilename, $destination, $mimeType);
                        if ($uploadedToStorage) {
                            unlink($destination); // Delete local file to save space
                        }
                    }
                    
                    if ($uploadedToStorage) {
                        $stmt = $db->prepare("INSERT INTO memes (filename, file_hash, is_approved) VALUES (:filename, :hash, 1)");
                        $stmt->bindValue(':filename', $newFilename, SQLITE3_TEXT);
                        $stmt->bindValue(':hash', $fileHash, SQLITE3_TEXT);
                        if ($stmt->execute()) {
                            $memeId = $db->lastInsertRowID();
                            updateRatingHistory($db, $memeId, 1200);
                            $uploadedCount++;
                        } else {
                            if (defined('R2_ENABLED') && R2_ENABLED) {
                                r2_delete($newFilename);
                            } else {
                                unlink($destination);
                            }
                        }
                    }
                }
            }
        }
        $upload_message = "Przesłano $uploadedCount plików.";
        if (!empty($errors)) {
            $upload_message .= " Błędy: " . implode(', ', $errors);
        }
    }
}

$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];
$pending_memes = [];
$approved_memes = [];

if ($is_admin) {
    // 1. Pobierz wszystkie oczekujące (zazwyczaj mało)
    $res = $db->query("SELECT * FROM memes WHERE is_approved = 0 ORDER BY created_at DESC");
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $pending_memes[] = $row;
    }

    // 2. Pobierz ostatnie 50 zatwierdzonych (by nie przeciążać strony)
    $res = $db->query("SELECT * FROM memes WHERE is_approved = 1 ORDER BY created_at DESC LIMIT 50");
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $approved_memes[] = $row;
    }
    
    // Sprawdź całkowitą liczbę zatwierdzonych
    $total_approved = $db->querySingle("SELECT COUNT(*) FROM memes WHERE is_approved = 1");
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Admina - Meme Battle</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .admin-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 1.5rem;
            width: 100%;
            margin-top: 1rem;
            margin-bottom: 3rem;
        }
        .admin-card {
            background: var(--card-bg);
            border: 1px solid var(--glass-border);
            border-radius: 12px;
            overflow: hidden;
            position: relative;
            display: flex;
            flex-direction: column;
            transition: transform 0.2s;
        }
        .admin-card img {
            width: 100%;
            height: 150px;
            object-fit: cover;
            cursor: zoom-in;
        }
        .admin-card .card-content {
            padding: 0.8rem;
            flex-grow: 1;
        }
        .status-badge {
            position: absolute;
            top: 10px;
            left: 10px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 700;
            z-index: 5;
            text-transform: uppercase;
            box-shadow: 0 2px 10px rgba(0,0,0,0.3);
        }
        .status-pending { background: #f59e0b; color: white; }
        .status-approved { background: #22c55e; color: white; }
        
        .admin-actions {
            display: flex;
            flex-direction: column;
            gap: 5px;
            padding: 0 0.8rem 0.8rem;
        }
        .approve-btn, .delete-btn {
            border: none;
            padding: 8px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            transition: opacity 0.2s;
        }
        .approve-btn { background: var(--success); color: white; }
        .delete-btn { background: var(--danger); color: white; margin-top: 0; }
        
        .section-title {
            margin-top: 3rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid var(--glass-border);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .pending-count {
            background: #f59e0b;
            color: white;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 0.8rem;
        }
    </style>
</head>
<body>
    <header>
        <h1>Panel Admina</h1>
        <button id="mobile-menu-toggle" aria-label="Menu" style="background: none; border: none; color: white; font-size: 1.5rem; position: absolute; right: 1.5rem; top: 1.5rem; display: none; cursor: pointer;"><i class="fas fa-bars"></i></button>
        <nav id="main-nav">
            <a href="index.php"><i class="fas fa-home"></i> Strona Główna</a>
            <a href="admin.php" class="active"><i class="fas fa-lock"></i> Panel Admina</a>
            <a href="admin_tags.php"><i class="fas fa-tags"></i> Tagi</a>
            <a href="admin.php?logout=1"><i class="fas fa-sign-out-alt"></i> Wyloguj</a>
        </nav>
    </header>

    <main>
        <?php if (!$is_admin): ?>
            <div class="login-box">
                <h2>Logowanie Admina</h2>
                <?php if ($error) echo "<p style='color:red'>$error</p>"; ?>
                <form method="post">
                    <input type="password" name="password" placeholder="Hasło" style="padding: 10px; border-radius: 5px; border: none; margin: 10px 0; width: 100%;">
                    <button type="submit" name="login" class="btn">Zaloguj</button>
                </form>
            </div>
        <?php else: ?>
            <div style="width: 100%; max-width: 1100px;">
                
                <h2 class="section-title"><i class="fas fa-plus-circle"></i> Dodaj Nowe Memy</h2>
                <?php if ($upload_message) echo "<p style='color:green; margin: 10px 0;'>$upload_message</p>"; ?>
                <form method="post" enctype="multipart/form-data" class="upload-box" style="padding: 1.5rem; max-width: 100%; border-style: solid; border-width: 1px;">
                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                    <input type="file" name="meme_image[]" multiple required accept="image/*">
                    <button type="submit" name="upload" class="btn">Wyślij i Zatwierdź</button>
                </form>

                <?php if (count($pending_memes) > 0): ?>
                <h2 class="section-title">
                    <i class="fas fa-clock"></i> Oczekujące na zatwierdzenie
                    <span class="pending-count"><?php echo count($pending_memes); ?></span>
                </h2>
                <div class="admin-grid" id="pending-grid">
                    <?php foreach ($pending_memes as $meme): ?>
                        <div class="admin-card" id="meme-<?php echo $meme['id']; ?>">
                            <span class="status-badge status-pending">Oczekuje</span>
                            <img src="serve_image.php?f=<?php echo htmlspecialchars($meme['filename']); ?>" alt="Meme" onclick="openModal('serve_image.php?f=<?php echo htmlspecialchars($meme['filename']); ?>', <?php echo $meme['id']; ?>)">
                            <div class="card-content">
                                <p>ID: #<?php echo $meme['id']; ?></p>
                                <div class="tag-editor" style="margin-top: 10px; border-top: 1px solid var(--glass-border); padding-top: 10px;">
                                    <div style="font-size: 0.8rem; font-weight: 600; margin-bottom: 5px; color: var(--text-muted);">
                                        <i class="fas fa-tags"></i> Tagi:
                                    </div>
                                    <div style="display: flex; flex-direction: column; gap: 6px;">
                                        <?php 
                                        $tags = getMemeTags($db, $meme['id']);
                                        foreach ($tags as $tagName => $count): 
                                        ?>
                                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                                                <span class="tag-name tag-<?php echo strtolower($tagName); ?>" style="font-size: 0.8rem;"><?php echo $tagName; ?></span>
                                                <input type="number" min="0" value="<?php echo $count; ?>" 
                                                       style="width: 60px; background: rgba(0,0,0,0.3); border: 1px solid var(--glass-border); color: var(--text-color); border-radius: 4px; padding: 2px 5px; font-size: 0.75rem; text-align: center; transition: border-color 0.2s;" 
                                                       onchange="updateMemeTag(<?php echo $meme['id']; ?>, '<?php echo $tagName; ?>', this)">
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="admin-actions">
                                <button class="approve-btn" onclick="approveMeme(<?php echo $meme['id']; ?>)">
                                    <i class="fas fa-check"></i> Zatwierdź
                                </button>
                                <button class="delete-btn" onclick="deleteMeme(<?php echo $meme['id']; ?>)">
                                    <i class="fas fa-trash"></i> Usuń
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <h2 class="section-title">
                    <i class="fas fa-check-circle"></i> Zatwierdzone Memy 
                    <span style="font-size: 0.8rem; opacity: 0.6; font-weight: 400; margin-left: 10px;">
                        (Pokazano <span id="shown-count"><?php echo count($approved_memes); ?></span> z <span id="total-count"><?php echo $total_approved; ?></span>)
                    </span>
                </h2>
                <div class="admin-grid" id="approved-grid">
                    <?php foreach ($approved_memes as $meme): ?>
                        <div class="admin-card" id="meme-<?php echo $meme['id']; ?>">
                            <span class="status-badge status-approved">ok</span>
                            <img src="serve_image.php?f=<?php echo htmlspecialchars($meme['filename']); ?>" alt="Meme" onclick="openModal('serve_image.php?f=<?php echo htmlspecialchars($meme['filename']); ?>', <?php echo $meme['id']; ?>)">
                            <div class="card-content">
                                <p>ID: #<?php echo $meme['id']; ?></p>
                                <p>Elo: <strong><?php echo $meme['rating']; ?></strong></p>
                                <div class="tag-editor" style="margin-top: 10px; border-top: 1px solid var(--glass-border); padding-top: 10px;">
                                    <div style="font-size: 0.8rem; font-weight: 600; margin-bottom: 5px; color: var(--text-muted);">
                                        <i class="fas fa-tags"></i> Tagi:
                                    </div>
                                    <div style="display: flex; flex-direction: column; gap: 6px;">
                                        <?php 
                                        $tags = getMemeTags($db, $meme['id']);
                                        foreach ($tags as $tagName => $count): 
                                        ?>
                                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                                                <span class="tag-name tag-<?php echo strtolower($tagName); ?>" style="font-size: 0.8rem;"><?php echo $tagName; ?></span>
                                                <input type="number" min="0" value="<?php echo $count; ?>" 
                                                       style="width: 60px; background: rgba(0,0,0,0.3); border: 1px solid var(--glass-border); color: var(--text-color); border-radius: 4px; padding: 2px 5px; font-size: 0.75rem; text-align: center; transition: border-color 0.2s;" 
                                                       onchange="updateMemeTag(<?php echo $meme['id']; ?>, '<?php echo $tagName; ?>', this)">
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="admin-actions">
                                <button class="delete-btn" onclick="deleteMeme(<?php echo $meme['id']; ?>)">
                                    <i class="fas fa-trash"></i> Usuń
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div id="load-more-container" style="text-align: center; margin-bottom: 3rem; <?php echo $total_approved <= 50 ? 'display: none;' : ''; ?>">
                    <button id="load-more-btn" class="btn" onclick="loadMore()" style="background: var(--primary); padding: 12px 30px; font-size: 1rem;">
                        <i class="fas fa-sync"></i> Załaduj więcej (50)
                    </button>
                    <p id="no-more-msg" style="display: none; opacity: 0.6;">To już wszystkie memy.</p>
                </div>

                <div style="margin-top: 5rem; padding: 2rem; border: 1px solid var(--danger); border-radius: 12px; background: rgba(239, 68, 68, 0.05); text-align: center;">
                    <h3 style="color: var(--danger);"><i class="fas fa-radiation"></i> Strefa Krytyczna</h3>
                    <p style="margin: 1rem 0; opacity: 0.8;">Wyczyść całą bazę i pliki.</p>
                    <form method="post" onsubmit="return confirm('TEJ OPERACJI NIE MOŻNA COFNĄĆ! Kontynuować?');">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <button type="submit" name="reset_app" class="btn" style="background: var(--danger);">Resetuj Wszystko</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <?php if ($is_admin) renderMemeModal(); ?>

    <script>
        async function approveMeme(id) {
            const formData = new FormData();
            formData.append('approve_id', id);
            formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
            
            try {
                const response = await fetch('admin.php?ajax=1', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                
                if (data.success) {
                    const card = document.getElementById(`meme-${id}`);
                    card.style.opacity = '0';
                    setTimeout(() => {
                        // Move to approved grid instead of just removing
                        const badge = card.querySelector('.status-badge');
                        badge.className = 'status-badge status-approved';
                        badge.textContent = 'ok';
                        
                        const actionBox = card.querySelector('.admin-actions');
                        const approveBtn = actionBox.querySelector('.approve-btn');
                        if (approveBtn) approveBtn.remove();
                        
                        document.getElementById('approved-grid').prepend(card);
                        card.style.opacity = '1';
                        
                        // Update counters
                        const shownEl = document.getElementById('shown-count');
                        const totalEl = document.getElementById('total-count');
                        if (shownEl) shownEl.textContent = parseInt(shownEl.textContent) + 1;
                        if (totalEl) totalEl.textContent = parseInt(totalEl.textContent) + 1;

                        // Update counter if exists
                        const counter = document.querySelector('.pending-count');
                        if (counter) {
                            let count = parseInt(counter.textContent) - 1;
                            counter.textContent = count;
                            if (count <= 0) counter.closest('.section-title').remove();
                        }
                    }, 300);
                }
            } catch (e) { console.error(e); }
        }

        async function deleteMeme(id) {
            if (!confirm('Czy na pewno usunąć ten mem?')) return;
            
            const formData = new FormData();
            formData.append('delete_id', id);
            formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
            
            try {
                const response = await fetch('admin.php?ajax=1', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                
                if (data.success) {
                    const card = document.getElementById(`meme-${id}`);
                    card.style.transform = 'scale(0.8)';
                    card.style.opacity = '0';
                    setTimeout(() => {
                        card.remove();
                        // Update counter if in pending
                        if (card.closest('#pending-grid')) {
                            const counter = document.querySelector('.pending-count');
                            if (counter) {
                                let count = parseInt(counter.textContent) - 1;
                                counter.textContent = count;
                                if (count <= 0) counter.closest('.section-title').remove();
                            }
                        } else {
                            // Update approved count
                            const shownEl = document.getElementById('shown-count');
                            const totalEl = document.getElementById('total-count');
                            if (shownEl) shownEl.textContent = parseInt(shownEl.textContent) - 1;
                            if (totalEl) totalEl.textContent = parseInt(totalEl.textContent) - 1;
                        }
                    }, 300);
                }
            } catch (e) { console.error(e); }
        }

        async function updateMemeTag(memeId, tagName, inputElement) {
            const originalValue = inputElement.defaultValue;
            const newValue = parseInt(inputElement.value);
            
            if (isNaN(newValue) || newValue < 0) {
                alert('Liczba kliknięć musi być liczbą większą lub równą 0.');
                inputElement.value = originalValue;
                return;
            }
            
            // Visual indicator that it is saving
            inputElement.style.borderColor = 'var(--accent-primary)';
            
            const formData = new FormData();
            formData.append('update_tag', '1');
            formData.append('meme_id', memeId);
            formData.append('tag_name', tagName);
            formData.append('click_count', newValue);
            formData.append('csrf_token', '<?php echo $_SESSION['csrf_token']; ?>');
            
            try {
                const response = await fetch('admin.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                
                if (data.success) {
                    inputElement.defaultValue = newValue;
                    inputElement.style.borderColor = 'var(--success)';
                    setTimeout(() => {
                        inputElement.style.borderColor = 'var(--glass-border)';
                    }, 1000);
                } else {
                    alert('Błąd podczas zapisywania tagu: ' + (data.message || 'Nieznany błąd'));
                    inputElement.value = originalValue;
                    inputElement.style.borderColor = 'var(--danger)';
                    setTimeout(() => {
                        inputElement.style.borderColor = 'var(--glass-border)';
                    }, 1000);
                }
            } catch (e) {
                console.error(e);
                alert('Błąd połączenia.');
                inputElement.value = originalValue;
                inputElement.style.borderColor = 'var(--danger)';
                setTimeout(() => {
                    inputElement.style.borderColor = 'var(--glass-border)';
                }, 1000);
            }
        }

        let currentOffset = 50;
        const limit = 50;
        let isLoading = false;

        async function loadMore() {
            if (isLoading) return;
            
            const btn = document.getElementById('load-more-btn');
            const originalContent = btn.innerHTML;
            
            isLoading = true;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Ładowanie...';
            
            try {
                const response = await fetch(`admin.php?load_more=1&offset=${currentOffset}`);
                const memes = await response.json();
                
                if (memes.length > 0) {
                    const grid = document.getElementById('approved-grid');
                    memes.forEach(meme => {
                        const card = document.createElement('div');
                        card.className = 'admin-card';
                        card.id = `meme-${meme.id}`;
                        
                        let tagsHtml = '';
                        if (meme.tags) {
                            for (const [tagName, count] of Object.entries(meme.tags)) {
                                tagsHtml += `
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                                        <span class="tag-name tag-${tagName.toLowerCase()}" style="font-size: 0.8rem;">${tagName}</span>
                                        <input type="number" min="0" value="${count}" 
                                               style="width: 60px; background: rgba(0,0,0,0.3); border: 1px solid var(--glass-border); color: var(--text-color); border-radius: 4px; padding: 2px 5px; font-size: 0.75rem; text-align: center; transition: border-color 0.2s;" 
                                               onchange="updateMemeTag(${meme.id}, '${tagName}', this)">
                                    </div>
                                `;
                            }
                        }
                        
                        card.innerHTML = `
                            <span class="status-badge status-approved">ok</span>
                            <img src="serve_image.php?f=${encodeURIComponent(meme.filename)}" alt="Meme" onclick="openModal('serve_image.php?f=${encodeURIComponent(meme.filename)}', ${meme.id})">
                            <div class="card-content">
                                <p>ID: #${meme.id}</p>
                                <p>Elo: <strong>${meme.rating}</strong></p>
                                <div class="tag-editor" style="margin-top: 10px; border-top: 1px solid var(--glass-border); padding-top: 10px;">
                                    <div style="font-size: 0.8rem; font-weight: 600; margin-bottom: 5px; color: var(--text-muted);">
                                        <i class="fas fa-tags"></i> Tagi:
                                    </div>
                                    <div style="display: flex; flex-direction: column; gap: 6px;">
                                        ${tagsHtml}
                                    </div>
                                </div>
                            </div>
                            <div class="admin-actions">
                                <button class="delete-btn" onclick="deleteMeme(${meme.id})">
                                    <i class="fas fa-trash"></i> Usuń
                                </button>
                            </div>
                        `;
                        grid.appendChild(card);
                    });
                    
                    currentOffset += memes.length;
                    document.getElementById('shown-count').textContent = document.querySelectorAll('#approved-grid .admin-card').length;
                    
                    if (memes.length < limit) {
                        btn.style.display = 'none';
                        document.getElementById('no-more-msg').style.display = 'block';
                    }
                } else {
                    btn.style.display = 'none';
                    document.getElementById('no-more-msg').style.display = 'block';
                }
            } catch (e) {
                console.error(e);
                alert('Wystąpił błąd podczas ładowania memów.');
            } finally {
                isLoading = false;
                btn.disabled = false;
                btn.innerHTML = originalContent;
            }
        }
    </script>
    <script src="assets/js/mobile-menu.js"></script>
</body>
</html>
