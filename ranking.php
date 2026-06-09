<?php
require_once 'includes/db.php';
require_once 'includes/functions.php';

$memes = getLeaderboard($db);
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ranking Memów - Top List</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <header>
        <h1>Ranking Globalny</h1>
        <button id="mobile-menu-toggle" aria-label="Menu" style="background: none; border: none; color: white; font-size: 1.5rem; position: absolute; right: 1.5rem; top: 1.5rem; display: none; cursor: pointer;"><i class="fas fa-bars"></i></button>
        <nav id="main-nav">
            <a href="index.php"><i class="fas fa-gamepad"></i> Głosowanie</a>
            <a href="ranking.php" class="active"><i class="fas fa-trophy"></i> Ranking</a>
            <a href="upload.php"><i class="fas fa-cloud-upload-alt"></i> Dodaj Mema</a>
        </nav>
    </header>

    <main>
        <div style="width: 100%; max-width: 800px;">
            <div class="table-wrapper">
                <table class="ranking-table">
                    <!-- ... -->

                <thead>
                    <tr>
                        <th>#</th>
                        <th>Mem</th>
                        <th>Punkty Elo</th>
                        <th>Win Rate</th>
                        <th>Wygrane/Przegrane</th>
                        <th>Statystyki</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($memes) > 0): ?>
                        <?php foreach ($memes as $index => $meme): ?>
                            <?php 
                                $total = $meme['wins'] + $meme['losses'];
                                $winRate = $total > 0 ? round(($meme['wins'] / $total) * 100, 1) : 0;
                            ?>
                            <tr>
                                <td class="rank-numb"><?php echo $index + 1; ?></td>
                                <td>
                                    <div style="cursor: zoom-in;" onclick="openModal('serve_image.php?f=<?php echo htmlspecialchars($meme['filename']); ?>', <?php echo $meme['id']; ?>)">
                                        <img src="serve_image.php?f=<?php echo htmlspecialchars($meme['filename']); ?>" alt="Meme" class="rank-img">
                                    </div>
                                </td>
                                <td class="rating-score"><?php echo $meme['rating']; ?></td>
                                <td><?php echo $winRate; ?>%</td>
                                <td style="opacity: 0.7;"><?php echo $meme['wins']; ?> W / <?php echo $meme['losses']; ?> L</td>
                                <td>
                                    <a href="meme_stats.php?id=<?php echo $meme['id']; ?>" class="btn" style="font-size: 0.85rem; padding: 0.4rem 0.8rem;">
                                        <i class="fas fa-chart-line"></i> Zobacz
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" style="text-align: center;">Brak danych w rankingu.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
                </table>
            </div>
        </div>
    </main>

    <footer>
        &copy; <?php echo date('Y'); ?> Meme Battle Elo System.
        <br>
        <a href="admin.php" class="admin-login-link"><i class="fas fa-lock"></i> Panel Admina</a>
    </footer>
    
    <?php renderMemeModal(); ?>
    <script src="assets/js/mobile-menu.js"></script>
</body>
</html>
