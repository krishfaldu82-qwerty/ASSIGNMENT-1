<?php
declare(strict_types=1);

/**
 * Unit tests that need no database and no web server.
 * Run from the project folder:   php tests/run.php
 * (needs PHP 8.1+ with the gd and fileinfo extensions - both are on in XAMPP)
 */

require __DIR__ . '/../lib/validation.php';
require __DIR__ . '/../lib/images.php';

$passed = 0;
$failed = 0;

function check(string $label, bool $ok): void
{
    global $passed, $failed;
    if ($ok) { $passed++; echo "  PASS  $label\n"; }
    else     { $failed++; echo "  FAIL  $label\n"; }
}

/** Run process_upload() on a prepared file and report the HTTP status of the exception (0 = accepted). */
function upload_status(string $path, int $maxBytes, string $dest): array
{
    $file = ['name' => 'x.jpg', 'type' => 'image/jpeg', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => filesize($path)];
    try {
        $r = process_upload($file, $dest, $maxBytes, fn() => true);   // pretend it came through HTTP
        return [0, $r];
    } catch (UploadException $e) {
        return [$e->getCode(), []];
    }
}

// ------------------------------------------------------------------ names
echo "Names\n";
check('accepts a normal name',            valid_name('Asha Patel'));
check('accepts accents',                  valid_name('José Álvarez'));
check('accepts apostrophe and hyphen',    valid_name("O'Brien-Smith"));
check('accepts non-Latin names',          valid_name('田中太郎'));
check('rejects empty',                    !valid_name(''));
check('rejects 41 characters',            !valid_name(str_repeat('a', 41)));
check('accepts 40 characters',            valid_name(str_repeat('a', 40)));
check('rejects HTML',                     !valid_name('<script>alert(1)</script>'));
check('rejects emoji / symbols',          !valid_name('Cool 😎 Guy'));
check('normalize collapses newlines/tabs', normalize_name("  Bob \n\t Smith  ") === 'Bob Smith');
check('normalize of only spaces is empty', normalize_name("   \n ") === '');

// ------------------------------------------------------------------ visitor codes
echo "Visitor codes\n";
$codes = [];
$badChars = false;
for ($i = 0; $i < 2000; $i++) {
    $c = generate_code();
    $codes[$c] = true;
    if (strlen($c) !== CODE_LENGTH || strspn($c, CODE_ALPHABET) !== CODE_LENGTH) { $badChars = true; }
}
check('codes are 6 characters from the safe alphabet', !$badChars);
check('2000 codes are (almost) all different',        count($codes) > 1990);
check('alphabet has no I, L, O, 0 or 1',              strpbrk(CODE_ALPHABET, 'ILO01') === false);
check('normalize_code uppercases and strips junk',    normalize_code(' k7m-2qx ') === 'K7M2QX');

// ------------------------------------------------------------------ image uploads
echo "Image uploads\n";
if (!extension_loaded('gd') || !extension_loaded('fileinfo')) {
    echo "  SKIP  gd or fileinfo extension missing - image tests not run\n";
} else {
    $tmp = sys_get_temp_dir() . '/slideshow_test_' . bin2hex(random_bytes(4));
    mkdir($tmp);
    $dest = $tmp . '/out';
    mkdir($dest);

    // big JPEG
    $im = imagecreatetruecolor(4000, 3000);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 80, 40));
    imagejpeg($im, "$tmp/big.jpg", 80);
    [$st, $r] = upload_status("$tmp/big.jpg", 8 * 1048576, $dest);
    check('large JPEG accepted',                          $st === 0);
    check('large JPEG is shrunk to 1920 px on the long side', $st === 0 && max($r['width'], $r['height']) === IMG_MAX_SIDE);
    check('stored file is a JPEG with a random name',     $st === 0 && preg_match('/^[a-f0-9]{32}\.jpg$/', $r['filename']) === 1
                                                           && (new finfo(FILEINFO_MIME_TYPE))->file("$dest/{$r['filename']}") === 'image/jpeg');

    // PNG with transparency
    $png = imagecreatetruecolor(300, 200);
    imagesavealpha($png, true);
    imagefill($png, 0, 0, imagecolorallocatealpha($png, 0, 0, 0, 127));
    imagepng($png, "$tmp/alpha.png");
    [$st] = upload_status("$tmp/alpha.png", 8 * 1048576, $dest);
    check('transparent PNG accepted and converted',       $st === 0);

    // a text file pretending to be a photo
    file_put_contents("$tmp/fake.jpg", "<?php echo 'hi'; ?> this is not an image");
    [$st] = upload_status("$tmp/fake.jpg", 8 * 1048576, $dest);
    check('text file renamed .jpg is rejected (415)',     $st === 415);

    // GIF is not on the allowed list
    $gif = imagecreatetruecolor(50, 50);
    imagegif($gif, "$tmp/anim.gif");
    [$st] = upload_status("$tmp/anim.gif", 8 * 1048576, $dest);
    check('GIF is rejected (415)',                        $st === 415);

    // size limit
    [$st] = upload_status("$tmp/big.jpg", 1000, $dest);
    check('file over the size limit is rejected (413)',   $st === 413);

    // empty file
    file_put_contents("$tmp/empty.jpg", '');
    [$st] = upload_status("$tmp/empty.jpg", 8 * 1048576, $dest);
    check('empty file is rejected (400)',                 $st === 400);

    // "pixel bomb": a tiny PNG whose header claims 20000 x 20000 pixels
    $ihdr = pack('N', 20000) . pack('N', 20000) . "\x08\x02\x00\x00\x00";
    $bomb = "\x89PNG\r\n\x1a\n"
          . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr))
          . pack('N', 0) . 'IEND' . pack('N', crc32('IEND'));
    file_put_contents("$tmp/bomb.png", $bomb);
    [$st] = upload_status("$tmp/bomb.png", 8 * 1048576, $dest);
    check('20000x20000 pixel header is rejected (not decoded)',  $st !== 0);

    // PHP's own upload error
    $file = ['name' => 'x.jpg', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0];
    try { process_upload($file, $dest, 1000, fn() => true); $code = 0; } catch (UploadException $e) { $code = $e->getCode(); }
    check('PHP upload_max_filesize error maps to 413',    $code === 413);

    // not a real HTTP upload
    try { process_upload(['error' => 0, 'tmp_name' => "$tmp/big.jpg"], $dest, 8 * 1048576); $code = 0; }
    catch (UploadException $e) { $code = $e->getCode(); }
    check('a file that was not uploaded over HTTP is refused', $code === 400);

    // clean up
    foreach (glob("$dest/*") ?: [] as $f) { unlink($f); }
    foreach (glob("$tmp/*") ?: [] as $f) { is_file($f) && unlink($f); }
    @rmdir($dest);
    @rmdir($tmp);
}

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
