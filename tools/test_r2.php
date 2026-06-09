<?php
/**
 * Diagnostic Tool: Verify Cloudflare R2 connection and credentials
 */

require_once dirname(__DIR__) . '/includes/db.php';
require_once dirname(__DIR__) . '/includes/functions.php';

$is_cli = (php_sapi_name() === 'cli');

if (!$is_cli) {
    echo "<pre>";
}

echo "=== CLOUDFLARE R2 DIAGNOSTIC TOOL ===\n\n";

if (!defined('R2_ENABLED') || !R2_ENABLED) {
    echo "ERROR: Cloudflare R2 is disabled. Set R2_ENABLED to true in 'includes/config.php' to run diagnostics.\n";
    exit;
}

echo "Configured Settings:\n";
echo "  - Account ID:   " . (empty(R2_ACCOUNT_ID) ? "[EMPTY]" : substr(R2_ACCOUNT_ID, 0, 5) . "..." . substr(R2_ACCOUNT_ID, -5)) . "\n";
echo "  - Access Key:   " . (empty(R2_ACCESS_KEY_ID) ? "[EMPTY]" : substr(R2_ACCESS_KEY_ID, 0, 5) . "...") . "\n";
echo "  - Secret Key:   " . (empty(R2_SECRET_ACCESS_KEY) ? "[EMPTY]" : "[SET]") . "\n";
echo "  - Bucket Name:  " . (empty(R2_BUCKET_NAME) ? "[EMPTY]" : R2_BUCKET_NAME) . "\n";
echo "  - Public URL:   " . (empty(R2_PUBLIC_URL) ? "[NOT SET - using pre-signed fallback]" : R2_PUBLIC_URL) . "\n";
echo "  - Region:       " . R2_REGION . "\n\n";

if (empty(R2_ACCOUNT_ID) || empty(R2_ACCESS_KEY_ID) || empty(R2_SECRET_ACCESS_KEY) || empty(R2_BUCKET_NAME)) {
    echo "ERROR: One or more required credentials are empty. Please check 'includes/config.php'.\n";
    exit;
}

// 1. Create a dummy test file
$temp_file = tempnam(sys_get_temp_dir(), 'r2_test_');
$test_content = "Cloudflare R2 Connection Test Successful - " . date('Y-m-d H:i:s');
file_put_contents($temp_file, $test_content);
$test_key = "r2_test_diagnostic_" . time() . ".txt";

echo "1. Creating temporary file locally...\n";

// 2. Upload to R2
echo "2. Attempting to upload test file to R2 as '{$test_key}'...\n";
$uploaded = r2_upload($test_key, $temp_file, 'text/plain');

// Clean up local temp file
unlink($temp_file);

if ($uploaded) {
    echo "   ✓ Upload Successful!\n\n";
    
    // 3. Generate and display URLs
    echo "3. Generating access URLs:\n";
    $public_url = getMemeUrl($test_key);
    echo "   - Configured/Signed URL: {$public_url}\n\n";
    
    // 4. Delete the test object
    echo "4. Attempting to delete test file from R2...\n";
    $deleted = r2_delete($test_key);
    if ($deleted) {
        echo "   ✓ Deletion Successful! Cleanup complete.\n\n";
        echo "SUCCESS: Cloudflare R2 integration is fully functional!\n";
    } else {
        echo "   ✗ Deletion FAILED. You may need to manually delete '{$test_key}' from your bucket.\n";
        echo "WARNING: Connection succeeded but deletion failed. Check API key permissions (requires Delete permission).\n";
    }
} else {
    echo "   ✗ Upload FAILED.\n\n";
    echo "Troubleshooting Tips:\n";
    echo "  - Verify that the Account ID, Access Key ID, and Secret Access Key are 100% correct.\n";
    echo "  - Ensure the bucket name exists and matches exactly (case sensitive).\n";
    echo "  - Verify that your network permits outbound HTTPS traffic to the R2 endpoint.\n";
    echo "  - Check your Cloudflare R2 API token permissions (must allow Edit or Read/Write access).\n";
}

if (!$is_cli) {
    echo "</pre>";
}
?>
