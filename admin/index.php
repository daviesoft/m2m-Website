<?php
/**
 * M² website – gallery manager.
 *
 * Lets Marc and Mark upload, reorder and remove gallery photos from a browser
 * (phone or computer). Writes to ../data/gallery.json and ../images/gallery/.
 *
 * SECURITY: this page has no login of its own. It MUST be protected by Apache
 * Basic Auth over HTTPS – see deploy/apache-m2-site.conf and README.md.
 */

declare(strict_types=1);

// Refuse to run if Apache hasn't authenticated the user (guards against a missing auth config).
if (empty($_SERVER['PHP_AUTH_USER']) && empty($_SERVER['REMOTE_USER'])) {
    http_response_code(403);
    exit('Admin is locked: password protection is not set up on the server. See README.md.');
}

const MAX_UPLOAD_BYTES = 25 * 1024 * 1024;   // 25 MB per photo before resizing
const MAX_WIDTH = 1800;                       // resized photos are at most this wide/tall
const JPEG_QUALITY = 82;
const CATEGORIES = ['Joinery', 'Building', 'Renovation', 'Outdoor'];

$root = dirname(__DIR__);
$dataFile = $root . '/data/gallery.json';
$imgDir = $root . '/images/gallery';
$imgUrlPrefix = 'images/gallery/';

session_set_cookie_params(['httponly' => true, 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Strict']);
session_start();
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function load_projects(string $file): array {
    if (!is_file($file)) return [];
    $d = json_decode((string)file_get_contents($file), true);
    return is_array($d['projects'] ?? null) ? $d['projects'] : [];
}

function save_projects(string $file, array $projects): void {
    $json = json_encode(['projects' => array_values($projects)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $tmp = $file . '.tmp';
    if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false || !rename($tmp, $file)) {
        throw new RuntimeException('Could not save the gallery list. Check file permissions (see README).');
    }
}

/** Load an uploaded image safely, fix phone rotation, shrink it, re-save as JPEG (also strips GPS/EXIF). */
function process_upload(array $f, string $imgDir): string {
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $msg = [UPLOAD_ERR_INI_SIZE => 'That photo is too big for the server settings.',
                UPLOAD_ERR_FORM_SIZE => 'That photo is too big.',
                UPLOAD_ERR_NO_FILE => 'Please choose a photo.'][$f['error'] ?? 0] ?? 'The upload failed – please try again.';
        throw new RuntimeException($msg);
    }
    if (!is_uploaded_file($f['tmp_name']) || $f['size'] > MAX_UPLOAD_BYTES) {
        throw new RuntimeException('That photo is too big (25 MB max).');
    }
    $info = @getimagesize($f['tmp_name']);
    $type = $info[2] ?? 0;
    $src = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($f['tmp_name']),
        IMAGETYPE_PNG  => @imagecreatefrompng($f['tmp_name']),
        IMAGETYPE_WEBP => @imagecreatefromwebp($f['tmp_name']),
        default => false,
    };
    if (!$src) {
        throw new RuntimeException('Please upload a JPEG, PNG or WebP photo. (iPhone HEIC photos: see the tip below.)');
    }

    // Rotate according to the phone's orientation tag
    if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($f['tmp_name']);
        $rot = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
        if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) { imagedestroy($src); $src = $r; } }
    }

    $w = imagesx($src); $h = imagesy($src);
    $scale = min(1, MAX_WIDTH / max($w, $h));
    $nw = (int)round($w * $scale); $nh = (int)round($h * $scale);
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // flatten any transparency
    imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imageinterlace($out, true);

    $name = date('Ymd') . '-' . bin2hex(random_bytes(6)) . '.jpg';
    if (!imagejpeg($out, $imgDir . '/' . $name, JPEG_QUALITY)) {
        throw new RuntimeException('Could not save the photo. Check folder permissions (see README).');
    }
    imagedestroy($src); imagedestroy($out);
    return $name;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Your session expired – please try again.');
        }
        $projects = load_projects($dataFile);
        $action = $_POST['action'] ?? '';
        $i = isset($_POST['i']) ? (int)$_POST['i'] : -1;

        if ($action === 'add') {
            $title = trim((string)($_POST['title'] ?? ''));
            if ($title === '') throw new RuntimeException('Please give the project a title.');
            $cat = in_array($_POST['category'] ?? '', CATEGORIES, true) ? $_POST['category'] : CATEGORIES[0];
            $name = process_upload($_FILES['photo'] ?? [], $imgDir);
            array_unshift($projects, [
                'image' => $imgUrlPrefix . $name,
                'title' => mb_substr($title, 0, 80),
                'category' => $cat,
                'location' => mb_substr(trim((string)($_POST['location'] ?? '')), 0, 60),
                'description' => mb_substr(trim((string)($_POST['description'] ?? '')), 0, 300),
            ]);
            save_projects($dataFile, $projects);
            $_SESSION['flash'] = ['ok', 'Photo added – it\'s now first in the gallery.'];
        } elseif ($action === 'edit' && isset($projects[$i])) {
            $projects[$i]['title'] = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 80) ?: $projects[$i]['title'];
            if (in_array($_POST['category'] ?? '', CATEGORIES, true)) $projects[$i]['category'] = $_POST['category'];
            $projects[$i]['location'] = mb_substr(trim((string)($_POST['location'] ?? '')), 0, 60);
            $projects[$i]['description'] = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 300);
            save_projects($dataFile, $projects);
            $_SESSION['flash'] = ['ok', 'Saved.'];
        } elseif (($action === 'up' || $action === 'down') && isset($projects[$i])) {
            $j = $action === 'up' ? $i - 1 : $i + 1;
            if (isset($projects[$j])) { [$projects[$i], $projects[$j]] = [$projects[$j], $projects[$i]]; }
            save_projects($dataFile, $projects);
        } elseif ($action === 'delete' && isset($projects[$i])) {
            $file = basename((string)$projects[$i]['image']);
            array_splice($projects, $i, 1);
            save_projects($dataFile, $projects);
            $path = $imgDir . '/' . $file;
            if ($file !== '' && is_file($path) && dirname(realpath($path)) === realpath($imgDir)) { @unlink($path); }
            $_SESSION['flash'] = ['ok', 'Photo removed.'];
        }
    } catch (Throwable $e) {
        $_SESSION['flash'] = ['err', $e->getMessage()];
    }
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'), true, 303);
    exit;
}

$projects = load_projects($dataFile);
$csrf = h($_SESSION['csrf']);
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Manage gallery – M² Website</title>
<link rel="icon" href="../images/icon.png">
<style>
  :root { --green:#5cd62c; --line:#2a2a2a; --muted:#a8a8a8; }
  * { box-sizing: border-box; }
  body { margin:0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background:#0b0b0b; color:#f2f2f2; line-height:1.5; }
  header { display:flex; justify-content:space-between; align-items:center; padding:14px 20px; border-bottom:1px solid var(--line); }
  header img { height:42px; }
  header a { color:var(--muted); }
  main { max-width:900px; margin:0 auto; padding:24px 18px 60px; }
  h1 { font-size:26px; margin:0 0 6px; } h2 { font-size:20px; margin:36px 0 12px; }
  .panel { background:#151515; border:1px solid var(--line); border-radius:12px; padding:20px; }
  label { display:block; font-size:14px; color:var(--muted); margin-bottom:12px; }
  input, select, textarea { width:100%; font:inherit; color:#f2f2f2; background:#0b0b0b; border:1px solid #3a3a3a; border-radius:8px; padding:11px 12px; margin-top:4px; }
  input[type=file] { padding:10px; }
  .row { display:grid; grid-template-columns:1fr 1fr; gap:12px; }
  button { font:inherit; cursor:pointer; border-radius:8px; border:1px solid #444; background:#1d1d1d; color:#f2f2f2; padding:9px 14px; }
  button.primary { background:var(--green); border-color:var(--green); color:#000; font-weight:700; padding:13px 22px; width:100%; font-size:17px; }
  button.danger { border-color:#7a2a2a; color:#ff8a8a; }
  .flash { padding:12px 16px; border-radius:8px; margin-bottom:18px; }
  .flash.ok { background:#16310d; border:1px solid var(--green); }
  .flash.err { background:#3a1414; border:1px solid #b33; }
  .item { display:grid; grid-template-columns:140px 1fr; gap:16px; padding:16px 0; border-top:1px solid var(--line); }
  .item img { width:140px; aspect-ratio:4/3; object-fit:cover; border-radius:8px; background:#222; }
  .item .tools { display:flex; gap:8px; flex-wrap:wrap; margin-top:4px; }
  .item form { margin:0; }
  details summary { cursor:pointer; color:var(--green); margin-top:6px; }
  .tip { color:var(--muted); font-size:14px; margin-top:12px; }
  .muted { color:var(--muted); }
  @media (max-width:600px) { .row { grid-template-columns:1fr; } .item { grid-template-columns:96px 1fr; } .item img { width:96px; } }
</style>
</head>
<body>
<header>
  <img src="../images/logo-header.svg" alt="M² LTD">
  <a href="../gallery.html" target="_blank">View gallery ↗</a>
</header>
<main>
  <h1>Manage gallery photos</h1>
  <p class="muted">Add a photo below. New photos appear first on the website straight away.</p>

  <?php if ($flash): ?>
    <div class="flash <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
  <?php endif; ?>

  <form class="panel" method="post" enctype="multipart/form-data" onsubmit="this.querySelector('.primary').textContent='Uploading…'">
    <input type="hidden" name="csrf" value="<?= $csrf ?>">
    <input type="hidden" name="action" value="add">
    <label>Photo <input type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/*" required></label>
    <div class="row">
      <label>Title <input name="title" maxlength="80" placeholder="e.g. Oak kitchen fit" required></label>
      <label>Category
        <select name="category"><?php foreach (CATEGORIES as $c): ?><option><?= h($c) ?></option><?php endforeach; ?></select>
      </label>
    </div>
    <label>Town / area (optional) <input name="location" maxlength="60" placeholder="e.g. Wigan"></label>
    <label>Short description (optional) <textarea name="description" rows="2" maxlength="300"></textarea></label>
    <button class="primary" type="submit">Add to gallery</button>
    <p class="tip">Photos are shrunk automatically and the hidden location data from phones is removed.
      On an iPhone, if a photo won't upload, choose it from the Photos library rather than Files.</p>
  </form>

  <h2>In the gallery (<?= count($projects) ?>)</h2>
  <?php if (!$projects): ?><p class="muted">No photos yet.</p><?php endif; ?>
  <?php foreach ($projects as $i => $p): ?>
    <div class="item">
      <img src="../<?= h($p['image'] ?? '') ?>" alt="">
      <div>
        <strong><?= h($p['title'] ?? '') ?></strong>
        <div class="muted"><?= h(implode(' · ', array_filter([$p['category'] ?? '', $p['location'] ?? '']))) ?></div>
        <div class="tools">
          <?php foreach ([['up', '↑ Move up', $i > 0], ['down', '↓ Move down', $i < count($projects) - 1]] as [$a, $label, $show]): if (!$show) continue; ?>
            <form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="<?= $a ?>"><input type="hidden" name="i" value="<?= $i ?>"><button><?= $label ?></button></form>
          <?php endforeach; ?>
          <form method="post" onsubmit="return confirm('Remove this photo from the website?')"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="i" value="<?= $i ?>"><button class="danger">Remove</button></form>
        </div>
        <details>
          <summary>Edit details</summary>
          <form method="post" style="margin-top:10px">
            <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="i" value="<?= $i ?>">
            <label>Title <input name="title" maxlength="80" value="<?= h($p['title'] ?? '') ?>"></label>
            <label>Category <select name="category"><?php foreach (CATEGORIES as $c): ?><option <?= ($p['category'] ?? '') === $c ? 'selected' : '' ?>><?= h($c) ?></option><?php endforeach; ?></select></label>
            <label>Town / area <input name="location" maxlength="60" value="<?= h($p['location'] ?? '') ?>"></label>
            <label>Description <textarea name="description" rows="2" maxlength="300"><?= h($p['description'] ?? '') ?></textarea></label>
            <button>Save changes</button>
          </form>
        </details>
      </div>
    </div>
  <?php endforeach; ?>
</main>
</body>
</html>
