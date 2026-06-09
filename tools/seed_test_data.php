<?php
// seed_test_data.php
require_once dirname(__DIR__) . '/includes/db.php';

// Ensure meme directory exists
if (!is_dir(dirname(__DIR__) . '/meme')) {
    mkdir(dirname(__DIR__) . '/meme', 0777, true);
}

// Create 2 dummy images
$img1 = imagecreatetruecolor(400, 400);
$bg1 = imagecolorallocate($img1, 255, 100, 100); // Red
imagefill($img1, 0, 0, $bg1);
$text_color = imagecolorallocate($img1, 255, 255, 255);
imagestring($img1, 5, 150, 180,  "Meme A", $text_color);
$file1 = 'test_meme_1.png';
imagepng($img1, dirname(__DIR__) . '/meme/' . $file1);
imagedestroy($img1);

$img2 = imagecreatetruecolor(400, 400);
$bg2 = imagecolorallocate($img2, 100, 100, 255); // Blue
imagefill($img2, 0, 0, $bg2);
imagestring($img2, 5, 150, 180,  "Meme B", $text_color);
$file2 = 'test_meme_2.png';
imagepng($img2, dirname(__DIR__) . '/meme/' . $file2);
imagedestroy($img2);

// Add to DB
echo "Adding to DB...\n";
$stmt = $db->prepare("INSERT INTO memes (filename, is_approved) VALUES (:f, 1)");

$stmt->bindValue(':f', $file1, SQLITE3_TEXT);
$stmt->execute();

$stmt->bindValue(':f', $file2, SQLITE3_TEXT);
$stmt->execute();

echo "Done. Added $file1 and $file2 to DB and filesystem.\n";
?>
