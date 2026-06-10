<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

// Generowanie tokenu CSRF jeśli nie istnieje
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Override PHP upload limits (in case php.ini isn't being used)
ini_set('upload_max_filesize', '50M');
ini_set('post_max_size', '60M');
ini_set('memory_limit', '128M');
ini_set('max_execution_time', '300');

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['meme_image'])) {
    if (!$is_admin) {
        $message = '<div style="color: #ef4444; margin-bottom: 1rem;">Błąd: Przesyłanie plików jest dozwolone tylko dla zalogowanych administratorów.</div>';
    } elseif (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = '<div style="color: #ef4444; margin-bottom: 1rem;">Błąd: Nieprawidłowy token CSRF.</div>';
    } else {
        $files = $_FILES['meme_image'];
        $uploadedCount = 0;
        $errors = [];

        // Normalize $_FILES structure for multiple files
        $fileCount = is_array($files['name']) ? count($files['name']) : 1;
        
        for ($i = 0; $i < $fileCount; $i++) {
            $fileName = is_array($files['name']) ? $files['name'][$i] : $files['name'];
            $fileTmp = is_array($files['tmp_name']) ? $files['tmp_name'][$i] : $files['tmp_name'];
            $fileError = is_array($files['error']) ? $files['error'][$i] : $files['error'];

            if ($fileError !== UPLOAD_ERR_OK) {
                $errorMessages = [
                    UPLOAD_ERR_INI_SIZE => 'Plik przekracza limit upload_max_filesize w php.ini',
                    UPLOAD_ERR_FORM_SIZE => 'Plik przekracza limit MAX_FILE_SIZE w formularzu',
                    UPLOAD_ERR_PARTIAL => 'Plik został przesłany tylko częściowo',
                    UPLOAD_ERR_NO_FILE => 'Nie wybrano pliku',
                    UPLOAD_ERR_NO_TMP_DIR => 'Brak folderu tymczasowego na serwerze',
                    UPLOAD_ERR_CANT_WRITE => 'Nie można zapisać pliku na dysku',
                    UPLOAD_ERR_EXTENSION => 'Rozszerzenie PHP zablokowało upload'
                ];
                $errorMsg = isset($errorMessages[$fileError]) ? $errorMessages[$fileError] : 'Nieznany błąd (' . $fileError . ')';
                $errors[] = htmlspecialchars($fileName) . ': ' . $errorMsg;
                continue;
            }

            // ===== BEZPIECZEŃSTWO: Server-side validation =====
            $validation = validateUploadedImage($fileTmp, $fileName);
            if (!$validation['success']) {
                $errors[] = htmlspecialchars($fileName) . ': ' . $validation['error'];
                continue;
            }
            $ext = $validation['ext'];
            $fileType = $validation['mime'];

            // ===== Oblicz hash pliku i sprawdź duplikaty =====
            $fileHash = hash_file('sha256', $fileTmp);
            $duplicate = checkDuplicateByHash($db, $fileHash);
            
            if ($duplicate) {
                $errors[] = "Plik '" . htmlspecialchars($fileName) . "' już istnieje w bazie (duplikat: " . htmlspecialchars($duplicate['filename']) . ")";
                continue;
            }

            // Generate unique name using safe extension from server-side check
            $newFilename = uniqid('meme_') . '.' . $ext;
            $destination = __DIR__ . '/meme/' . $newFilename;

            if (move_uploaded_file($fileTmp, $destination)) {
                $uploadedToStorage = true;
                if (defined('R2_ENABLED') && R2_ENABLED) {
                    $mimeType = $fileType;
                    $uploadedToStorage = r2_upload($newFilename, $destination, $mimeType);
                    if ($uploadedToStorage) {
                        unlink($destination); // Delete local file to save space
                    } else {
                        $errors[] = "Nie udało się przesłać pliku '" . htmlspecialchars($fileName) . "' na Cloudflare R2.";
                        unlink($destination);
                        continue;
                    }
                }

                if ($uploadedToStorage) {
                    // Save to DB with IP (moderowany upload - automatycznie zatwierdzony ponieważ wgrywa zalogowany admin)
                    $stmt = $db->prepare("INSERT INTO memes (filename, file_hash, upload_ip, is_approved) VALUES (:filename, :hash, :ip, 1)");
                    $stmt->bindValue(':filename', $newFilename, SQLITE3_TEXT);
                    $stmt->bindValue(':hash', $fileHash, SQLITE3_TEXT);
                    $stmt->bindValue(':ip', $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', SQLITE3_TEXT);
                    if ($stmt->execute()) {
                        $memeId = $db->lastInsertRowID();

                        // Initialize rating history
                        updateRatingHistory($db, $memeId, 1200); // Początkowy rating = 1200
                        
                        $uploadedCount++;
                    } else {
                        if (defined('R2_ENABLED') && R2_ENABLED) {
                            r2_delete($newFilename);
                        } else {
                            unlink($destination); // Delete if DB failed
                        }
                        $errors[] = "Błąd bazy danych dla pliku: " . htmlspecialchars($fileName);
                    }
                }
            } else {
                $errors[] = "Nie udało się zapisać pliku: " . htmlspecialchars($fileName);
            }
        }

        if ($uploadedCount > 0) {
            $message = '<div style="color: #22c55e; margin-bottom: 1rem;">Pomyślnie dodano ' . $uploadedCount . ' memów! Zostały one automatycznie zatwierdzone.</div>';
        }
        if (!empty($errors)) {
            $message .= '<div style="color: #ef4444; margin-bottom: 1rem;">' . implode('<br>', $errors) . '</div>';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dodaj Mema - Meme Battle</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <header>
        <h1>Dodaj Nowego Mema</h1>
        <button id="mobile-menu-toggle" aria-label="Menu" style="background: none; border: none; color: white; font-size: 1.5rem; position: absolute; right: 1.5rem; top: 1.5rem; display: none; cursor: pointer;"><i class="fas fa-bars"></i></button>
        <nav id="main-nav">
            <a href="index.php"><i class="fas fa-gamepad"></i> Głosowanie</a>
            <a href="ranking.php"><i class="fas fa-trophy"></i> Ranking</a>
            <a href="upload.php" class="active"><i class="fas fa-cloud-upload-alt"></i> Dodaj Mema</a>
        </nav>
    </header>

    <main>
        <?php if (!$is_admin): ?>
            <div class="upload-box" style="text-align: center; padding: 3rem;">
                <i class="fas fa-lock" style="font-size: 4rem; color: var(--danger); margin-bottom: 1.5rem;"></i>
                <h2 style="margin-bottom: 1rem;">Dostęp Zablokowany</h2>
                <p style="opacity: 0.8; margin-bottom: 2rem; line-height: 1.6;">
                    Wysyłanie nowych memów przez gości zostało wyłączone. <br>
                    Tylko zalogowani administratorzy mogą dodawać nowe pliki do systemu.
                </p>
                <a href="admin.php" class="btn" style="display: inline-flex; justify-content: center; align-items: center; gap: 0.5rem; margin: 0 auto; padding: 0.75rem 2rem;">
                    <i class="fas fa-sign-in-alt"></i> Zaloguj się jako Admin
                </a>
            </div>
        <?php else: ?>
            <form class="upload-box" id="upload-form" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <?php echo $message; ?>
                
                <div id="drop-zone">
                    <i class="fas fa-cloud-upload-alt" style="font-size: 4rem; color: var(--accent-secondary); margin-bottom: 1rem; transition: transform 0.3s;"></i>
                    <h3 style="margin-bottom: 0.5rem;">Przeciągnij i upuść</h3>
                    <p style="opacity: 0.6; margin-bottom: 1.5rem;">lub wybierz pliki (JPG, PNG, GIF, WEBP)</p>
                    
                    <label for="meme-upload" class="custom-file-upload">
                        <i class="fas fa-folder-open"></i> Wybierz z dysku
                    </label>
                    <input id="meme-upload" name="meme_image[]" type="file" accept="image/*" multiple required onchange="handleFiles(this.files)">
                </div>

                <div class="progress-container" id="progress-container">
                    <div class="progress-bar" id="progress-bar"></div>
                </div>

                <div id="preview-container" style="display: none;">
                    <p style="margin-top: 1.5rem; text-align: left; opacity: 0.8; font-size: 0.9rem;">Wybrane pliki:</p>
                    <div class="preview-grid" id="previews-grid"></div>
                </div>

                <br>
                <button type="submit" class="btn" id="submit-btn" style="width: 100%; justify-content: center; display: none;">
                    <i class="fas fa-paper-plane"></i> Wyślij Memy
                </button>
            </form>
        <?php endif; ?>
    </main>

    <footer>
        &copy; <?php echo date('Y'); ?> Meme Battle Elo System.
        <br>
        <a href="admin.php" class="admin-login-link"><i class="fas fa-lock"></i> Panel Admina</a>
    </footer>

    <script src="assets/js/mobile-menu.js"></script>
    <script>
        const dropZone = document.getElementById('upload-form');
        const fileInput = document.getElementById('meme-upload');
        const previewGrid = document.getElementById('previews-grid');
        const previewContainer = document.getElementById('preview-container');
        const submitBtn = document.getElementById('submit-btn');
        const uploadIcon = dropZone.querySelector('.fa-cloud-upload-alt');

        // Drag & Drop Events
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, preventDefaults, false);
        });

        function preventDefaults(e) {
            e.preventDefault();
            e.stopPropagation();
        }

        ['dragenter', 'dragover'].forEach(eventName => {
            dropZone.addEventListener(eventName, highlight, false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, unhighlight, false);
        });

        function highlight(e) {
            dropZone.classList.add('dragging');
            uploadIcon.style.transform = 'scale(1.2) translateY(-10px)';
        }

        function unhighlight(e) {
            dropZone.classList.remove('dragging');
            uploadIcon.style.transform = 'scale(1)';
        }

        dropZone.addEventListener('drop', handleDrop, false);

        function handleDrop(e) {
            const dt = e.dataTransfer;
            const files = dt.files;
            fileInput.files = files; // Assign dropped files to input
            handleFiles(files);
        }

        function handleFiles(files) {
            if (files.length > 0) {
                previewContainer.style.display = 'block';
                submitBtn.style.display = 'inline-flex';
                previewGrid.innerHTML = ''; // Clear current previews

                Array.from(files).forEach((file, index) => {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        const div = document.createElement('div');
                        div.className = 'preview-item';
                        div.innerHTML = `
                            <img src="${e.target.result}" alt="Preview">
                            <!-- Removing items from input.files is tricky, so we skip remove btn for now or handle it via DataTransfer reconstruction -->
                        `;
                        previewGrid.appendChild(div);
                    }
                    reader.readAsDataURL(file);
                });
            } else {
                previewContainer.style.display = 'none';
                submitBtn.style.display = 'none';
            }
        }

        // Show progress on submit
        dropZone.addEventListener('submit', function() {
            if (fileInput.files.length > 0) {
                document.getElementById('progress-container').style.display = 'block';
                // Simulate progress since we are doing standard POST
                let width = 0;
                const interval = setInterval(() => {
                    if (width >= 90) clearInterval(interval);
                    width += 5;
                    document.getElementById('progress-bar').style.width = width + '%';
                }, 100);
            }
        });
    </script>
</body>
</html>
