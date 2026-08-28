<?php
/**
 * includes/uploader.php
 * Secure Image Upload Service for Wayfare (Events, Attractions, Guides, Routes).
 *
 * Rules:
 * - Allowed extensions: jpg, jpeg, png, webp
 * - Allowed MIME types: image/jpeg, image/png, image/webp
 * - Max file size: 5 MB
 * - Safe randomized filename generated via bin2hex(random_bytes())
 * - Traversal protection
 * - Script execution disabled in uploads folder
 */

define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB

/**
 * Ensure upload directory exists and has basic protection.
 */
function ensure_upload_dir_exists(): void {
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }
    $htaccess = UPLOAD_DIR . '.htaccess';
    if (!file_exists($htaccess)) {
        // Disable script execution in uploads folder for security
        @file_put_contents($htaccess, "<FilesMatch \"\\.(php|phtml|php3|php4|php5|php7|php8|phps|cgi|pl|exe|sh|py)$\">\n    Order Allow,Deny\n    Deny from all\n</FilesMatch>\n");
    }
}

/**
 * Handle image upload from $_FILES.
 *
 * @param string $inputName The name attribute of the <input type="file">
 * @param string $prefix Prefix for the saved filename (e.g. 'event_', 'attraction_', 'guide_')
 * @param string $fallback Current/fallback image if no file was uploaded
 * @return array ['success' => bool, 'filename' => string, 'error' => ?string]
 */
function handle_image_upload(string $inputName, string $prefix = 'img_', string $fallback = 'images.jpg'): array {
    ensure_upload_dir_exists();

    if (!isset($_FILES[$inputName]) || $_FILES[$inputName]['error'] === UPLOAD_ERR_NO_FILE) {
        // No file uploaded; keep existing/fallback
        return ['success' => true, 'filename' => $fallback, 'error' => null];
    }

    $file = $_FILES[$inputName];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds server maximum upload size.',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds HTML form maximum size.',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder on server.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
            UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.',
        ];
        return ['success' => false, 'filename' => $fallback, 'error' => $uploadErrors[$file['error']] ?? 'Unknown upload error.'];
    }

    // 1. File size check
    if ($file['size'] > MAX_UPLOAD_BYTES) {
        return ['success' => false, 'filename' => $fallback, 'error' => 'Image size exceeds maximum limit of 5MB.'];
    }

    // 2. Extension check
    $origName = basename($file['name']);
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];

    if (!in_array($ext, $allowedExts, true)) {
        return ['success' => false, 'filename' => $fallback, 'error' => 'Invalid file format. Only JPG, JPEG, PNG, and WEBP images are allowed.'];
    }

    // 3. MIME type & Image Integrity check
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
    $mime = '';

    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = finfo_file($finfo, $file['tmp_name']) ?: '';
        }
    } elseif (function_exists('mime_content_type')) {
        $mime = @mime_content_type($file['tmp_name']) ?: '';
    }

    if ($mime !== '' && !in_array($mime, $allowedMimes, true)) {
        return ['success' => false, 'filename' => $fallback, 'error' => 'Invalid MIME type detected (' . htmlspecialchars($mime) . '). Upload rejected for security.'];
    }

    // GD image verification if available
    if (function_exists('getimagesize')) {
        $imgInfo = @getimagesize($file['tmp_name']);
        if ($imgInfo === false) {
            return ['success' => false, 'filename' => $fallback, 'error' => 'Corrupt or invalid image file.'];
        }
    }

    // 4. Generate safe randomized filename
    $safeFilename = 'uploads/' . preg_replace('/[^a-z0-9_]/i', '', $prefix) . bin2hex(random_bytes(8)) . '.' . $ext;
    $targetPath = __DIR__ . '/../' . $safeFilename;

    // Handle both real HTTP uploads and test harness moves
    $saved = false;
    if (is_uploaded_file($file['tmp_name'])) {
        $saved = move_uploaded_file($file['tmp_name'], $targetPath);
    } else {
        $saved = @copy($file['tmp_name'], $targetPath);
    }

    if (!$saved) {
        return ['success' => false, 'filename' => $fallback, 'error' => 'Failed to save uploaded file to destination.'];
    }

    return ['success' => true, 'filename' => $safeFilename, 'error' => null];
}
