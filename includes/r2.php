<?php
// includes/r2.php

class R2Client {
    private $accountId;
    private $accessKey;
    private $secretKey;
    private $bucket;
    private $region;

    public function __construct($accountId, $accessKey, $secretKey, $bucket, $region = 'auto') {
        $this->accountId = $accountId;
        $this->accessKey = $accessKey;
        $this->secretKey = $secretKey;
        $this->bucket = $bucket;
        $this->region = $region;
    }

    /**
     * Get the endpoint host name
     */
    private function getHost() {
        return $this->accountId . '.r2.cloudflarestorage.com';
    }

    /**
     * Get the endpoint URL
     */
    private function getEndpoint() {
        return "https://" . $this->getHost();
    }

    /**
     * Uploads a local file to Cloudflare R2
     * 
     * @param string $key Object key (filename) in the bucket
     * @param string $filePath Absolute path to local file
     * @param string $mimeType MIME type of the file
     * @return bool True on success, false on failure
     */
    public function uploadFile($key, $filePath, $mimeType = 'application/octet-stream') {
        $content = file_get_contents($filePath);
        if ($content === false) {
            return false;
        }

        $method = 'PUT';
        $endpoint = $this->getEndpoint();
        // Cloudflare R2 works with path-style access
        $uri = '/' . rawurlencode($this->bucket) . '/' . rawurlencode($key);
        $url = $endpoint . $uri;

        $date = gmdate('Ymd\THis\Z');
        $shortDate = gmdate('Ymd');
        $payloadHash = hash('sha256', $content);

        $headers = [
            'cache-control' => 'public, max-age=31536000, immutable',
            'content-type' => $mimeType,
            'host' => $this->getHost(),
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $date,
        ];

        // Sort headers alphabetically by key
        ksort($headers);

        $canonicalHeaders = '';
        $signedHeadersList = [];
        foreach ($headers as $k => $v) {
            $canonicalHeaders .= $k . ':' . trim($v) . "\n";
            $signedHeadersList[] = $k;
        }
        $signedHeaders = implode(';', $signedHeadersList);

        $canonicalRequest = implode("\n", [
            $method,
            $uri,
            '', // No query string parameters
            $canonicalHeaders,
            $signedHeaders,
            $payloadHash
        ]);

        $credentialScope = "{$shortDate}/{$this->region}/s3/aws4_request";
        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $date,
            $credentialScope,
            hash('sha256', $canonicalRequest)
        ]);

        // Calculate Signature
        $kDate = hash_hmac('sha256', $shortDate, 'AWS4' . $this->secretKey, true);
        $kRegion = hash_hmac('sha256', $this->region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $authHeader = "AWS4-HMAC-SHA256 Credential={$this->accessKey}/{$credentialScope}, SignedHeaders={$signedHeaders}, Signature={$signature}";

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $content);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);

        $httpHeaders = [];
        foreach ($headers as $k => $v) {
            $httpHeaders[] = ucfirst($k) . ': ' . $v;
        }
        $httpHeaders[] = 'Authorization: ' . $authHeader;
        curl_setopt($ch, CURLOPT_HTTPHEADER, $httpHeaders);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Set to false for local/Windows environments without CA certificates

        $response = curl_exec($ch);
        if ($response === false) {
            error_log("R2Client Curl error: " . curl_error($ch));
        }
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($httpCode < 200 || $httpCode >= 300) {
            error_log("R2Client HTTP Code: " . $httpCode);
            error_log("R2Client Response: " . $response);
        }
        curl_close($ch);

        return ($httpCode >= 200 && $httpCode < 300);
    }

    /**
     * Deletes an object from Cloudflare R2
     * 
     * @param string $key Object key (filename) in the bucket
     * @return bool True on success, false on failure
     */
    public function deleteObject($key) {
        $method = 'DELETE';
        $endpoint = $this->getEndpoint();
        $uri = '/' . rawurlencode($this->bucket) . '/' . rawurlencode($key);
        $url = $endpoint . $uri;

        $date = gmdate('Ymd\THis\Z');
        $shortDate = gmdate('Ymd');
        $payloadHash = hash('sha256', ''); // Empty body payload hash

        $headers = [
            'host' => $this->getHost(),
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $date,
        ];

        ksort($headers);

        $canonicalHeaders = '';
        $signedHeadersList = [];
        foreach ($headers as $k => $v) {
            $canonicalHeaders .= $k . ':' . trim($v) . "\n";
            $signedHeadersList[] = $k;
        }
        $signedHeaders = implode(';', $signedHeadersList);

        $canonicalRequest = implode("\n", [
            $method,
            $uri,
            '', // No query string
            $canonicalHeaders,
            $signedHeaders,
            $payloadHash
        ]);

        $credentialScope = "{$shortDate}/{$this->region}/s3/aws4_request";
        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $date,
            $credentialScope,
            hash('sha256', $canonicalRequest)
        ]);

        // Calculate Signature
        $kDate = hash_hmac('sha256', $shortDate, 'AWS4' . $this->secretKey, true);
        $kRegion = hash_hmac('sha256', $this->region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $authHeader = "AWS4-HMAC-SHA256 Credential={$this->accessKey}/{$credentialScope}, SignedHeaders={$signedHeaders}, Signature={$signature}";

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);

        $httpHeaders = [];
        foreach ($headers as $k => $v) {
            $httpHeaders[] = ucfirst($k) . ': ' . $v;
        }
        $httpHeaders[] = 'Authorization: ' . $authHeader;
        curl_setopt($ch, CURLOPT_HTTPHEADER, $httpHeaders);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Set to false for local/Windows environments without CA certificates

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ($httpCode >= 200 && $httpCode < 300);
    }

    /**
     * Generates a pre-signed URL for GET requests on private buckets
     * 
     * @param string $key Object key (filename) in the bucket
     * @param int $expiresInSeconds URL expiration time
     * @return string Pre-signed URL
     */
    public function getPresignedUrl($key, $expiresInSeconds = 3600) {
        $method = 'GET';
        $endpoint = $this->getEndpoint();
        $uri = '/' . rawurlencode($this->bucket) . '/' . rawurlencode($key);

        $date = gmdate('Ymd\THis\Z');
        $shortDate = gmdate('Ymd');
        $credentialScope = "{$shortDate}/{$this->region}/s3/aws4_request";

        // Query parameters required for pre-signed URLs
        $queryParams = [
            'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential' => $this->accessKey . '/' . $credentialScope,
            'X-Amz-Date' => $date,
            'X-Amz-Expires' => (string)$expiresInSeconds,
            'X-Amz-SignedHeaders' => 'host'
        ];

        // Sort query params alphabetically
        ksort($queryParams);

        $queryStringParts = [];
        foreach ($queryParams as $k => $v) {
            $queryStringParts[] = rawurlencode($k) . '=' . rawurlencode($v);
        }
        $canonicalQueryString = implode('&', $queryStringParts);

        $canonicalHeaders = "host:" . $this->getHost() . "\n";
        $signedHeaders = "host";

        // Pre-signed URLs require 'UNSIGNED-PAYLOAD' as the payload hash
        $canonicalRequest = implode("\n", [
            $method,
            $uri,
            $canonicalQueryString,
            $canonicalHeaders,
            $signedHeaders,
            'UNSIGNED-PAYLOAD'
        ]);

        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $date,
            $credentialScope,
            hash('sha256', $canonicalRequest)
        ]);

        // Calculate Signature
        $kDate = hash_hmac('sha256', $shortDate, 'AWS4' . $this->secretKey, true);
        $kRegion = hash_hmac('sha256', $this->region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        return $endpoint . $uri . '?' . $canonicalQueryString . '&X-Amz-Signature=' . $signature;
    }
}
