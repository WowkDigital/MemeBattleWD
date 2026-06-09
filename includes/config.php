<?php
// includes/config.php

/**
 * Cloudflare R2 Object Storage Configuration
 */

// Enable/Disable Cloudflare R2 integration
define('R2_ENABLED', false);

// Cloudflare Account ID (found in the Cloudflare Dashboard URL, e.g., 'a1b2c3d4e5f6g7h8i9j0')
define('R2_ACCOUNT_ID', '');

// R2 API Access Key ID
define('R2_ACCESS_KEY_ID', '');

// R2 API Secret Access Key
define('R2_SECRET_ACCESS_KEY', '');

// R2 Bucket Name
define('R2_BUCKET_NAME', '');

// Public R2 Bucket URL or Custom Domain (e.g. https://pub-123456789.r2.dev or https://memes.yourdomain.com)
// If set, image requests will be redirected to this domain directly (much faster and saves server bandwidth).
// If left empty, a pre-signed URL will be generated automatically.
define('R2_PUBLIC_URL', '');

// Region for Cloudflare R2 (defaults to 'auto')
define('R2_REGION', 'auto');
