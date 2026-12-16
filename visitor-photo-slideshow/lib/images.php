<?php
declare(strict_types=1);

// Image validation and processing. Every upload is decoded and re-encoded as a fresh JPEG,
// which (1) proves it really is an image, (2) strips EXIF metadata such as GPS location,
// and (3) means the stored file never contains anything the visitor sent except pixels.

const IMG_MAX_SIDE   = 1920;        // longest side of the stored photo
const IMG_MAX_DIM    = 12000;       // reject anything with a side longer than this
const IMG_MAX_PIXELS = 40000000;    // reject "decompression bombs" before decoding
const IMG_QUALITY    = 85;

class UploadException extends RuntimeException
{
    /** The exception code doubles as the HTTP status to answer with. */
}

function upload_error_message(int $err): array
{
    return match ($err) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => ['That file is too large.', 413],
        UPLOAD_ERR_PARTIAL                        => ['The upload was interrupted. Please try again.', 400],
        UPLOAD_ERR_NO_FILE                        => ['No file was received.', 400],
        default                                   => ['The server could not save the file.', 500],
    };
}

function allowed_image_types(): array
{
    $types = ['image/jpeg' => 'jpeg', 'image/png' => 'png'];
    if (function_exists('imagecreatefromwebp')) {
        $types['image/webp'] = 'webp';
    }
    return $types;
}

/**
 * Validate one uploaded file and store a cleaned copy in $destDir.
 *
 * @param array         $file        one entry of $_FILES
 * @param callable|null $isUploaded  override for tests (defaults to is_uploaded_file)
 * @return array{filename:string,width:int,height:int,bytes:int}
 * @throws UploadException with a message that is safe to show to the visitor
 */
function process_upload(array $file, string $destDir, int $maxBytes, ?callable $isUploaded = null): array
{
    $isUploaded ??= 'is_uploaded_file';

    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        [$msg, $status] = upload_error_message($err);
        throw new UploadException($msg, $status);
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !$isUploaded($tmp)) {
        throw new UploadException('Invalid upload.', 400);
    }

    $size = filesize($tmp);
    if ($size === false || $size === 0) {
        throw new UploadException('That file is empty.', 400);
    }
    if ($size > $maxBytes) {
        throw new UploadException('That file is larger than ' . round($maxBytes / 1048576) . ' MB.', 413);
    }

    // Trust the file's content, never its name or the browser-supplied type.
    $mime    = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $allowed = allowed_image_types();
    if (!isset($allowed[$mime])) {
        throw new UploadException('Only JPEG, PNG or WebP photos are allowed.', 415);
    }

    $info = @getimagesize($tmp);
    if ($info === false) {
        throw new UploadException('That file could not be read as a photo.', 400);
    }
    [$w, $h] = $info;
    if ($w < 1 || $h < 1 || $w > IMG_MAX_DIM || $h > IMG_MAX_DIM || $w * $h > IMG_MAX_PIXELS) {
        throw new UploadException('That photo has too many pixels. Choose a smaller one.', 413);
    }

    @ini_set('memory_limit', '768M');
    $src = match ($allowed[$mime]) {
        'jpeg'  => @imagecreatefromjpeg($tmp),
        'png'   => @imagecreatefrompng($tmp),
        'webp'  => @imagecreatefromwebp($tmp),
    };
    if ($src === false) {
        throw new UploadException('That photo could not be read. It may be damaged.', 400);
    }

    // Phones store "rotate me" in EXIF. We drop EXIF, so apply the rotation to the pixels first.
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif        = @exif_read_data($tmp);
        $orientation = (int)($exif['Orientation'] ?? 1);
        $angle       = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        if ($angle !== 0) {
            $rotated = imagerotate($src, $angle, 0);
            if ($rotated !== false) {
                $src = $rotated;
            }
        }
    }

    $w     = imagesx($src);
    $h     = imagesy($src);
    $scale = min(1.0, IMG_MAX_SIDE / max($w, $h));
    $nw    = max(1, (int)round($w * $scale));
    $nh    = max(1, (int)round($h * $scale));

    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));   // transparent PNGs end up on white
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

    $name = bin2hex(random_bytes(16)) . '.jpg';
    $path = rtrim($destDir, '/\\') . '/' . $name;
    if (!imagejpeg($dst, $path, IMG_QUALITY)) {
        throw new UploadException('The server could not save the photo.', 500);
    }
    @chmod($path, 0644);

    return ['filename' => $name, 'width' => $nw, 'height' => $nh, 'bytes' => (int)filesize($path)];
}
