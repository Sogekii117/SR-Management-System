<?php

namespace App\Core;

/**
 * Secure file upload foundation.
 *
 * Validates error state, size, extension against a MIME whitelist, and verifies
 * the real MIME type before moving the file to storage/uploads with a random name.
 * No module uses this yet; it exists so later phases (e.g. order artwork) can rely
 * on a safe, single implementation.
 */
class Uploader
{
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const ALLOWED = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'pdf'  => 'application/pdf',
    ];

    /** @return string relative path inside storage/uploads */
    public static function store(array $file, string $subdir = ''): string
    {
        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Upload failed (error code ' . $error . ').');
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new \RuntimeException('Invalid upload source.');
        }
        if ((int) $file['size'] > self::MAX_BYTES) {
            throw new \RuntimeException('File is too large (max 5 MB).');
        }

        $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!isset(self::ALLOWED[$extension])) {
            throw new \RuntimeException('File type is not allowed.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if ($mime !== self::ALLOWED[$extension]) {
            throw new \RuntimeException('File content does not match its extension.');
        }

        $subdir = preg_replace('/[^a-z0-9_-]/i', '', $subdir);
        $relativeDir = 'storage/uploads' . ($subdir !== '' ? '/' . $subdir : '');
        $targetDir = BASE_PATH . '/' . $relativeDir;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            throw new \RuntimeException('Could not create the upload directory.');
        }

        $fileName = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($file['tmp_name'], $targetDir . '/' . $fileName)) {
            throw new \RuntimeException('Could not save the uploaded file.');
        }

        return $relativeDir . '/' . $fileName;
    }
}
