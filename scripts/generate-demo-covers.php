<?php
/**
 * CLI Cover Generator: Demo Book Covers (scripts/generate-demo-covers.php)
 *
 * Generates 400x600 JPEG book covers via GD for any book where `image IS NULL`,
 * validates each output with getimagesize(), and updates `books.image`.
 *
 * Usage:
 *   php -d extension=gd scripts/generate-demo-covers.php
 * (or `php scripts/generate-demo-covers.php` if extension=gd is enabled in php.ini)
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

if (!extension_loaded('gd') || !function_exists('imagecreatetruecolor') || !function_exists('imagettftext') || !function_exists('imagejpeg')) {
    fwrite(
        STDERR,
        "Error: PHP GD extension with FreeType + JPEG support is required.\n"
        . "Run with: php -d extension=gd scripts/generate-demo-covers.php\n"
    );
    exit(1);
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$boldFontCandidates = [
    APP_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'DroidSans-Bold.ttf',
    APP_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'DejaVuSans-Bold.ttf',
    'C:\\Windows\\Fonts\\arialbd.ttf',
];
$regularFontCandidates = [
    APP_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'DroidSans.ttf',
    APP_ROOT . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'DejaVuSans.ttf',
    'C:\\Windows\\Fonts\\arial.ttf',
];

$findFont = static function (array $paths): ?string {
    foreach ($paths as $path) {
        if (is_file($path)) {
            return $path;
        }
    }
    return null;
};

$boldFont = $findFont($boldFontCandidates);
$regularFont = $findFont($regularFontCandidates) ?? $boldFont;
if ($boldFont === null || $regularFont === null) {
    fwrite(STDERR, "Error: No TTF font found in assets/fonts/.\n");
    exit(1);
}

if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
    fwrite(STDERR, "Error: Could not create uploads directory.\n");
    exit(1);
}

// 8 distinct pleasant book-cover palettes: [topRGB, bottomRGB, accentRGB]
$palettes = [
    'Textbook'       => [[29, 78, 137],  [16, 44, 84],   [147, 197, 253]],
    'Fiction'        => [[109, 40, 128], [66, 20, 82],   [233, 213, 255]],
    'Non-fiction'    => [[15, 118, 110], [11, 79, 74],   [153, 246, 228]],
    'Science & Tech' => [[30, 64, 175],  [17, 37, 108],  [147, 197, 253]],
    'Literature'     => [[136, 19, 55],  [85, 12, 34],   [254, 205, 211]],
    'Self-help'      => [[180, 83, 9],   [118, 49, 6],   [253, 230, 138]],
    'Children'       => [[21, 128, 61],  [14, 83, 39],   [187, 247, 208]],
    'Other'          => [[51, 65, 85],   [30, 41, 59],   [203, 213, 225]],
];

/**
 * Word-wrap text against exact TTF pixel width using imagettfbbox().
 *
 * @return array<int, string>
 */
$wrapText = static function (string $text, string $font, float $size, int $maxWidth, int $maxLines): array {
    $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (empty($words)) {
        return ['Untitled'];
    }

    $measureWidth = static function (string $line) use ($font, $size): int {
        $box = imagettfbbox($size, 0, $font, $line);
        if ($box === false) {
            return strlen($line) * (int) $size;
        }
        return (int) abs($box[2] - $box[0]);
    };

    $lines = [];
    $current = '';
    foreach ($words as $word) {
        $candidate = ($current === '') ? $word : ($current . ' ' . $word);
        if ($measureWidth($candidate) <= $maxWidth) {
            $current = $candidate;
        } else {
            if ($current !== '') {
                $lines[] = $current;
            }
            $current = $word;
        }
    }
    if ($current !== '') {
        $lines[] = $current;
    }

    if (count($lines) > $maxLines) {
        $lines = array_slice($lines, 0, $maxLines);
        $last = rtrim($lines[$maxLines - 1], " \t.,;:");
        $lines[$maxLines - 1] = mb_substr($last, 0, max(1, mb_strlen($last, 'UTF-8') - 1), 'UTF-8') . '...';
    }

    return $lines;
};

/**
 * Render a 400x600 JPEG cover image and verify it with getimagesize().
 */
$renderCover = static function (
    string $destPath,
    string $title,
    string $author,
    string $categoryName,
    array $palette,
    string $boldFont,
    string $regularFont
) use ($wrapText): bool {
    $w = 400;
    $h = 600;
    $img = imagecreatetruecolor($w, $h);
    if ($img === false) {
        return false;
    }

    imagealphablending($img, true);

    [$topRgb, $botRgb, $accRgb] = $palette;

    // Vertical gradient background
    for ($y = 0; $y < $h; $y++) {
        $t = $y / ($h - 1);
        $r = (int) round($topRgb[0] + ($botRgb[0] - $topRgb[0]) * $t);
        $g = (int) round($topRgb[1] + ($botRgb[1] - $topRgb[1]) * $t);
        $b = (int) round($topRgb[2] + ($botRgb[2] - $topRgb[2]) * $t);
        $rowColor = imagecolorallocate($img, $r, $g, $b);
        imageline($img, 0, $y, $w - 1, $y, $rowColor);
    }

    $white = imagecolorallocate($img, 255, 255, 255);
    $softWhite = imagecolorallocate($img, 226, 232, 240);
    $accent = imagecolorallocate($img, $accRgb[0], $accRgb[1], $accRgb[2]);
    $spineShadow = imagecolorallocatealpha($img, 0, 0, 0, 96);
    $borderFade = imagecolorallocatealpha($img, $accRgb[0], $accRgb[1], $accRgb[2], 55);
    $iconFill = imagecolorallocatealpha($img, $accRgb[0], $accRgb[1], $accRgb[2], 75);

    // Left book-spine shading + decorative inset borders
    imagefilledrectangle($img, 0, 0, 20, $h - 1, $spineShadow);
    imagerectangle($img, 26, 22, $w - 22, $h - 22, $borderFade);
    imagerectangle($img, 32, 28, $w - 28, $h - 28, $borderFade);

    // Top category label centered
    $catText = strtoupper($categoryName);
    $catBox = imagettfbbox(11, 0, $boldFont, $catText);
    $catW = $catBox !== false ? (int) abs($catBox[2] - $catBox[0]) : 100;
    imagettftext($img, 11, 0, (int) (($w - $catW) / 2), 68, $accent, $boldFont, $catText);
    imageline($img, 145, 82, $w - 145, 82, $borderFade);

    // Title wrapping (shrink font slightly for long titles)
    $titleSize = mb_strlen($title, 'UTF-8') > 38 ? 20.0 : 25.0;
    $titleLines = $wrapText($title, $boldFont, $titleSize, 296, 6);
    $titleLineHeight = (int) round($titleSize * 1.45);
    $titleBlockHeight = count($titleLines) * $titleLineHeight;

    // Author wrapping
    $authorLines = $wrapText('by ' . $author, $regularFont, 13.5, 290, 2);
    $authorLineHeight = 22;
    $authorBlockHeight = count($authorLines) * $authorLineHeight;

    $totalContentHeight = $titleBlockHeight + 28 + $authorBlockHeight;
    $startY = (int) max(140, round((($h - 90) - $totalContentHeight) / 2) + 45);

    foreach ($titleLines as $idx => $line) {
        $box = imagettfbbox($titleSize, 0, $boldFont, $line);
        $lineW = $box !== false ? (int) abs($box[2] - $box[0]) : 200;
        $x = (int) round(($w - $lineW) / 2) + 4;
        $y = $startY + ($idx * $titleLineHeight);
        imagettftext($img, $titleSize, 0, $x, $y, $white, $boldFont, $line);
    }

    $dividerY = $startY + ($titleBlockHeight - (int) round($titleLineHeight * 0.35)) + 14;
    imageline($img, 150, $dividerY, $w - 150, $dividerY, $accent);

    $authorStartY = $dividerY + 28;
    foreach ($authorLines as $idx => $line) {
        $box = imagettfbbox(13.5, 0, $regularFont, $line);
        $lineW = $box !== false ? (int) abs($box[2] - $box[0]) : 160;
        $x = (int) round(($w - $lineW) / 2) + 4;
        $y = $authorStartY + ($idx * $authorLineHeight);
        imagettftext($img, 13.5, 0, $x, $y, $softWhite, $regularFont, $line);
    }

    // Bottom-left BookSwap mark
    imagettftext($img, 10, 0, 48, $h - 46, $accent, $boldFont, 'BOOKSWAP');

    // Decorative open-book icon drawn with GD primitives in bottom-right corner
    $bx = $w - 86;
    $by = $h - 70;
    imagefilledpolygon($img, [$bx, $by + 4, $bx + 18, $by, $bx + 18, $by + 24, $bx, $by + 28], $iconFill);
    imagefilledpolygon($img, [$bx + 20, $by, $bx + 38, $by + 4, $bx + 38, $by + 28, $bx + 20, $by + 24], $iconFill);
    imagepolygon($img, [$bx, $by + 4, $bx + 18, $by, $bx + 18, $by + 24, $bx, $by + 28], $accent);
    imagepolygon($img, [$bx + 20, $by, $bx + 38, $by + 4, $bx + 38, $by + 28, $bx + 20, $by + 24], $accent);
    imageline($img, $bx + 19, $by + 1, $bx + 19, $by + 24, $white);

    $written = imagejpeg($img, $destPath, 85);
    imagedestroy($img);

    if (!$written || !is_file($destPath)) {
        return false;
    }

    // Validate generated JPEG with getimagesize() (same check as Book::handleUpload)
    $info = @getimagesize($destPath);
    if ($info === false || ($info[2] ?? 0) !== IMAGETYPE_JPEG || ($info[0] ?? 0) !== $w || ($info[1] ?? 0) !== $h) {
        @unlink($destPath);
        return false;
    }

    return true;
};

$pdo = Database::pdo();
$rows = $pdo->query(
    "SELECT b.id, b.title, b.author, COALESCE(c.name, 'Other') AS category_name
     FROM books b
     LEFT JOIN categories c ON b.category_id = c.id
     WHERE b.image IS NULL
     ORDER BY b.id ASC"
)->fetchAll();

$updateStmt = $pdo->prepare('UPDATE books SET image = ? WHERE id = ? AND image IS NULL');
$generated = 0;

foreach ($rows as $book) {
    $bookId = (int) $book['id'];
    $categoryName = (string) $book['category_name'];
    $palette = $palettes[$categoryName] ?? $palettes['Other'];
    $filename = 'demo-cover-' . $bookId . '.jpg';
    $destPath = UPLOAD_DIR . DIRECTORY_SEPARATOR . $filename;

    $ok = $renderCover(
        $destPath,
        (string) $book['title'],
        (string) $book['author'],
        $categoryName,
        $palette,
        $boldFont,
        $regularFont
    );

    if ($ok) {
        $updateStmt->execute([$filename, $bookId]);
        $generated++;
    } else {
        fwrite(STDERR, "Warning: failed to generate valid cover for book #{$bookId}\n");
    }
}

echo "Done: {$generated} covers generated.\n";
