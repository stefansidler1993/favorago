<?php
declare(strict_types=1);

// Preserve the submitted bytes, including the signed revisions of a digital PDF.
const RECORD_LIMIT_227 = 5 * 1024 * 1024;
const RECORD_VERSION_227 = "FGCR\x01";
const PERMIT_VERSION_229 = "FGWP\x01";

const AHV_VERSION_231 = "FGAH\x01";
const CERT_VERSION_232 = "FGSC\x01";

// The envelope and AAD bind each ciphertext to one document kind even when keys are misconfigured.
function recordVersion231(bool|string $permit): string {
    return match ($permit) {
        false => RECORD_VERSION_227,
        true => PERMIT_VERSION_229,
        'ahv' => AHV_VERSION_231,
        'cert' => CERT_VERSION_232,
        default => throw new RuntimeException('unavailable')
    };
}

function recordUpload227(array $file): string {
    $path = $file['tmp_name'] ?? null;
    $size = $file['size'] ?? null;
    $name = $file['name'] ?? null;
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !is_string($name)
        || !is_int($size) || $size < 1 || $size > RECORD_LIMIT_227 || !is_uploaded_file($path)
        || @filesize($path) !== $size) {
        throw new RuntimeException('fileError');
    }
    $bytes = @file_get_contents($path, false, null, 0, RECORD_LIMIT_227 + 1);
    if ($bytes === false || strlen($bytes) !== $size) throw new RuntimeException('fileError');
    $extensions = ['application/pdf'=>['pdf'], 'image/jpeg'=>['jpg','jpeg'], 'image/png'=>['png']];
    if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $extensions[recordMime227($bytes)], true)) {
        throw new RuntimeException('fileError');
    }
    return $bytes;
}

// Structural checks only. Authenticity and the identity on the extract need human review.
function recordPdf227(string $bytes): bool {
    if (!preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)[\r\n]/', $bytes)
        || !preg_match('/startxref\s+(\d{1,10})\s+%%EOF\s*\z/', substr($bytes, -2048), $end)
        || !preg_match('/\b\d+\s+\d+\s+obj\b/', $bytes) || !str_contains($bytes, 'endobj')
        || !preg_match('~/Root\s+\d+\s+\d+\s+R\b~', $bytes)) return false;
    // Use the last cross-reference offset. Signed documents may contain earlier EOF markers.
    $offset = (int)$end[1];
    if ($offset < 9 || $offset >= strlen($bytes)) return false;
    $ref = substr($bytes, $offset, 4096);
    if (preg_match('/\Axref\s+\d+\s+\d+\s+\d{10}\s+\d{5}\s+[nf]\b/', $ref)) {
        if (strpos($bytes, 'trailer', $offset) === false) return false;
    } elseif (!preg_match('~\A\d+\s+\d+\s+obj\s*<<~', $ref)
        || !preg_match('~/Type\s*/XRef\b~', $ref)) {
        return false;
    }
    // No password-protected documents, embedded files or executable actions.
    return preg_match('~/(?:Encrypt|JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA)\b~', $bytes) === 0;
}

function recordMime227(string $bytes): string {
    if ($bytes === '' || strlen($bytes) > RECORD_LIMIT_227) throw new RuntimeException('fileError');
    if (!class_exists('finfo')) throw new RuntimeException('unavailable');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if ($mime === 'application/pdf' && recordPdf227($bytes)) return $mime;
    if (($mime === 'image/jpeg' && str_ends_with($bytes, "\xff\xd9"))
        || ($mime === 'image/png' && str_ends_with($bytes, "\0\0\0\0IEND\xae\x42\x60\x82"))) {
        $info = @getimagesizefromstring($bytes);
        // Bound memory use before invoking a decoder on compressed content.
        if (!$info || $info['mime'] !== $mime || $info[0] < 1 || $info[1] < 1
            || $info[0] > 12000 || $info[1] > 12000 || $info[0] * $info[1] > 20000000) {
            throw new RuntimeException('fileError');
        }
        if (!function_exists('imagecreatefromstring')) throw new RuntimeException('unavailable');
        if (@imagecreatefromstring($bytes) !== false) return $mime;
    }
    throw new RuntimeException('fileError');
}

function recordKey227(bool $create, bool|string $permit = false): string {
    global $configPath;
    if (!is_string($configPath) || !is_file($configPath)) throw new RuntimeException('unavailable');
    $dir = realpath(dirname($configPath));
    if (!$dir || !is_dir($dir) || (fileperms($dir) & 0002)) throw new RuntimeException('unavailable');
    foreach ([dirname(__DIR__), $_SERVER['DOCUMENT_ROOT'] ?? ''] as $root) {
        if ($root === '') continue;
        $root = realpath($root);
        if (!$root || str_starts_with($dir.'/', rtrim($root, '/').'/')) throw new RuntimeException('unavailable');
    }
    // Lock the existing config inode before any existence check. Its contents never change.
    $guard = @fopen($configPath, 'rb');
    if (!$guard) throw new RuntimeException('unavailable');
    $path = $dir.match ($permit) {
        false => '/record-certificate.key',
        true => '/work-permit.key',
        'ahv' => '/ahv-proof.key',
        'cert' => '/service-certifications.key',
        default => throw new RuntimeException('unavailable')
    };
    try {
        if (!@flock($guard, LOCK_EX)) throw new RuntimeException('unavailable');
        clearstatcache(true, $path);
        if (is_link($path)) throw new RuntimeException('unavailable');
        if ($create && !file_exists($path)) {
            $key = random_bytes(32);
            $mask = umask(0077);
            try { $new = @fopen($path, 'xb'); } finally { umask($mask); }
            if (!$new) throw new RuntimeException('unavailable');
            try {
                if (!@chmod($path, 0600) || @fwrite($new, $key) !== 32 || !@fflush($new)) {
                    throw new RuntimeException('unavailable');
                }
            } finally { fclose($new); }
            clearstatcache(true, $path);
        }
        $st = @lstat($path);
        if (!$st || ($st['mode'] & 0177777) !== 0100600 || $st['size'] !== 32 || $st['nlink'] !== 1) {
            throw new RuntimeException('unavailable');
        }
        $handle = @fopen($path, 'rb');
        if (!$handle) throw new RuntimeException('unavailable');
        try {
            $opened = fstat($handle);
            if (!$opened || $opened['ino'] !== $st['ino'] || $opened['dev'] !== $st['dev']) {
                throw new RuntimeException('unavailable');
            }
            $key = @fread($handle, 33);
            if (!is_string($key) || strlen($key) !== 32) throw new RuntimeException('unavailable');
            return $key;
        } finally { fclose($handle); }
    } finally {
        @flock($guard, LOCK_UN);
        fclose($guard);
    }
}

function recordAad227(string $owner, string $revision, bool|string $permit = false, string $service = '', string $kind = ''): string {
    foreach ([$owner, $revision] as $id) {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) throw new RuntimeException('unavailable');
    }
    $aad = recordVersion231($permit).$owner.$revision;
    if ($permit !== 'cert') return $aad;
    // Never accept a valid envelope in a different slot, even for the same collaborator.
    if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $service) ||
        !in_array($kind, ['specialty','safety','other'], true)) throw new RuntimeException('unavailable');
    return $aad."\0".$service."\0".$kind;
}

function recordEncrypt227(string $bytes, string $owner, string $revision, bool|string $permit = false, string $service = '', string $kind = ''): string {
    if ($bytes === '' || strlen($bytes) > RECORD_LIMIT_227) throw new RuntimeException('fileError');
    try {
        $aad = recordAad227($owner, $revision, $permit, $service, $kind);
        $nonce = random_bytes(12);
        $tag = '';
        $data = @openssl_encrypt($bytes, 'aes-256-gcm', recordKey227(true, $permit), OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
        if ($data === false || strlen($tag) !== 16) throw new RuntimeException('unavailable');
        return recordVersion231($permit).$nonce.$tag.$data;
    } catch (Throwable $e) {
        throw new RuntimeException('unavailable');
    }
}

function recordDecrypt227(string $cipher, string $owner, string $revision, bool|string $permit = false, string $service = '', string $kind = ''): string {
    try {
        $version = recordVersion231($permit);
        $start = strlen($version);
        $length = strlen($cipher) - $start - 12 - 16;
        if (!str_starts_with($cipher, $version) || $length < 1 || $length > RECORD_LIMIT_227) {
            throw new RuntimeException('unavailable');
        }
        $aad = recordAad227($owner, $revision, $permit, $service, $kind);
        $plain = @openssl_decrypt(substr($cipher, $start+28), 'aes-256-gcm', recordKey227(false, $permit), OPENSSL_RAW_DATA,
            substr($cipher, $start, 12), substr($cipher, $start+12, 16), $aad);
        if ($plain === false) throw new RuntimeException('unavailable');
        return $plain;
    } catch (Throwable $e) {
        throw new RuntimeException('unavailable');
    }
}
