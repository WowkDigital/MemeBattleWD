<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];
if (!$is_admin) {
    header("Location: admin.php");
    exit;
}

// Generowanie tokenu CSRF
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';

// Handle Add Tag
if (isset($_POST['add_tag'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "Błąd CSRF.";
    } else {
        $tagName = trim($_POST['tag_name']);
        
        // Validation: Alphanumeric only, no special chars, max 20 chars
        if (empty($tagName)) {
            $error = "Nazwa tagu nie może być pusta.";
        } elseif (strlen($tagName) > 20) {
            $error = "Nazwa tagu może mieć maksymalnie 20 znaków.";
        } elseif (!preg_match('/^[a-zA-Z0-9ąćęłńóśźżĄĆĘŁŃÓŚŹŻ _-]+$/u', $tagName)) {
            $error = "Nazwa tagu zawiera niedozwolone znaki.";
        } else {
            // Check duplicate
            $stmt = $db->prepare("SELECT COUNT(*) FROM tags WHERE LOWER(name) = LOWER(:name)");
            $stmt->bindValue(':name', $tagName, SQLITE3_TEXT);
            if ($stmt->execute()->fetchArray()[0] > 0) {
                $error = "Tag o tej nazwie już istnieje.";
            } else {
                // Insert global tag
                $stmt = $db->prepare("INSERT INTO tags (name) VALUES (:name)");
                $stmt->bindValue(':name', $tagName, SQLITE3_TEXT);
                if ($stmt->execute()) {
                    $message = "Tag został dodany.";
                } else {
                    $error = "Nie udało się dodać tagu.";
                }
            }
        }
    }
}

// Handle Delete Tag
if (isset($_POST['delete_tag'])) {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $error = "Błąd CSRF.";
    } else {
        $tagName = $_POST['tag_name'];
        // Deleting from tags table
        $stmt = $db->prepare("DELETE FROM tags WHERE name = :name");
        $stmt->bindValue(':name', $tagName, SQLITE3_TEXT);
        if ($stmt->execute()) {
            // Also cleanup associations in meme_tags
            $stmtDel = $db->prepare("DELETE FROM meme_tags WHERE tag_name = :name");
            $stmtDel->bindValue(':name', $tagName, SQLITE3_TEXT);
            $stmtDel->execute();
            
            $message = "Tag został usunięty.";
        } else {
            $error = "Nie udało się usunąć tagu.";
        }
    }
}

$tags = getAllTags($db);
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zarządzanie Tagami - Meme Battle</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .tag-manager-box {
            background: var(--card-bg);
            border: 1px solid var(--glass-border);
            padding: 2rem;
            border-radius: 20px;
            width: 100%;
            max-width: 600px;
            margin-top: 2rem;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
        }
        .tag-list-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.8rem 1rem;
            border-bottom: 1px solid var(--glass-border);
            transition: background 0.2s;
        }
        .tag-list-item:hover {
            background: rgba(255, 255, 255, 0.02);
        }
        .tag-list-item:last-child {
            border-bottom: none;
        }
        .tag-list-item form button:hover {
            opacity: 0.9;
        }
    </style>
</head>
<body>
    <header>
        <h1>Panel Admina - Tagi</h1>
        <button id="mobile-menu-toggle" aria-label="Menu" style="background: none; border: none; color: white; font-size: 1.5rem; position: absolute; right: 1.5rem; top: 1.5rem; display: none; cursor: pointer;"><i class="fas fa-bars"></i></button>
        <nav id="main-nav">
            <a href="index.php"><i class="fas fa-home"></i> Strona Główna</a>
            <a href="admin.php"><i class="fas fa-lock"></i> Panel Admina</a>
            <a href="admin_tags.php" class="active"><i class="fas fa-tags"></i> Tagi</a>
            <a href="admin.php?logout=1"><i class="fas fa-sign-out-alt"></i> Wyloguj</a>
        </nav>
    </header>

    <main>
        <div class="tag-manager-box">
            <h2>Dodaj Nowy Tag</h2>
            <?php if ($error) echo "<p style='color:var(--danger); margin: 10px 0;'><i class='fas fa-exclamation-circle'></i> $error</p>"; ?>
            <?php if ($message) echo "<p style='color:var(--success); margin: 10px 0;'><i class='fas fa-check-circle'></i> $message</p>"; ?>
            
            <form method="post" style="display: flex; gap: 10px; margin-top: 1rem; margin-bottom: 2rem;">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <input type="text" name="tag_name" placeholder="np. Kreskówka" required maxlength="20" style="flex-grow: 1;">
                <button type="submit" name="add_tag" class="btn"><i class="fas fa-plus"></i> Dodaj</button>
            </form>

            <h2>Lista Tagów</h2>
            <div style="border: 1px solid var(--glass-border); border-radius: 12px; overflow: hidden; margin-top: 1rem; background: rgba(0,0,0,0.15);">
                <?php if (count($tags) === 0): ?>
                    <p style="padding: 1.5rem; text-align: center; opacity: 0.6;">Brak tagów w bazie.</p>
                <?php else: ?>
                    <?php foreach ($tags as $tag): ?>
                        <div class="tag-list-item">
                            <span class="tag-name tag-<?php echo strtolower($tag); ?>" style="font-size: 1rem; font-weight: 600;"><?php echo htmlspecialchars($tag); ?></span>
                            <form method="post" onsubmit="return confirm('Czy na pewno chcesz usunąć ten tag ze wszystkich memów?');" style="margin: 0;">
                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                <input type="hidden" name="tag_name" value="<?php echo htmlspecialchars($tag); ?>">
                                <button type="submit" name="delete_tag" style="background: var(--danger); border: none; color: white; width: 32px; height: 32px; border-radius: 6px; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: opacity 0.2s;">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <?php renderFooter(); ?>

    <script src="assets/js/mobile-menu.js"></script>
</body>
</html>
