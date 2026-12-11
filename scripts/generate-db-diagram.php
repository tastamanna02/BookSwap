<?php
/**
 * Programmatic ER Diagram Generator (PHP + GD)
 *
 * Parses CREATE TABLE and FOREIGN KEY statements from sql/schema.sql
 * and renders a high-resolution ER diagram to docs/db-diagram.png.
 *
 * Usage: php -d extension=gd scripts/generate-db-diagram.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

$root = dirname(__DIR__);
$schemaPath = $root . DIRECTORY_SEPARATOR . 'sql' . DIRECTORY_SEPARATOR . 'schema.sql';
$outPath = $root . DIRECTORY_SEPARATOR . 'docs' . DIRECTORY_SEPARATOR . 'db-diagram.png';
$fontRegular = $root . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'DroidSans.ttf';
$fontBold = $root . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'fonts' . DIRECTORY_SEPARATOR . 'DroidSans-Bold.ttf';

if (!extension_loaded('gd')) {
    fwrite(STDERR, "GD extension is required. Run with: php -d extension=gd scripts/generate-db-diagram.php\n");
    exit(1);
}
if (!is_file($schemaPath)) {
    fwrite(STDERR, "Schema not found: $schemaPath\n");
    exit(1);
}
if (!is_file($fontRegular) || !is_file($fontBold)) {
    fwrite(STDERR, "Fonts not found in assets/fonts/\n");
    exit(1);
}

$sql = file_get_contents($schemaPath);
if ($sql === false) {
    fwrite(STDERR, "Failed to read schema.sql\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// 1. Parse CREATE TABLE blocks, columns, PKs, and FOREIGN KEYs from schema.sql
// ---------------------------------------------------------------------------
$tables = [];
$relations = [];

if (preg_match_all('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?(\w+)`?\s*\((.*?)\)\s*ENGINE=/is', $sql, $matches, PREG_SET_ORDER)) {
    foreach ($matches as $m) {
        $tableName = $m[1];
        $body = $m[2];

        $columns = [];
        $pkCols = [];
        $fkCols = [];

        $lines = preg_split('/\r?\n/', $body);
        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '--')) {
                continue;
            }
            $lineNoComma = rtrim($line, ',');

            // Table-level PRIMARY KEY (col1, col2)
            if (preg_match('/^PRIMARY\s+KEY\s*\(([^)]+)\)/i', $lineNoComma, $pkMatch)) {
                foreach (explode(',', $pkMatch[1]) as $c) {
                    $pkCols[] = trim($c, " \t`");
                }
                continue;
            }

            // Foreign key constraint
            if (preg_match('/FOREIGN\s+KEY\s*\(`?(\w+)`?\)\s+REFERENCES\s+`?(\w+)`?\s*\(`?(\w+)`?\)/i', $lineNoComma, $fkMatch)) {
                $fkCols[] = $fkMatch[1];
                $relations[] = [
                    'from_table' => $tableName,
                    'from_col'   => $fkMatch[1],
                    'to_table'   => $fkMatch[2],
                    'to_col'     => $fkMatch[3],
                ];
                continue;
            }

            // Skip indexes, unique keys, constraint headers, and ON DELETE/UPDATE clauses
            if (preg_match('/^(INDEX|KEY|UNIQUE|CONSTRAINT|ON\s+DELETE|ON\s+UPDATE)\b/i', $lineNoComma)) {
                continue;
            }

            // Column definition
            if (preg_match('/^`?(\w+)`?\s+([A-Z]+(?:\([^)]*\))?)(.*)$/i', $lineNoComma, $colMatch)) {
                $colName = $colMatch[1];
                $colType = strtoupper(preg_replace('/\s+/', '', $colMatch[2]));
                $rest = $colMatch[3];
                if (strlen($colType) > 18) {
                    $colType = substr($colType, 0, 15) . '...';
                }
                $isPk = stripos($rest, 'PRIMARY KEY') !== false;
                if ($isPk) {
                    $pkCols[] = $colName;
                }
                $columns[] = [
                    'name' => $colName,
                    'type' => $colType,
                    'pk'   => $isPk,
                    'fk'   => false,
                ];
            }
        }

        // Apply table-level PK and FK flags
        foreach ($columns as &$col) {
            if (in_array($col['name'], $pkCols, true)) {
                $col['pk'] = true;
            }
            if (in_array($col['name'], $fkCols, true)) {
                $col['fk'] = true;
            }
        }
        unset($col);

        $tables[$tableName] = [
            'name'    => $tableName,
            'columns' => $columns,
        ];
    }
}

if (empty($tables)) {
    fwrite(STDERR, "No tables parsed from schema.sql\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// 2. Grid layout for the 15 tables (4 columns x 4 rows, last cell = Legend)
// ---------------------------------------------------------------------------
$gridOrder = [
    ['categories',    'users',          'books',          'book_images'],
    ['saved_books',   'notifications',  'ai_usage',       'ai_cache'],
    ['swap_requests', 'swap_messages',  'offers',         'offer_messages'],
    ['reviews',       'wishlist',       'orders',         null],
];

$colWidth = 480;
$colGap = 150;
$rowGap = 120;
$marginX = 90;
$marginTop = 140;
$marginBottom = 80;
$headerH = 44;
$lineH = 26;
$boxPadBottom = 14;

// Compute height of each table box
$boxHeights = [];
foreach ($tables as $name => $t) {
    $boxHeights[$name] = $headerH + count($t['columns']) * $lineH + $boxPadBottom;
}

// Compute max height per row
$rowHeights = [];
$rowY = [];
$currY = $marginTop;
foreach ($gridOrder as $rIdx => $row) {
    $maxH = 220;
    foreach ($row as $tName) {
        if ($tName !== null && isset($boxHeights[$tName])) {
            $maxH = max($maxH, $boxHeights[$tName]);
        }
    }
    $rowHeights[$rIdx] = $maxH;
    $rowY[$rIdx] = $currY;
    $currY += $maxH + $rowGap;
}

$imgW = $marginX * 2 + 4 * $colWidth + 3 * $colGap;
$imgH = $currY - $rowGap + $marginBottom;

// Store bounding boxes for each table
$boxes = [];
foreach ($gridOrder as $rIdx => $row) {
    foreach ($row as $cIdx => $tName) {
        if ($tName === null || !isset($tables[$tName])) {
            continue;
        }
        $x = $marginX + $cIdx * ($colWidth + $colGap);
        $y = $rowY[$rIdx];
        $w = $colWidth;
        $h = $boxHeights[$tName];
        $boxes[$tName] = [
            'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h,
            'cx' => (int) ($x + $w / 2),
            'cy' => (int) ($y + $h / 2),
            'row' => $rIdx, 'col' => $cIdx,
        ];
    }
}

// ---------------------------------------------------------------------------
// 3. Render Canvas, Title, FK Connectors, Table Cards, and Legend
// ---------------------------------------------------------------------------
$img = imagecreatetruecolor($imgW, $imgH);
imageantialias($img, true);

$bg       = imagecolorallocate($img, 248, 246, 241); // warm off-white
$cardBg   = imagecolorallocate($img, 255, 255, 255);
$cardBdr  = imagecolorallocate($img, 205, 196, 182);
$hdrBg    = imagecolorallocate($img, 42, 34, 27);    // deep literary brown
$hdrAccent= imagecolorallocate($img, 58, 87, 66);    // book-cloth green
$txtDark  = imagecolorallocate($img, 33, 29, 24);
$txtMuted = imagecolorallocate($img, 115, 105, 92);
$txtWhite = imagecolorallocate($img, 255, 255, 255);
$pkColor  = imagecolorallocate($img, 180, 118, 18);  // amber/brass
$fkColor  = imagecolorallocate($img, 45, 108, 78);   // green
$rowAlt   = imagecolorallocate($img, 250, 248, 244);

// Palette for FK lines by target table
$relPalette = [
    'users'         => imagecolorallocate($img, 185, 115, 25),
    'books'         => imagecolorallocate($img, 45, 110, 155),
    'categories'    => imagecolorallocate($img, 58, 125, 82),
    'swap_requests' => imagecolorallocate($img, 145, 75, 145),
    'offers'        => imagecolorallocate($img, 190, 75, 70),
    'wishlist'      => imagecolorallocate($img, 95, 95, 165),
];
$defaultLineColor = imagecolorallocate($img, 120, 120, 120);

imagefilledrectangle($img, 0, 0, $imgW, $imgH, $bg);

// Title & Subtitle
imagettftext($img, 24, 0, $marginX, 58, $txtDark, $fontBold, 'BookSwap — Database ER Diagram');
imagettftext(
    $img,
    13,
    0,
    $marginX,
    88,
    $txtMuted,
    $fontRegular,
    sprintf('Generated from sql/schema.sql (%d tables, %d foreign-key relationships)', count($tables), count($relations))
);

// Helper: draw thick line & arrowhead
$drawArrowHead = static function ($im, int $x1, int $y1, int $x2, int $y2, int $color): void {
    $angle = atan2($y2 - $y1, $x2 - $x1);
    $len = 11;
    $spread = 0.42;
    $p1x = (int) round($x2 - $len * cos($angle - $spread));
    $p1y = (int) round($y2 - $len * sin($angle - $spread));
    $p2x = (int) round($x2 - $len * cos($angle + $spread));
    $p2y = (int) round($y2 - $len * sin($angle + $spread));
    imagefilledpolygon($im, [$x2, $y2, $p1x, $p1y, $p2x, $p2y], $color);
};

// Draw FK relationship lines BEFORE table boxes so boxes cleanly sit on top
imagesetthickness($img, 2);
foreach ($relations as $idx => $rel) {
    $from = $boxes[$rel['from_table']] ?? null;
    $to   = $boxes[$rel['to_table']] ?? null;
    if ($from === null || $to === null) {
        continue;
    }

    $color = $relPalette[$rel['to_table']] ?? $defaultLineColor;
    $offset = (($idx % 7) - 3) * 10;

    // Exit from top/bottom/side depending on relative grid position
    if ($from['row'] === $to['row']) {
        // Same row: connect via horizontal gutter or bottom arc
        if ($from['col'] > $to['col']) {
            $sx = $from['x'];
            $sy = $from['cy'] + $offset;
            $tx = $to['x'] + $to['w'];
            $ty = $to['cy'] + $offset;
        } else {
            $sx = $from['x'] + $from['w'];
            $sy = $from['cy'] + $offset;
            $tx = $to['x'];
            $ty = $to['cy'] + $offset;
        }
        if (abs($from['col'] - $to['col']) === 1) {
            $mx = (int) (($sx + $tx) / 2);
            imageline($img, $sx, $sy, $mx, $sy, $color);
            imageline($img, $mx, $sy, $mx, $ty, $color);
            imageline($img, $mx, $ty, $tx, $ty, $color);
            $drawArrowHead($img, $mx, $ty, $tx, $ty, $color);
        } else {
            // Route above row
            $laneY = $from['y'] - 28 - abs($offset);
            imageline($img, $from['cx'] + $offset, $from['y'], $from['cx'] + $offset, $laneY, $color);
            imageline($img, $from['cx'] + $offset, $laneY, $to['cx'] + $offset, $laneY, $color);
            imageline($img, $to['cx'] + $offset, $laneY, $to['cx'] + $offset, $to['y'], $color);
            $drawArrowHead($img, $to['cx'] + $offset, $laneY, $to['cx'] + $offset, $to['y'], $color);
        }
    } else {
        // Different rows: route through vertical gutter between columns
        $sx = ($to['cx'] >= $from['cx']) ? ($from['x'] + $from['w']) : $from['x'];
        $sy = $from['y'] + 60 + (($idx % 5) * 14);
        $tx = ($from['cx'] >= $to['cx']) ? ($to['x'] + $to['w']) : $to['x'];
        $ty = $to['y'] + 60 + (($idx % 5) * 14);

        // Pick a gutter X between source and target
        if ($from['col'] === $to['col']) {
            $gutterX = $from['x'] - 38 - ($idx % 4) * 12;
            $sx = $from['x'];
            $tx = $to['x'];
        } else {
            $minCol = min($from['col'], $to['col']);
            $gutterX = $marginX + ($minCol + 1) * $colWidth + (int) ($colGap / 2) + $offset;
        }

        imageline($img, $sx, $sy, $gutterX, $sy, $color);
        imageline($img, $gutterX, $sy, $gutterX, $ty, $color);
        imageline($img, $gutterX, $ty, $tx, $ty, $color);
        $drawArrowHead($img, $gutterX, $ty, $tx, $ty, $color);
    }
}
imagesetthickness($img, 1);

// Draw Table Cards
foreach ($boxes as $tName => $b) {
    $t = $tables[$tName];
    $x = $b['x'];
    $y = $b['y'];
    $w = $b['w'];
    $h = $b['h'];

    // Card background + border
    imagefilledrectangle($img, $x, $y, $x + $w, $y + $h, $cardBg);
    imagerectangle($img, $x, $y, $x + $w, $y + $h, $cardBdr);

    // Header
    $thisHdr = in_array($tName, ['users', 'books', 'categories'], true) ? $hdrAccent : $hdrBg;
    imagefilledrectangle($img, $x, $y, $x + $w, $y + $headerH, $thisHdr);
    imagettftext($img, 14, 0, $x + 14, $y + 29, $txtWhite, $fontBold, $tName);

    // Columns
    $cy = $y + $headerH;
    foreach ($t['columns'] as $cIdx => $col) {
        if ($cIdx % 2 === 1) {
            imagefilledrectangle($img, $x + 1, $cy, $x + $w - 1, $cy + $lineH, $rowAlt);
        }

        $badge = '';
        $badgeColor = $txtMuted;
        if ($col['pk'] && $col['fk']) {
            $badge = 'PK/FK';
            $badgeColor = $pkColor;
        } elseif ($col['pk']) {
            $badge = 'PK';
            $badgeColor = $pkColor;
        } elseif ($col['fk']) {
            $badge = 'FK';
            $badgeColor = $fkColor;
        }

        if ($badge !== '') {
            imagettftext($img, 10, 0, $x + 12, $cy + 18, $badgeColor, $fontBold, $badge);
        }

        $nameFont = ($col['pk'] || $col['fk']) ? $fontBold : $fontRegular;
        imagettftext($img, 11, 0, $x + 68, $cy + 18, $txtDark, $nameFont, $col['name']);
        imagettftext($img, 10, 0, $x + $w - 155, $cy + 18, $txtMuted, $fontRegular, $col['type']);

        $cy += $lineH;
    }
}

// Draw Legend in bottom-right cell (row 3, col 3)
$legX = $marginX + 3 * ($colWidth + $colGap);
$legY = $rowY[3];
$legW = $colWidth;
$legH = 260;
imagefilledrectangle($img, $legX, $legY, $legX + $legW, $legY + $legH, $cardBg);
imagerectangle($img, $legX, $legY, $legX + $legW, $legY + $legH, $cardBdr);
imagefilledrectangle($img, $legX, $legY, $legX + $legW, $legY + $headerH, $hdrBg);
imagettftext($img, 14, 0, $legX + 14, $legY + 29, $txtWhite, $fontBold, 'Legend & Relationships');

$legendItems = [
    ['PK  = Primary Key', $pkColor],
    ['FK  = Foreign Key (arrow points to referenced table)', $fkColor],
    ['Orange lines -> users(id)', $relPalette['users']],
    ['Blue lines   -> books(id)', $relPalette['books']],
    ['Green lines  -> categories(id)', $relPalette['categories']],
    ['Purple lines -> swap_requests(id)', $relPalette['swap_requests']],
    ['Red lines    -> offers(id)', $relPalette['offers']],
    ['Indigo lines -> wishlist(id)', $relPalette['wishlist']],
];
$ly = $legY + $headerH + 26;
foreach ($legendItems as [$label, $col]) {
    imagefilledrectangle($img, $legX + 16, $ly - 10, $legX + 28, $ly + 2, $col);
    imagettftext($img, 11, 0, $legX + 38, $ly, $txtDark, $fontRegular, $label);
    $ly += 25;
}

if (!imagepng($img, $outPath)) {
    fwrite(STDERR, "Failed to write $outPath\n");
    exit(1);
}
imagedestroy($img);

$info = @getimagesize($outPath);
echo sprintf(
    "Generated %s (%dx%d, %d tables, %d FK edges)\n",
    'docs/db-diagram.png',
    $info[0] ?? 0,
    $info[1] ?? 0,
    count($tables),
    count($relations)
);
