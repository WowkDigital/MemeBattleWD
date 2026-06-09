<?php
/**
 * Migration Tool: Move existing local meme files to Cloudflare R2
 */

// Adjust execution settings for potentially long migration
set_time_limit(0);
ini_set('memory_limit', '512M');

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$is_cli = (php_sapi_name() === 'cli');

if (!$is_cli) {
    echo "<pre>";
}

echo "=== MEME TO CLOUDFLARE R2 MIGRATION ===\n\n";

if (!defined('R2_ENABLED') || !R2_ENABLED) {
    echo "ERROR: Cloudflare R2 is not enabled in 'includes/config.php'.\n";
    echo "Please configure R2 settings and set R2_ENABLED to true first.\n";
    exit;
}

if (empty(R2_ACCOUNT_ID) || empty(R2_ACCESS_KEY_ID) || empty(R2_SECRET_ACCESS_KEY) || empty(R2_BUCKET_NAME)) {
    echo "ERROR: Cloudflare R2 credentials are not fully configured in 'includes/config.php'.\n";
    echo "Make sure ACCOUNT_ID, ACCESS_KEY_ID, SECRET_ACCESS_KEY, and BUCKET_NAME are set.\n";
    exit;
}

// Check how many memes exist in the database
$result = $db->query("SELECT id, filename FROM memes");
$memes = [];
while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
    $memes[] = $row;
}

$total = count($memes);
echo "Found {$total} memes in the database.\n";
echo "Starting migration...\n\n";

$success_count = 0;
$failed_count = 0;
$skipped_count = 0;

foreach ($memes as $index => $meme) {
    $num = $index + 1;
    $filename = $meme['filename'];
    $filepath = dirname(__DIR__) . '/meme/' . $filename;
    
    echo "[{$num}/{$total}] Processing: {$filename} ... ";
    
    if (!file_exists($filepath)) {
        // Check if file is already missing locally (maybe already migrated or deleted)
        echo "SKIPPED (Local file not found, might already be on R2)\n";
        $skipped_count++;
        continue;
    }
    
    // Detect mime type
    $mime = 'image/jpeg';
    if (function_exists('mime_content_type')) {
        $detected = mime_content_type($filepath);
        if ($detected) $mime = $detected;
    } else {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mimes = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
            'webp' => 'image/webp'
        ];
        if (isset($mimes[$ext])) {
            $mime = $mimes[$ext];
        }
    }
    
    // Upload to R2
    $uploaded = r2_upload($filename, $filepath, $mime);
    
    if ($uploaded) {
        // Delete local copy
        if (unlink($filepath)) {
            echo "SUCCESS (Uploaded and local file removed)\n";
        } else {
            echo "SUCCESS (Uploaded but failed to delete local file)\n";
        }
        $success_count++;
    } else {
        echo "FAILED (Upload error)\n";
        $failed_count++;
    }
    
    // Flush output buffer to show progress in browser
    if (!$is_cli) {
        ob_flush();
        flush();
    }
}

echo "\n=== Migration Completed ===\n";
echo "Successfully Migrated: {$success_count}\n";
echo "Failed:                {$failed_count}\n";
echo "Skipped (not found):   {$skipped_count}\n";

if (!$is_cli) {
    echo "</pre>";
}
?>
