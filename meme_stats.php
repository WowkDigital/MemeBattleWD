<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

// Pobierz ID mema z URL
$memeId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($memeId <= 0) {
    header('Location: ranking.php');
    exit;
}

// Pobierz dane mema
$stmt = $db->prepare("SELECT * FROM memes WHERE id = :id");
$stmt->bindValue(':id', $memeId, SQLITE3_INTEGER);
$meme = $stmt->execute()->fetchArray(SQLITE3_ASSOC);

if (!$meme) {
    header('Location: ranking.php');
    exit;
}

// Pobierz historię ratingu
$ratingHistory = getMemeHistory($db, $memeId, 100);

// Pobierz historię pojedynków
$battles = getMemeBattles($db, $memeId, 30);

// Oblicz statystyki
$totalGames = $meme['wins'] + $meme['losses'];
$winRate = $totalGames > 0 ? round(($meme['wins'] / $totalGames) * 100, 1) : 0;

// Przygotuj dane do wykresu
$ratingHistory = array_reverse($ratingHistory);
$chartLabels = [];
$chartData = [];
foreach ($ratingHistory as $entry) {
    $chartLabels[] = date('d.m H:i', strtotime($entry['recorded_at']));
    $chartData[] = $entry['rating'];
}

// Pobierz tagi
$memeTags = getMemeTags($db, $memeId);
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statystyki Mema #<?php echo $memeId; ?> - Meme Battle</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin: 2rem 0;
        }
        .stat-card {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            padding: 1.5rem;
            text-align: center;
        }
        .stat-value {
            font-size: 2.5rem;
            font-weight: bold;
            color: var(--accent-primary);
            margin: 0.5rem 0;
        }
        .stat-label {
            opacity: 0.7;
            font-size: 0.9rem;
        }
        .meme-preview {
            max-width: 400px;
            margin: 2rem auto;
            border-radius: 12px;
            overflow: hidden;
            border: 2px solid var(--accent-primary);
        }
        .meme-preview img {
            width: 100%;
            display: block;
        }
        .chart-container {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            padding: 2rem;
            margin: 2rem 0;
        }
        .battle-list {
            margin: 2rem 0;
        }
        .battle-item {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .battle-item.won {
            border-left: 4px solid #22c55e;
        }
        .battle-item.lost {
            border-left: 4px solid #ef4444;
        }
        .battle-opponent {
            width: 60px;
            height: 60px;
            border-radius: 8px;
            object-fit: cover;
        }
        .battle-info {
            flex: 1;
        }
        .battle-result {
            font-weight: bold;
        }
        .battle-result.won {
            color: #22c55e;
        }
        .battle-result.lost {
            color: #ef4444;
        }
    </style>
</head>
<body>
    <header>
        <h1><i class="fas fa-chart-line"></i> Statystyki Mema</h1>
        <button id="mobile-menu-toggle" aria-label="Menu" style="background: none; border: none; color: white; font-size: 1.5rem; position: absolute; right: 1.5rem; top: 1.5rem; display: none; cursor: pointer;"><i class="fas fa-bars"></i></button>
        <nav id="main-nav">
            <a href="index.php"><i class="fas fa-gamepad"></i> Głosowanie</a>
            <a href="ranking.php"><i class="fas fa-trophy"></i> Ranking</a>
            <a href="upload.php"><i class="fas fa-cloud-upload-alt"></i> Dodaj Mema</a>
        </nav>
    </header>

    <main>
        <div style="width: 100%; max-width: 1200px;">
            <div style="text-align: center;">
                <h2>Mem #<?php echo $memeId; ?></h2>
                <div class="meme-preview" style="cursor: zoom-in;" onclick="openModal('serve_image.php?f=<?php echo htmlspecialchars($meme['filename']); ?>', <?php echo $meme['id']; ?>)">
                    <img src="serve_image.php?f=<?php echo htmlspecialchars($meme['filename']); ?>" alt="Meme">
                </div>
            </div>

            <!-- Statystyki podstawowe -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Rating Elo</div>
                    <div class="stat-value"><?php echo $meme['rating']; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Win Rate</div>
                    <div class="stat-value"><?php echo $winRate; ?>%</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Wygrane</div>
                    <div class="stat-value" style="color: #22c55e;"><?php echo $meme['wins']; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Przegrane</div>
                    <div class="stat-value" style="color: #ef4444;"><?php echo $meme['losses']; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Łącznie gier</div>
                    <div class="stat-value"><?php echo $totalGames; ?></div>
                </div>
            </div>

            <!-- Tagi popularity -->
            <div class="chart-container" style="text-align: center;">
                <h3 style="margin-bottom: 1.5rem;"><i class="fas fa-tags"></i> Popularność Tagów</h3>
                <div class="meme-tags" style="justify-content: center; gap: 1.5rem;">
                    <?php foreach ($memeTags as $tagName => $count): ?>
                        <div class="tag-btn tag-<?php echo strtolower($tagName); ?> active" style="cursor: default; padding: 10px 20px; font-size: 1.1rem;">
                            <span class="tag-name"><?php echo $tagName; ?></span>
                            <span class="tag-count" style="font-size: 1rem; padding: 4px 10px;"><?php echo $count; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Wykres zmian ratingu -->
            <?php if (count($ratingHistory) > 1): ?>
            <div class="chart-container">
                <h3 style="margin-bottom: 1rem;"><i class="fas fa-chart-line"></i> Historia Ratingu</h3>
                <canvas id="ratingChart"></canvas>
            </div>
            <?php endif; ?>

            <!-- Historia pojedynków -->
            <?php if (count($battles) > 0): ?>
            <div class="battle-list">
                <h3 style="margin-bottom: 1rem;"><i class="fas fa-history"></i> Historia Pojedynków (ostatnie <?php echo count($battles); ?>)</h3>
                <?php foreach ($battles as $battle): ?>
                    <div class="battle-item <?php echo $battle['result']; ?>">
                        <img src="serve_image.php?f=<?php echo htmlspecialchars($battle['opponent_filename']); ?>" alt="Opponent" class="battle-opponent" style="cursor: zoom-in;" onclick="openModal('serve_image.php?f=<?php echo htmlspecialchars($battle['opponent_filename']); ?>', <?php echo $battle['opponent_id']; ?>)">
                        <div class="battle-info">
                            <div class="battle-result <?php echo $battle['result']; ?>">
                                <?php if ($battle['result'] === 'won'): ?>
                                    <i class="fas fa-trophy"></i> WYGRANA
                                <?php else: ?>
                                    <i class="fas fa-times"></i> PRZEGRANA
                                <?php endif; ?>
                            </div>
                            <div style="opacity: 0.7; font-size: 0.9rem;">
                                <?php echo date('d.m.Y H:i', strtotime($battle['battle_date'])); ?>
                            </div>
                        </div>
                        <div style="text-align: right;">
                            <?php if ($battle['result'] === 'won'): ?>
                                <div style="color: #22c55e;">
                                    <?php echo $battle['winner_rating_before']; ?> → <?php echo $battle['winner_rating_after']; ?>
                                    <span style="font-size: 0.8rem;">(+<?php echo $battle['winner_rating_after'] - $battle['winner_rating_before']; ?>)</span>
                                </div>
                            <?php else: ?>
                                <div style="color: #ef4444;">
                                    <?php echo $battle['loser_rating_before']; ?> → <?php echo $battle['loser_rating_after']; ?>
                                    <span style="font-size: 0.8rem;">(<?php echo $battle['loser_rating_after'] - $battle['loser_rating_before']; ?>)</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div style="text-align: center; padding: 3rem; opacity: 0.6;">
                <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                <p>Ten mem jeszcze nie brał udziału w żadnych pojedynkach.</p>
            </div>
            <?php endif; ?>

            <div style="text-align: center; margin-top: 3rem;">
                <a href="ranking.php" class="btn" style="display: inline-flex;">
                    <i class="fas fa-arrow-left"></i> Powrót do rankingu
                </a>
            </div>
        </div>
    </main>

    <footer>
        &copy; <?php echo date('Y'); ?> Meme Battle Elo System.
        <br>
        <a href="admin.php" class="admin-login-link"><i class="fas fa-lock"></i> Panel Admina</a>
    </footer>

    <?php renderMemeModal(); ?>

    <?php if (count($ratingHistory) > 1): ?>
    <script>
        const ctx = document.getElementById('ratingChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($chartLabels); ?>,
                datasets: [{
                    label: 'Rating Elo',
                    data: <?php echo json_encode($chartData); ?>,
                    borderColor: 'rgb(251, 191, 36)',
                    backgroundColor: 'rgba(251, 191, 36, 0.1)',
                    tension: 0.3,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: false,
                        grid: {
                            color: 'rgba(255, 255, 255, 0.1)'
                        },
                        ticks: {
                            color: 'rgba(255, 255, 255, 0.7)'
                        }
                    },
                    x: {
                        grid: {
                            color: 'rgba(255, 255, 255, 0.1)'
                        },
                        ticks: {
                            color: 'rgba(255, 255, 255, 0.7)',
                            maxRotation: 45
                        }
                    }
                }
            }
        });
    </script>
    <?php endif; ?>
    <script src="assets/js/mobile-menu.js"></script>
</body>
</html>
