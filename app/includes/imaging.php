<?php
/**
 * Product photo processing for the bulk uploader (pure PHP + GD, so it runs on
 * shared hosting):
 *
 *  - imaging_cutout_studio(): removes a plain white / light studio background by
 *    flood-filling from the photo's edges. Works for photos shot on a plain
 *    backdrop; it refuses busy backgrounds instead of guessing.
 *  - imaging_cutout_removebg(): AI background removal through the remove.bg API
 *    (optional; needs an API key saved in Bulk upload → settings). Works on any
 *    background.
 *  - imaging_compose_studio(): places a cut-out on the Beglet ivory studio
 *    background with a soft contact shadow (1000×1250, 4:5) — the same look as
 *    the catalogue photography.
 */

const IMAGING_OUT_W = 1000;
const IMAGING_OUT_H = 1250;

function imaging_load(string $path)
{
    $data = @file_get_contents($path);
    $im = $data !== false ? @imagecreatefromstring($data) : false;
    if (!$im) {
        return null;
    }
    if (!imageistruecolor($im)) {
        imagepalettetotruecolor($im);
    }
    imagealphablending($im, false);
    imagesavealpha($im, true);
    return $im;
}

function imaging_resize($im, int $maxSide)
{
    $w = imagesx($im);
    $h = imagesy($im);
    $scale = min(1, $maxSide / max($w, $h));
    if ($scale >= 1) {
        return $im;
    }
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $out = imagecreatetruecolor($nw, $nh);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    return $out;
}

/**
 * Remove a plain light background.
 * @return array{0:?GdImage,1:?string} [cut-out with alpha, error]
 */
function imaging_cutout_studio($src): array
{
    $im = imaging_resize($src, 1400);
    $w = imagesx($im);
    $h = imagesy($im);
    // Work on a small grid for the mask (fast in PHP), then scale the mask up.
    $mw = min(420, $w);
    $mh = max(1, (int) round($h * $mw / $w));
    $small = imagecreatetruecolor($mw, $mh);
    imagecopyresampled($small, $im, 0, 0, 0, 0, $mw, $mh, $w, $h);

    // Estimate the backdrop colour from the border.
    $border = [];
    for ($x = 0; $x < $mw; $x += 2) {
        $border[] = imagecolorat($small, $x, 0);
        $border[] = imagecolorat($small, $x, $mh - 1);
    }
    for ($y = 0; $y < $mh; $y += 2) {
        $border[] = imagecolorat($small, 0, $y);
        $border[] = imagecolorat($small, $mw - 1, $y);
    }
    $rs = $gs = $bs = [];
    foreach ($border as $c) {
        $rs[] = ($c >> 16) & 255;
        $gs[] = ($c >> 8) & 255;
        $bs[] = $c & 255;
    }
    sort($rs);
    sort($gs);
    sort($bs);
    $mid = (int) (count($rs) / 2);
    $bg = [$rs[$mid], $gs[$mid], $bs[$mid]];
    $spread = 0;
    foreach ($border as $c) {
        $spread += abs((($c >> 16) & 255) - $bg[0]) + abs((($c >> 8) & 255) - $bg[1]) + abs(($c & 255) - $bg[2]);
    }
    $spread /= max(1, count($border));
    if (array_sum($bg) / 3 < 170 || $spread > 45) {
        return [null, 'The background is not a plain light backdrop — use remove.bg (AI) for this photo, or keep it as is.'];
    }

    // Flood fill from every edge pixel through colours close to the backdrop.
    $tol = 34 + (int) min(30, $spread);
    $isBg = array_fill(0, $mw * $mh, 0);
    $queue = new SplQueue();
    $near = function (int $c) use ($bg, $tol): bool {
        return abs((($c >> 16) & 255) - $bg[0]) + abs((($c >> 8) & 255) - $bg[1]) + abs(($c & 255) - $bg[2]) <= $tol * 3 / 2;
    };
    $seed = function (int $x, int $y) use (&$isBg, $queue, $small, $near, $mw) {
        $i = $y * $mw + $x;
        if (!$isBg[$i] && $near(imagecolorat($small, $x, $y))) {
            $isBg[$i] = 1;
            $queue->enqueue($i);
        }
    };
    for ($x = 0; $x < $mw; $x++) {
        $seed($x, 0);
        $seed($x, $mh - 1);
    }
    for ($y = 0; $y < $mh; $y++) {
        $seed(0, $y);
        $seed($mw - 1, $y);
    }
    while (!$queue->isEmpty()) {
        $i = $queue->dequeue();
        $x = $i % $mw;
        $y = intdiv($i, $mw);
        if ($x > 0) { $seed($x - 1, $y); }
        if ($x < $mw - 1) { $seed($x + 1, $y); }
        if ($y > 0) { $seed($x, $y - 1); }
        if ($y < $mh - 1) { $seed($x, $y + 1); }
    }
    // Enclosed pockets of backdrop (e.g. inside a strap or handle): large regions
    // whose every pixel is very close to the backdrop colour are background too.
    $tight = $tol * 0.75;
    $veryNear = function (int $c) use ($bg, $tight): bool {
        return abs((($c >> 16) & 255) - $bg[0]) + abs((($c >> 8) & 255) - $bg[1]) + abs(($c & 255) - $bg[2]) <= $tight;
    };
    $seen = $isBg;
    $minPocket = max(40, (int) ($mw * $mh * 0.0015));
    for ($start = 0, $n = $mw * $mh; $start < $n; $start++) {
        if ($seen[$start] || !$veryNear(imagecolorat($small, $start % $mw, intdiv($start, $mw)))) {
            continue;
        }
        $region = [$start];
        $seen[$start] = 1;
        for ($k = 0; $k < count($region); $k++) {
            $i = $region[$k];
            $x = $i % $mw;
            $y = intdiv($i, $mw);
            foreach ([[$x - 1, $y], [$x + 1, $y], [$x, $y - 1], [$x, $y + 1]] as [$nx, $ny]) {
                if ($nx < 0 || $ny < 0 || $nx >= $mw || $ny >= $mh) {
                    continue;
                }
                $j = $ny * $mw + $nx;
                if (!$seen[$j] && $veryNear(imagecolorat($small, $nx, $ny))) {
                    $seen[$j] = 1;
                    $region[] = $j;
                }
            }
        }
        if (count($region) >= $minPocket) {
            foreach ($region as $i) {
                $isBg[$i] = 1;
            }
        }
    }
    // Trim the light glow many studio edits leave around the product: peel up to
    // three rings of light edge pixels; darker product edges are never touched.
    for ($ring = 0; $ring < 3; $ring++) {
        $eroded = $isBg;
        for ($y = 1; $y < $mh - 1; $y++) {
            for ($x = 1; $x < $mw - 1; $x++) {
                $i = $y * $mw + $x;
                if (!$isBg[$i] && ($isBg[$i - 1] || $isBg[$i + 1] || $isBg[$i - $mw] || $isBg[$i + $mw])) {
                    $c = imagecolorat($small, $x, $y);
                    $r = ($c >> 16) & 255; $g = ($c >> 8) & 255; $b = $c & 255;
                    // light and nearly colourless = glow, not product
                    if (($r + $g + $b) / 3 > 185 && max($r, $g, $b) - min($r, $g, $b) < 28) {
                        $eroded[$i] = 1;
                    }
                }
            }
        }
        $isBg = $eroded;
    }
    $fg = $mw * $mh - array_sum($isBg);
    if ($fg < $mw * $mh * 0.03) {
        return [null, 'No product could be separated from the background.'];
    }

    // Mask image (white = product), slightly eroded, then upscaled for soft edges.
    $mask = imagecreatetruecolor($mw, $mh);
    $white = imagecolorallocate($mask, 255, 255, 255);
    for ($y = 0; $y < $mh; $y++) {
        for ($x = 0; $x < $mw; $x++) {
            if (!$isBg[$y * $mw + $x]) {
                imagesetpixel($mask, $x, $y, $white);
            }
        }
    }
    imagefilter($mask, IMG_FILTER_GAUSSIAN_BLUR);
    $big = imagecreatetruecolor($w, $h);
    imagecopyresampled($big, $mask, 0, 0, 0, 0, $w, $h, $mw, $mh);
    imagedestroy($mask);
    imagedestroy($small);

    // Apply mask as alpha, cropping to the product's bounding box.
    $minx = $w; $miny = $h; $maxx = 0; $maxy = 0;
    for ($y = 0; $y < $h; $y += 2) {
        for ($x = 0; $x < $w; $x += 2) {
            if ((imagecolorat($big, $x, $y) & 255) > 100) {
                $minx = min($minx, $x); $maxx = max($maxx, $x); $miny = min($miny, $y); $maxy = max($maxy, $y);
            }
        }
    }
    $cw = $maxx - $minx + 1;
    $ch = $maxy - $miny + 1;
    $cut = imagecreatetruecolor($cw, $ch);
    imagealphablending($cut, false);
    imagesavealpha($cut, true);
    for ($y = 0; $y < $ch; $y++) {
        for ($x = 0; $x < $cw; $x++) {
            $m = imagecolorat($big, $x + $minx, $y + $miny) & 255;
            // Sharpen the soft mask edge a little.
            $a = $m <= 150 ? 0 : ($m >= 225 ? 255 : (int) (($m - 150) * 255 / 75));
            // Transparent pixels get the backdrop tone so scaling never bleeds white into edges.
            $c = $a === 0 ? 0xEDE6D9 : imagecolorat($im, $x + $minx, $y + $miny);
            imagesetpixel($cut, $x, $y, ((127 - ($a >> 1)) << 24) | ($c & 0xFFFFFF));
        }
    }
    imagedestroy($big);
    return [$cut, null];
}

/**
 * AI background removal through the remove.bg API.
 * @return array{0:?GdImage,1:?string}
 */
function imaging_cutout_removebg(string $path, string $apiKey): array
{
    if ($apiKey === '') {
        return [null, 'No remove.bg API key is saved.'];
    }
    $ch = curl_init('https://api.remove.bg/v1.0/removebg');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => ['X-Api-Key: ' . $apiKey],
        CURLOPT_POSTFIELDS => ['image_file' => new CURLFile($path), 'size' => 'auto', 'format' => 'png'],
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($code !== 200 || !$body) {
        $msg = json_decode((string) $body, true)['errors'][0]['title'] ?? ($err ?: 'HTTP ' . $code);
        return [null, 'remove.bg: ' . $msg];
    }
    $im = @imagecreatefromstring($body);
    if (!$im) {
        return [null, 'remove.bg returned an unreadable image.'];
    }
    imagealphablending($im, false);
    imagesavealpha($im, true);
    $im = imaging_trim_alpha($im);
    for ($y = 0, $h = imagesy($im); $y < $h; $y++) {
        for ($x = 0, $w = imagesx($im); $x < $w; $x++) {
            if ((imagecolorat($im, $x, $y) >> 24) === 127) {
                imagesetpixel($im, $x, $y, (127 << 24) | 0xEDE6D9);
            }
        }
    }
    return [$im, null];
}

function imaging_trim_alpha($im)
{
    $w = imagesx($im);
    $h = imagesy($im);
    $minx = $w; $miny = $h; $maxx = 0; $maxy = 0;
    for ($y = 0; $y < $h; $y += 2) {
        for ($x = 0; $x < $w; $x += 2) {
            if (((imagecolorat($im, $x, $y) >> 24) & 0x7F) < 120) {
                $minx = min($minx, $x); $maxx = max($maxx, $x); $miny = min($miny, $y); $maxy = max($maxy, $y);
            }
        }
    }
    if ($maxx <= $minx || $maxy <= $miny) {
        return $im;
    }
    $out = imagecreatetruecolor($maxx - $minx + 2, $maxy - $miny + 2);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagecopy($out, $im, 0, 0, $minx, $miny, $maxx - $minx + 2, $maxy - $miny + 2);
    return $out;
}

/** Ivory studio backdrop with a soft light pool (matches the catalogue images). */
function imaging_backdrop(int $w, int $h)
{
    $im = imagecreatetruecolor($w, $h);
    $top = [250, 248, 243];
    $bottom = [232, 222, 204];
    for ($y = 0; $y < $h; $y++) {
        $t = $y / $h;
        imageline($im, 0, $y, $w, $y, imagecolorallocate($im, (int) ($top[0] + ($bottom[0] - $top[0]) * $t), (int) ($top[1] + ($bottom[1] - $top[1]) * $t), (int) ($top[2] + ($bottom[2] - $top[2]) * $t)));
    }
    imagealphablending($im, true);
    for ($i = 30; $i > 0; $i--) {
        $r = $i / 30;
        imagefilledellipse($im, (int) ($w * 0.55), (int) ($h * 0.38), (int) ($w * 1.5 * $r), (int) ($h * 1.3 * $r), imagecolorallocatealpha($im, 255, 253, 248, (int) (127 - (1 - $r) * 14)));
    }
    return $im;
}

/** Place a cut-out (with alpha) on the studio backdrop with a contact shadow. */
function imaging_compose_studio($cut, int $W = IMAGING_OUT_W, int $H = IMAGING_OUT_H)
{
    $canvas = imaging_backdrop($W, $H);
    $cw = imagesx($cut);
    $ch = imagesy($cut);
    $wide = $cw > $ch;
    $scale = min($W * ($wide ? 0.86 : 0.72) / $cw, $H * ($wide ? 0.62 : 0.72) / $ch);
    $tw = max(1, (int) ($cw * $scale));
    $th = max(1, (int) ($ch * $scale));
    $x = (int) (($W - $tw) / 2);
    $y = (int) (($H - $th) / 2);

    // Shadow: shrink the alpha silhouette, blur it, enlarge it again.
    $sw = max(4, (int) ($tw / 6));
    $sh = max(4, (int) ($th / 6));
    $pad = 12;
    $sil = imagecreatetruecolor($sw + $pad * 2, $sh + $pad * 2);
    imagefill($sil, 0, 0, imagecolorallocate($sil, 255, 255, 255));
    $tmp = imagecreatetruecolor($sw, $sh);
    imagealphablending($tmp, false);
    imagesavealpha($tmp, true);
    imagecopyresampled($tmp, $cut, 0, 0, 0, 0, $sw, $sh, $cw, $ch);
    for ($yy = 0; $yy < $sh; $yy++) {
        for ($xx = 0; $xx < $sw; $xx++) {
            $a = (imagecolorat($tmp, $xx, $yy) >> 24) & 0x7F;
            $v = (int) (255 - (127 - $a) * 2 * 0.3);
            imagesetpixel($sil, $xx + $pad, $yy + $pad, ($v << 16) | ($v << 8) | $v);
        }
    }
    for ($k = 0; $k < 10; $k++) {
        imagefilter($sil, IMG_FILTER_GAUSSIAN_BLUR);
    }
    $shadow = imagecreatetruecolor($tw + $pad * 12, $th + $pad * 12);
    imagecopyresampled($shadow, $sil, 0, 0, 0, 0, $tw + $pad * 12, $th + $pad * 12, $sw + $pad * 2, $sh + $pad * 2);
    $off = (int) (max($tw, $th) * 0.012);
    // Multiply the shadow onto the backdrop.
    $sx0 = $x - $pad * 6 + (int) ($off / 2);
    $sy0 = $y - $pad * 6 + $off;
    for ($yy = 0, $shH = imagesy($shadow); $yy < $shH; $yy++) {
        $cy = $sy0 + $yy;
        if ($cy < 0 || $cy >= $H) {
            continue;
        }
        for ($xx = 0, $shW = imagesx($shadow); $xx < $shW; $xx++) {
            $cx = $sx0 + $xx;
            if ($cx < 0 || $cx >= $W) {
                continue;
            }
            $s = imagecolorat($shadow, $xx, $yy) & 255;
            if ($s > 250) {
                continue;
            }
            $c = imagecolorat($canvas, $cx, $cy);
            $f = $s / 255;
            imagesetpixel($canvas, $cx, $cy, ((int) ((($c >> 16) & 255) * $f) << 16) | ((int) ((($c >> 8) & 255) * $f) << 8) | (int) (($c & 255) * $f));
        }
    }
    imagealphablending($canvas, true);
    imagecopyresampled($canvas, $cut, $x, $y, 0, 0, $tw, $th, $cw, $ch);
    imagedestroy($tmp);
    imagedestroy($sil);
    imagedestroy($shadow);
    return $canvas;
}

/** Save a GD image as a JPEG under uploads/<folder>/YYYY/MM; returns the relative path. */
function imaging_save_upload($im, string $folder): ?string
{
    $relDir = 'uploads/' . $folder . '/' . date('Y/m');
    $absDir = ROOT_PATH . '/' . $relDir;
    if (!is_dir($absDir) && !mkdir($absDir, 0755, true)) {
        return null;
    }
    $name = date('His') . '-' . bin2hex(random_bytes(8)) . '.jpg';
    imageinterlace($im, true);
    if (!imagejpeg($im, $absDir . '/' . $name, 84)) {
        return null;
    }
    return $relDir . '/' . $name;
}

/** Pretty product name from a file or folder name: "sunflower_clutch-2.jpg" → "Sunflower Clutch". */
function imaging_name_from_file(string $name): string
{
    $name = preg_replace('/\.[a-z0-9]{3,4}$/i', '', $name);
    $name = preg_replace('/[-_ ]+\d{1,2}$/', '', $name);            // trailing -1, _02 …
    $name = preg_replace('/^(IMG|DSC|PXL|DCIM|PHOTO)[-_]?\d+([-_]\d+)*/i', '', $name);
    $name = trim(preg_replace('/[-_.]+/', ' ', $name));
    $name = preg_replace('/\b(studio|final|edit(ed)?|copy)\b/i', '', $name);
    $name = trim(preg_replace('/\s+/', ' ', $name));
    return $name === '' ? '' : mb_convert_case($name, MB_CASE_TITLE, 'UTF-8');
}
