<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Generowanie tokenu CSRF jeśli nie istnieje
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Admin Delete Handler in Voting View
if (isset($_POST['delete_meme_id']) && isset($_SESSION['is_admin']) && $_SESSION['is_admin']) {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("Błąd: Nieprawidłowy token CSRF.");
    }

    $delId = (int)$_POST['delete_meme_id'];
    
    // Get filename
    $stmt = $db->prepare("SELECT filename FROM memes WHERE id = :id");
    $stmt->bindValue(':id', $delId, SQLITE3_INTEGER);
    $res = $stmt->execute()->fetchArray(SQLITE3_ASSOC);
    
    if ($res) {
        // Delete from DB
        $stmt = $db->prepare("DELETE FROM memes WHERE id = :id");
        $stmt->bindValue(':id', $delId, SQLITE3_INTEGER);
        $stmt->execute();
        
        // Delete file
        $filepath = __DIR__ . '/meme/' . $res['filename'];
        if (file_exists($filepath)) {
            @unlink($filepath);
        }
        if (defined('R2_ENABLED') && R2_ENABLED) {
            r2_delete($res['filename']);
        }
        
        // Redirect to refresh pair
        header("Location: index.php");
        exit;
    }
}

$pair = getRandomPair($db);

// Check for last vote
$lastVoteData = null;
if (isset($_SESSION['last_vote'])) {
    $lv = $_SESSION['last_vote'];
    
    // Fetch details
    $stmt = $db->prepare("SELECT * FROM memes WHERE id IN (:w, :l)");
    $stmt->bindValue(':w', $lv['winner_id'], SQLITE3_INTEGER);
    $stmt->bindValue(':l', $lv['loser_id'], SQLITE3_INTEGER);
    $res = $stmt->execute();
    
    $memesById = [];
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
        $memesById[$row['id']] = $row;
    }
    
    if (isset($memesById[$lv['winner_id']]) && isset($memesById[$lv['loser_id']])) {
        $lastVoteData = [
            'winner' => $memesById[$lv['winner_id']],
            'loser' => $memesById[$lv['loser_id']],
            'stats' => getHeadToHeadStats($db, $lv['winner_id'], $lv['loser_id'])
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meme Battle - Wybierz Lepszego!</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <header>
        <h1>Meme Battle Arena</h1>
        <button id="mobile-menu-toggle" aria-label="Menu" style="background: none; border: none; color: white; font-size: 1.5rem; position: absolute; right: 1.5rem; top: 1.5rem; display: none; cursor: pointer;"><i class="fas fa-bars"></i></button>
        <nav id="main-nav">
            <a href="index.php" class="active"><i class="fas fa-gamepad"></i> Głosowanie</a>
            <a href="ranking.php"><i class="fas fa-trophy"></i> Ranking</a>
            <a href="upload.php"><i class="fas fa-cloud-upload-alt"></i> Dodaj Mema</a>
        </nav>
    </header>

    <main>
        <?php if ($pair): ?>
            <div class="battle-container">
                <!-- Meme A -->
                <div class="meme-card" onclick="handleVote(this, <?php echo $pair[0]['id']; ?>, <?php echo $pair[1]['id']; ?>)">
                    <?php if (isset($_SESSION['is_admin']) && $_SESSION['is_admin']): ?>
                        <form method="post" style="position: absolute; top: 10px; right: 10px; z-index: 100;" onclick="event.stopPropagation();">
                           <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                           <input type="hidden" name="delete_meme_id" value="<?php echo $pair[0]['id']; ?>">
                           <button type="submit" onclick="return confirm('ADMIN: Usunąć trwale ten mem?');" style="background: rgba(239, 68, 68, 0.9); color: white; border: none; width: 36px; height: 36px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; box-shadow: 0 2px 5px rgba(0,0,0,0.3); transition: transform 0.2s;">
                               <i class="fas fa-trash"></i>
                           </button>
                        </form>
                    <?php endif; ?>
                    <img src="serve_image.php?f=<?php echo htmlspecialchars($pair[0]['filename']); ?>" alt="Meme A">
                    
                    <div class="meme-tags" onclick="event.stopPropagation();">
                        <?php 
                        $tagsA = getMemeTags($db, $pair[0]['id']);
                        foreach($tagsA as $tagName => $count): 
                            $isActive = isset($_SESSION['voted_tags'][$pair[0]['id']][$tagName]);
                        ?>
                            <button class="tag-btn tag-<?php echo strtolower($tagName); ?> <?php echo $isActive ? 'active' : ''; ?>" 
                                    onclick="handleTagClick(event, <?php echo $pair[0]['id']; ?>, '<?php echo $tagName; ?>')">
                                <span class="tag-name"><?php echo $tagName; ?></span>
                                <span class="tag-count"><?php echo $count; ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <button class="zoom-btn" title="Powiększ obraz" onclick="event.stopPropagation(); openModal('serve_image.php?f=<?php echo htmlspecialchars($pair[0]['filename']); ?>', <?php echo $pair[0]['id']; ?>)">
                        <i class="fas fa-search-plus"></i>
                    </button>
                </div>

                <div class="vs-badge">VS</div>

                <!-- Meme B -->
                <div class="meme-card" onclick="handleVote(this, <?php echo $pair[1]['id']; ?>, <?php echo $pair[0]['id']; ?>)">
                    <?php if (isset($_SESSION['is_admin']) && $_SESSION['is_admin']): ?>
                        <form method="post" style="position: absolute; top: 10px; right: 10px; z-index: 100;" onclick="event.stopPropagation();">
                           <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                           <input type="hidden" name="delete_meme_id" value="<?php echo $pair[1]['id']; ?>">
                           <button type="submit" onclick="return confirm('ADMIN: Usunąć trwale ten mem?');" style="background: rgba(239, 68, 68, 0.9); color: white; border: none; width: 36px; height: 36px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; box-shadow: 0 2px 5px rgba(0,0,0,0.3); transition: transform 0.2s;">
                               <i class="fas fa-trash"></i>
                           </button>
                        </form>
                    <?php endif; ?>
                    <img src="serve_image.php?f=<?php echo htmlspecialchars($pair[1]['filename']); ?>" alt="Meme B">
                    
                    <div class="meme-tags" onclick="event.stopPropagation();">
                        <?php 
                        $tagsB = getMemeTags($db, $pair[1]['id']);
                        foreach($tagsB as $tagName => $count): 
                            $isActive = isset($_SESSION['voted_tags'][$pair[1]['id']][$tagName]);
                        ?>
                            <button class="tag-btn tag-<?php echo strtolower($tagName); ?> <?php echo $isActive ? 'active' : ''; ?>" 
                                    onclick="handleTagClick(event, <?php echo $pair[1]['id']; ?>, '<?php echo $tagName; ?>')">
                                <span class="tag-name"><?php echo $tagName; ?></span>
                                <span class="tag-count"><?php echo $count; ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <button class="zoom-btn" title="Powiększ obraz" onclick="event.stopPropagation(); openModal('serve_image.php?f=<?php echo htmlspecialchars($pair[1]['filename']); ?>', <?php echo $pair[1]['id']; ?>)">
                        <i class="fas fa-search-plus"></i>
                    </button>
                </div>
            </div>
            
            <div style="text-align: center; margin-top: 1.5rem;">
                <a href="index.php" class="skip-btn" title="Pomiń tę parę i wylosuj nową">
                    <i class="fas fa-forward"></i> Pomiń tę parę
                </a>
            </div>
            
            <p style="margin-top: 1rem; opacity: 0.6; text-align: center;">
                Wybierz mema, który jest śmieszniejszy/lepszy. Twój głos wpływa na ranking globalny!
            </p>

            <div id="last-vote-wrapper">
                <?php if ($lastVoteData): ?>
                <div class="last-vote-container">
                    <h3 class="last-vote-title">
                        <i class="fas fa-history"></i> Ostatnie Głosowanie
                    </h3>
                    
                    <div class="lv-grid">
                        <!-- Zwycięzca -->
                        <div class="lv-card winner">
                            <div class="lv-img-wrapper" onclick="openModal('serve_image.php?f=<?php echo htmlspecialchars($lastVoteData['winner']['filename']); ?>', <?php echo $lastVoteData['winner']['id']; ?>)">
                                <img src="serve_image.php?f=<?php echo htmlspecialchars($lastVoteData['winner']['filename']); ?>" alt="Winner">
                                <div class="lv-img-overlay">
                                    <i class="fas fa-search-plus" style="font-size: 1.5rem; color: white;"></i>
                                </div>
                            </div>
                            <div class="lv-stats">
                                <?php $wTotal = $lastVoteData['winner']['wins'] + $lastVoteData['winner']['losses']; ?>
                                <div style="color: var(--success); font-weight: bold; margin-bottom: 0.2rem;">
                                    <i class="fas fa-trophy"></i> ZWYCIĘZCA
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Meme ID</span>
                                    <span class="lv-value">#<?php echo $lastVoteData['winner']['id']; ?></span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Liczba głosów</span>
                                    <span class="lv-value"><?php echo $wTotal; ?></span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Global Win Rate</span>
                                    <span class="lv-value">
                                        <?php 
                                            echo $wTotal > 0 ? round(($lastVoteData['winner']['wins'] / $wTotal) * 100, 1) . '%' : '0%';
                                        ?>
                                    </span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Vs Przegrany</span>
                                    <span class="lv-value" style="color: var(--success);">
                                        <?php 
                                            $totalVS = $lastVoteData['stats']['total'];
                                            $winRateVS = $totalVS > 0 ? round(($lastVoteData['stats']['wins_a'] / $totalVS) * 100, 1) : 0;
                                            echo $winRateVS . '%';
                                        ?>
                                    </span>
                                </div>
                            </div>
                        </div>
    
                        <!-- Przegrany -->
                        <div class="lv-card loser">
                            <div class="lv-img-wrapper" onclick="openModal('serve_image.php?f=<?php echo htmlspecialchars($lastVoteData['loser']['filename']); ?>', <?php echo $lastVoteData['loser']['id']; ?>)">
                                <img src="serve_image.php?f=<?php echo htmlspecialchars($lastVoteData['loser']['filename']); ?>" alt="Loser">
                                <div class="lv-img-overlay">
                                    <i class="fas fa-search-plus" style="font-size: 1.5rem; color: white;"></i>
                                </div>
                            </div>
                            <div class="lv-stats">
                                <?php $lTotal = $lastVoteData['loser']['wins'] + $lastVoteData['loser']['losses']; ?>
                                <div style="color: var(--danger); font-weight: bold; margin-bottom: 0.2rem;">
                                    <i class="fas fa-times-circle"></i> PRZEGRANY
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Meme ID</span>
                                    <span class="lv-value">#<?php echo $lastVoteData['loser']['id']; ?></span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Liczba głosów</span>
                                    <span class="lv-value"><?php echo $lTotal; ?></span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Global Win Rate</span>
                                    <span class="lv-value">
                                        <?php 
                                            echo $lTotal > 0 ? round(($lastVoteData['loser']['wins'] / $lTotal) * 100, 1) . '%' : '0%';
                                        ?>
                                    </span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Vs Zwycięzca</span>
                                    <span class="lv-value" style="color: var(--danger);">
                                        <?php 
                                            $lossRateVS = $totalVS > 0 ? round(($lastVoteData['stats']['wins_b'] / $totalVS) * 100, 1) : 0;
                                            echo $lossRateVS . '%';
                                        ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
    
                    <div style="width: 100%; text-align: center; margin-top: 1rem; opacity: 0.6; font-size: 0.85rem;">
                        Łącznie pojedynków tej pary: <strong><?php echo $lastVoteData['stats']['total']; ?></strong>
                    </div>
                </div>
                <?php endif; ?>
            </div>

        <?php else: ?>
            <div style="text-align: center; padding: 3rem;">
                <h2>Brak memów w bazie!</h2>
                <p>Dodaj pierwsze obrazki, aby rozpocząć bitwę.</p>
                <a href="upload.php" class="btn" style="display: inline-block; margin-top: 1rem;">Dodaj Memy</a>
            </div>
        <?php endif; ?>
    </main>

    <footer>
        &copy; <?php echo date('Y'); ?> Meme Battle Elo System. Powered by PHP & SQLite.
        <br>
        <a href="admin.php" class="admin-login-link"><i class="fas fa-lock"></i> Panel Admina</a>
    </footer>

    <?php renderMemeModal(); ?>

    <script>
        let pendingTagClicks = 0;
        let nextPair = null;
        let isPreloading = false;
        let preloadPromise = null;

        // Function to preload a new pair of memes
        async function fetchNextPair() {
            if (isPreloading) return preloadPromise;
            isPreloading = true;
            preloadPromise = (async () => {
                try {
                    const response = await fetch('vote.php?action=get_pair');
                    const data = await response.json();
                    if (data.success && data.pair) {
                        nextPair = data.pair;
                        // Preload images to browser cache so they appear instantly
                        const img1 = new Image();
                        img1.src = nextPair[0].image_url;
                        const img2 = new Image();
                        img2.src = nextPair[1].image_url;
                    }
                } catch (e) {
                    console.error('Failed to preload next pair', e);
                } finally {
                    isPreloading = false;
                }
            })();
            return preloadPromise;
        }

        // Start preloading the first background pair immediately after load
        window.addEventListener('DOMContentLoaded', () => {
            fetchNextPair();

            // Set up skip button intercept
            const skipBtn = document.querySelector('.skip-btn');
            if (skipBtn) {
                skipBtn.addEventListener('click', async (e) => {
                    e.preventDefault();
                    
                    const cards = document.querySelectorAll('.meme-card');
                    cards.forEach(card => card.style.pointerEvents = 'none');
                    
                    if (!nextPair) {
                        await fetchNextPair();
                    }
                    
                    if (nextPair) {
                        const currentPair = nextPair;
                        nextPair = null;
                        renderPair(currentPair);
                        fetchNextPair(); // preload next in background
                    } else {
                        window.location.reload();
                    }
                });
            }
        });

        function createTagButton(memeId, tagName, count, isActive) {
            const btn = document.createElement('button');
            btn.className = `tag-btn tag-${tagName.toLowerCase()} ${isActive ? 'active' : ''}`;
            btn.setAttribute('onclick', `handleTagClick(event, ${memeId}, '${tagName}')`);
            
            const nameSpan = document.createElement('span');
            nameSpan.className = 'tag-name';
            nameSpan.textContent = tagName;
            
            const countSpan = document.createElement('span');
            countSpan.className = 'tag-count';
            countSpan.textContent = count;
            
            btn.appendChild(nameSpan);
            btn.appendChild(countSpan);
            return btn;
        }

        function renderPair(pair) {
            if (!pair || pair.length < 2) return;
            
            const cards = document.querySelectorAll('.meme-card');
            if (cards.length < 2) return;
            
            const memeA = pair[0];
            const memeB = pair[1];
            
            // Update Card A
            const cardA = cards[0];
            cardA.setAttribute('onclick', `handleVote(this, ${memeA.id}, ${memeB.id})`);
            cardA.querySelector('img').src = memeA.image_url;
            
            const zoomA = cardA.querySelector('.zoom-btn');
            if (zoomA) {
                zoomA.setAttribute('onclick', `event.stopPropagation(); openModal('${memeA.image_url}', ${memeA.id})`);
            }
            
            const adminFormA = cardA.querySelector('form');
            if (adminFormA) {
                const inputA = adminFormA.querySelector('input[name="delete_meme_id"]');
                if (inputA) inputA.value = memeA.id;
            }
            
            // Rebuild tags for A
            const tagsDivA = cardA.querySelector('.meme-tags');
            if (tagsDivA) {
                tagsDivA.innerHTML = '';
                for (const [tagName, count] of Object.entries(memeA.tags)) {
                    tagsDivA.appendChild(createTagButton(memeA.id, tagName, count, false));
                }
            }
            
            // Update Card B
            const cardB = cards[1];
            cardB.setAttribute('onclick', `handleVote(this, ${memeB.id}, ${memeA.id})`);
            cardB.querySelector('img').src = memeB.image_url;
            
            const zoomB = cardB.querySelector('.zoom-btn');
            if (zoomB) {
                zoomB.setAttribute('onclick', `event.stopPropagation(); openModal('${memeB.image_url}', ${memeB.id})`);
            }
            
            const adminFormB = cardB.querySelector('form');
            if (adminFormB) {
                const inputB = adminFormB.querySelector('input[name="delete_meme_id"]');
                if (inputB) inputB.value = memeB.id;
            }
            
            // Rebuild tags for B
            const tagsDivB = cardB.querySelector('.meme-tags');
            if (tagsDivB) {
                tagsDivB.innerHTML = '';
                for (const [tagName, count] of Object.entries(memeB.tags)) {
                    tagsDivB.appendChild(createTagButton(memeB.id, tagName, count, false));
                }
            }
            
            // Remove overlays
            document.querySelectorAll('.stats-overlay').forEach(el => el.remove());
            
            // Restore scale and border
            cards.forEach(card => {
                card.style.transform = '';
                card.style.borderColor = '';
                card.style.pointerEvents = 'auto';
            });
        }

        function updateLastVoteSection(lastVote) {
            const wrapper = document.getElementById('last-vote-wrapper');
            if (!wrapper || !lastVote) return;
            
            const winner = lastVote.winner;
            const loser = lastVote.loser;
            const stats = lastVote.stats;
            
            const wTotal = winner.wins + winner.losses;
            const wRate = wTotal > 0 ? ((winner.wins / wTotal) * 100).toFixed(1) : '0';
            
            const lTotal = loser.wins + loser.losses;
            const lRate = lTotal > 0 ? ((loser.wins / lTotal) * 100).toFixed(1) : '0';
            
            const totalVS = stats.total;
            const winRateVS = totalVS > 0 ? ((stats.wins_a / totalVS) * 100).toFixed(1) : '0';
            const lossRateVS = totalVS > 0 ? ((stats.wins_b / totalVS) * 100).toFixed(1) : '0';
            
            wrapper.innerHTML = `
                <div class="last-vote-container">
                    <h3 class="last-vote-title">
                        <i class="fas fa-history"></i> Ostatnie Głosowanie
                    </h3>
                    
                    <div class="lv-grid">
                        <!-- Zwycięzca -->
                        <div class="lv-card winner">
                            <div class="lv-img-wrapper" onclick="openModal('${winner.image_url}', ${winner.id})">
                                <img src="${winner.image_url}" alt="Winner">
                                <div class="lv-img-overlay">
                                    <i class="fas fa-search-plus" style="font-size: 1.5rem; color: white;"></i>
                                </div>
                            </div>
                            <div class="lv-stats">
                                <div style="color: var(--success); font-weight: bold; margin-bottom: 0.2rem;">
                                    <i class="fas fa-trophy"></i> ZWYCIĘZCA
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Meme ID</span>
                                    <span class="lv-value">#${winner.id}</span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Liczba głosów</span>
                                    <span class="lv-value">${wTotal}</span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Global Win Rate</span>
                                    <span class="lv-value">${wRate}%</span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Vs Przegrany</span>
                                    <span class="lv-value" style="color: var(--success);">${winRateVS}%</span>
                                </div>
                            </div>
                        </div>

                        <!-- Przegrany -->
                        <div class="lv-card loser">
                            <div class="lv-img-wrapper" onclick="openModal('${loser.image_url}', ${loser.id})">
                                <img src="${loser.image_url}" alt="Loser">
                                <div class="lv-img-overlay">
                                    <i class="fas fa-search-plus" style="font-size: 1.5rem; color: white;"></i>
                                </div>
                            </div>
                            <div class="lv-stats">
                                <div style="color: var(--danger); font-weight: bold; margin-bottom: 0.2rem;">
                                    <i class="fas fa-times-circle"></i> PRZEGRANY
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Meme ID</span>
                                    <span class="lv-value">#${loser.id}</span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Liczba głosów</span>
                                    <span class="lv-value">${lTotal}</span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Global Win Rate</span>
                                    <span class="lv-value">${lRate}%</span>
                                </div>
                                <div class="lv-stat-row">
                                    <span class="lv-label">Vs Zwycięzca</span>
                                    <span class="lv-value" style="color: var(--danger);">${lossRateVS}%</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div style="width: 100%; text-align: center; margin-top: 1rem; opacity: 0.6; font-size: 0.85rem;">
                        Łącznie pojedynków tej pary: <strong>${totalVS}</strong>
                    </div>
                </div>
            `;
        }

        async function handleTagClick(event, memeId, tagName) {
            event.stopPropagation();
            const btn = event.currentTarget;
            const countEl = btn.querySelector('.tag-count');
            const isActive = btn.classList.contains('active');
            
            // Optimistic update
            countEl.textContent = parseInt(countEl.textContent) + (isActive ? -1 : 1);
            btn.classList.toggle('active');
            btn.classList.add('clicked');
            
            pendingTagClicks++;
            try {
                const response = await fetch(`vote.php?tag_click=1&meme_id=${memeId}&tag_name=${encodeURIComponent(tagName)}`);
                const data = await response.json();
                if (data.success) {
                    countEl.textContent = data.new_count;
                    if (data.active) btn.classList.add('active');
                    else btn.classList.remove('active');
                }
            } catch (e) {
                console.error('Tag click failed', e);
            } finally {
                pendingTagClicks--;
            }
            
            setTimeout(() => btn.classList.remove('clicked'), 200);
        }

        async function handleVote(element, winnerId, loserId) {
            // Wait for any pending tag clicks to finish before voting
            if (pendingTagClicks > 0) {
                // Wait briefly if there are active tag clicks to ensure session is saved
                let retries = 0;
                while (pendingTagClicks > 0 && retries < 10) {
                    await new Promise(r => setTimeout(r, 100));
                    retries++;
                }
            }

            const allCards = document.querySelectorAll('.meme-card');
            allCards.forEach(card => card.style.pointerEvents = 'none');
            
            element.style.transform = 'scale(0.98)';
            element.style.borderColor = 'var(--accent-primary)';
            
            try {
                const response = await fetch(`vote.php?winner=${winnerId}&loser=${loserId}&ajax=1`);
                const data = await response.json();
                
                if (data.success) {
                    const overlay = document.createElement('div');
                    overlay.className = 'stats-overlay';
                    overlay.innerHTML = `
                        <div class="stats-content">
                            <i class="fas fa-crown" style="font-size: 3rem; color: #fbbf24; margin-bottom: 10px;"></i>
                            <div style="font-size: 1.5rem; font-weight: bold;">Wygrywa!</div>
                            <div style="font-size: 1.2rem; margin-top: 5px;">Win Rate: ${data.win_rate}%</div>
                            <div style="font-size: 0.9rem; opacity: 0.8;">Elo: ${data.new_rating}</div>
                        </div>
                    `;
                    element.appendChild(overlay);
                    overlay.offsetHeight;
                    overlay.classList.add('show');
                    
                    if (!nextPair) {
                        await fetchNextPair();
                    }
                    
                    setTimeout(() => {
                        if (nextPair) {
                            const currentPair = nextPair;
                            nextPair = null;
                            renderPair(currentPair);
                            if (data.last_vote) {
                                updateLastVoteSection(data.last_vote);
                            }
                            fetchNextPair(); // preload next in background
                        } else {
                            window.location.reload();
                        }
                    }, 800);
                } else {
                    window.location.reload();
                }
            } catch (e) {
                console.error('Vote failed', e);
                window.location.reload();
            }
        }
    </script>
    <script src="assets/js/mobile-menu.js"></script>
</body>
</html>
