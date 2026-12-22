<?php
declare(strict_types=1);

/* -------------------------------------------------------------------------
| Invoice footer image storage and display helpers
| ---------------------------------------------------------------------- */

if (!defined('PG_FOOTER_IMAGE_MAX_BYTES')) {
    define('PG_FOOTER_IMAGE_MAX_BYTES', 2 * 1024 * 1024);
}

/**
 * Resolve a footer image setting to a real file below storage/footer_images.
 */
function garage_footer_image_absolute_from_relative(string $relative): ?string
{
    $relative = trim(str_replace('\\', '/', $relative));
    if ($relative === '') {
        return null;
    }

    $base = realpath(PG_STORAGE_DIR . '/footer_images');
    $file = realpath(PG_STORAGE_DIR . '/' . ltrim($relative, '/'));
    if ($base === false || $file === false || !is_file($file)) {
        return null;
    }
    if (!str_starts_with($file, $base . DIRECTORY_SEPARATOR)) {
        return null;
    }

    return $file;
}

function garage_footer_image_file(int $garageId): ?string
{
    if ($garageId <= 0) {
        return null;
    }

    return garage_footer_image_absolute_from_relative(setting('invoice_footer_image', '', $garageId));
}

function garage_footer_image_url(int $garageId): string
{
    $file = garage_footer_image_file($garageId);
    if ($file === null) {
        return '';
    }

    return '/garage_footer_image.php?garage=' . $garageId . '&v=' . filemtime($file) . '-' . rawurlencode(basename($file));
}

function delete_garage_footer_image_file(string $relative): void
{
    $file = garage_footer_image_absolute_from_relative($relative);
    if ($file !== null) {
        @unlink($file);
    }
}

/**
 * Validate and store an uploaded invoice footer image.
 *
 * @return array{ok:bool,error:string,file_path:string}
 */
function store_garage_footer_image_upload(array $file, int $garageId): array
{
    $result = ['ok' => false, 'error' => '', 'file_path' => ''];

    if ($garageId <= 0) {
        $result['error'] = 'No garage context is available.';
        return $result;
    }
    if (empty($file['name']) || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        $result['error'] = 'Choose a footer image to upload.';
        return $result;
    }
    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'The footer image is larger than the server upload limit.',
            UPLOAD_ERR_FORM_SIZE => 'The footer image file is too large.',
            UPLOAD_ERR_PARTIAL => 'The footer image was only partly uploaded.',
            UPLOAD_ERR_NO_FILE => 'No footer image file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server has no temporary upload directory.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded footer image.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the footer image upload.',
        ];
        $result['error'] = $messages[(int) $file['error']] ?? 'The footer image upload failed.';
        return $result;
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        $result['error'] = 'The footer image file is empty.';
        return $result;
    }
    if ($size > PG_FOOTER_IMAGE_MAX_BYTES) {
        $result['error'] = 'The footer image must be 2 MB or smaller.';
        return $result;
    }

    $tmpName = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmpName)) {
        $result['error'] = 'The uploaded footer image could not be verified.';
        return $result;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmpName);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        $result['error'] = 'The footer image must be a JPG, PNG or WebP image.';
        return $result;
    }

    $dimensions = @getimagesize($tmpName);
    if ($dimensions === false || $dimensions[0] < 1 || $dimensions[1] < 1) {
        $result['error'] = 'The footer image could not be read.';
        return $result;
    }
    if ($dimensions[0] > 5000 || $dimensions[1] > 5000) {
        $result['error'] = 'The footer image is too large in dimensions. Use an image up to 5000 × 5000 pixels.';
        return $result;
    }

    $directory = PG_STORAGE_DIR . '/footer_images/' . $garageId;
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        $result['error'] = 'The server could not create the footer image storage folder.';
        return $result;
    }
    if (!is_writable($directory)) {
        $result['error'] = 'The footer image storage folder is not writable by the web server.';
        return $result;
    }

    $filename = date('Ymd-His') . '-' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $target = $directory . '/' . $filename;
    if (!move_uploaded_file($tmpName, $target)) {
        $result['error'] = 'The footer image could not be saved.';
        return $result;
    }

    $result['ok'] = true;
    $result['file_path'] = 'footer_images/' . $garageId . '/' . $filename;
    return $result;
}
