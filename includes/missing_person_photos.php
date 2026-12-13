<?php

declare(strict_types=1);

function missingPersonPhotoDirectory(): string
{
    $privateRoot = getenv('RESCUEMIND_PRIVATE_STORAGE');
    if (!is_string($privateRoot) || $privateRoot === '') {
        $uploadTemp = ini_get('upload_tmp_dir');
        $privateRoot = is_string($uploadTemp) && $uploadTemp !== ''
            ? $uploadTemp . DIRECTORY_SEPARATOR . 'rescuemind-private'
            : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rescuemind-private';
    }

    return rtrim($privateRoot, DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . 'missing-person-photos';
}

function missingPersonPhotoPath(string $filename): ?string
{
    if (!preg_match('/^[a-f0-9]{64}\.jpg$/', $filename)) {
        return null;
    }

    return missingPersonPhotoDirectory() . DIRECTORY_SEPARATOR . $filename;
}

function storeMissingPersonPhoto(array $upload): string
{
    $error = filter_var($upload['error'] ?? UPLOAD_ERR_NO_FILE, FILTER_VALIDATE_INT);
    if ($error !== UPLOAD_ERR_OK) {
        $message = match ($error) {
            UPLOAD_ERR_NO_FILE => 'Attach a recent photograph (JPG, PNG, or WebP; up to 5 MB).',
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The photograph must be no larger than 5 MB.',
            UPLOAD_ERR_PARTIAL => 'The photograph upload was incomplete. Please try again.',
            default => 'The photograph could not be uploaded. Please try again.',
        };
        throw new InvalidArgumentException($message);
    }

    $temporaryPath = $upload['tmp_name'] ?? null;
    if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
        throw new InvalidArgumentException('Choose a valid photograph to upload.');
    }

    $maximumBytes = 5 * 1024 * 1024;
    $actualBytes = filesize($temporaryPath);
    if ($actualBytes === false || $actualBytes < 1 || $actualBytes > $maximumBytes) {
        throw new InvalidArgumentException('The photograph must be larger than 0 bytes and no larger than 5 MB.');
    }

    $imageInfo = @getimagesize($temporaryPath);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    if (
        $imageInfo === false
        || !isset($imageInfo['mime'], $imageInfo[0], $imageInfo[1])
        || !in_array($mime, $allowedMimes, true)
        || $imageInfo['mime'] !== $mime
    ) {
        throw new InvalidArgumentException('Upload a valid JPG, PNG, or WebP photograph.');
    }

    $width = (int) $imageInfo[0];
    $height = (int) $imageInfo[1];
    if ($width < 1 || $height < 1 || $width > 10000 || $height > 10000 || $width * $height > 12000000) {
        throw new InvalidArgumentException('The photograph dimensions are too large. Use an image under 12 megapixels.');
    }

    $imageBytes = file_get_contents($temporaryPath);
    $source = $imageBytes === false ? false : @imagecreatefromstring($imageBytes);
    if ($source === false) {
        throw new InvalidArgumentException('The uploaded photograph could not be decoded.');
    }

    $normalized = imagecreatetruecolor($width, $height);
    if ($normalized === false) {
        imagedestroy($source);
        throw new RuntimeException('Photo image processing could not be initialized.');
    }
    $background = imagecolorallocate($normalized, 255, 255, 255);
    imagefill($normalized, 0, 0, $background);
    if (!imagecopy($normalized, $source, 0, 0, 0, 0, $width, $height)) {
        imagedestroy($source);
        imagedestroy($normalized);
        throw new RuntimeException('Photo image processing failed.');
    }

    $directory = missingPersonPhotoDirectory();
    $createdDirectory = false;
    if (!is_dir($directory)) {
        $createdDirectory = mkdir($directory, 0700, true);
        if (!$createdDirectory && !is_dir($directory)) {
            imagedestroy($source);
            imagedestroy($normalized);
            throw new RuntimeException('Private photo storage could not be created.');
        }
    }
    $realDirectory = realpath($directory);
    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if (
        $realDirectory === false
        || ($documentRoot !== false && (
            $realDirectory === $documentRoot
            || str_starts_with($realDirectory, rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
        ))
    ) {
        imagedestroy($source);
        imagedestroy($normalized);
        if ($createdDirectory) {
            @rmdir($directory);
        }
        throw new RuntimeException('Private photo storage must be outside the web root.');
    }
    if (!is_writable($directory)) {
        imagedestroy($source);
        imagedestroy($normalized);
        throw new RuntimeException('Private photo storage is not writable by the web server.');
    }

    $filename = bin2hex(random_bytes(32)) . '.jpg';
    $path = $directory . DIRECTORY_SEPARATOR . $filename;
    $saved = imagejpeg($normalized, $path, 88);
    imagedestroy($source);
    imagedestroy($normalized);
    if (!$saved || !chmod($path, 0600)) {
        if (is_file($path) && !unlink($path)) {
            error_log('Unable to remove incomplete missing-person photo: ' . $path);
        }
        throw new RuntimeException('The photograph could not be saved to private storage.');
    }

    return $filename;
}

function deleteMissingPersonPhoto(string $filename): void
{
    $path = missingPersonPhotoPath($filename);
    if ($path !== null && is_file($path) && !unlink($path)) {
        error_log('Unable to remove missing-person photo: ' . $path);
    }
}
