<?php
// Generates PWA icons into public/icons using GD only.
function renderIcon(int $size, bool $maskable, string $out): void
{
    $img = beginIcon($size, $maskable);
    imagepng($img, $out);
    imagedestroy($img);
    echo "wrote $out\n";
}

function beginIcon(int $size, bool $maskable)
{
    $im = imagecreatetruecolor($size, $size);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));

    $scale = $size / 512;
    $navy = imagecolorallocate($im, 15, 23, 42);
    if ($maskable) {
        imagefilledrectangle($im, 0, 0, $size - 1, $size - 1, $navy);
    } else {
        $r = (int) round(110 * $scale);
        imagefilledrectangle($im, $r, 0, $size - $r - 1, $size - 1, $navy);
        imagefilledrectangle($im, 0, $r, $size - 1, $size - $r - 1, $navy);
        imagefilledarc($im, $r, $r, $r * 2, $r * 2, 180, 270, $navy, IMG_ARC_PIE);
        imagefilledarc($im, $size - $r - 1, $r, $r * 2, $r * 2, 270, 360, $navy, IMG_ARC_PIE);
        imagefilledarc($im, $r, $size - $r - 1, $r * 2, $r * 2, 90, 180, $navy, IMG_ARC_PIE);
        imagefilledarc($im, $size - $r - 1, $size - $r - 1, $r * 2, $r * 2, 0, 90, $navy, IMG_ARC_PIE);
    }

    $pad = $maskable ? 0.17 : 0.10;
    $span = 1 - 2 * $pad;
    $X = fn(float $f) => (int) round(($pad + $span * $f) * $size);
    $Y = fn(float $f) => (int) round(($pad + $span * $f) * $size);

    $slate = imagecolorallocate($im, 51, 65, 85);
    $pts = [[0.24, 0.72], [0.46, 0.38], [0.70, 0.60], [0.80, 0.26]];
    $dash = max(2, (int) round(13 * $scale));
    $gap = max(2, (int) round(9 * $scale));
    $thick = max(1, (int) round(6 * $scale));
    for ($i = 0; $i < count($pts) - 1; $i++) {
        $ax = $X($pts[$i][0]); $ay = $Y($pts[$i][1]);
        $bx = $X($pts[$i + 1][0]); $by = $Y($pts[$i + 1][1]);
        $len = hypot($bx - $ax, $by - $ay);
        if ($len < 1) continue;
        for ($d = 0.0; $d < $len; $d += $dash + $gap) {
            $upto = min((float) $dash, $len - $d);
            for ($t = 0.0; $t <= $upto; $t += 1.0) {
                $cx = (int) round($ax + ($bx - $ax) * ($d + $t) / $len);
                $cy = (int) round($ay + ($by - $ay) * ($d + $t) / $len);
                imagefilledellipse($im, $cx, $cy, $thick * 2, $thick * 2, $slate);
            }
        }
    }

    $pins = [[0.24, 0.72, [37, 99, 235]], [0.70, 0.60, [34, 197, 94]], [0.80, 0.26, [249, 115, 22]]];
    $rad = (int) round(48 * $scale);
    $ring = (int) round(7 * $scale);
    $white = imagecolorallocate($im, 226, 232, 240);
    foreach ($pins as $p) {
        $cx = $X($p[0]); $cy = $Y($p[1]);
        imagefilledellipse($im, $cx, $cy, ($rad + $ring) * 2, ($rad + $ring) * 2, $white);
        imagefilledellipse($im, $cx, $cy, $rad * 2, $rad * 2, imagecolorallocate($im, $p[2][0], $p[2][1], $p[2][2]));
    }
    return $im;
}

$dir = '/home/classic/projects/gmap/public/icons';
renderIcon(512, false, "$dir/icon-512.png");
renderIcon(192, false, "$dir/icon-192.png");
renderIcon(512, true, "$dir/maskable-512.png");
renderIcon(192, true, "$dir/maskable-192.png");
renderIcon(180, false, "$dir/apple-touch-icon.png");
