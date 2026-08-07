<?php
// DEV Water Technologies - Project Gallery photo uploader.
// Requires an admin login session (see login.php / install.php).
require __DIR__ . '/config.php';
require_admin();

$GALLERY_DIR = __DIR__ . '/images/gallery/';
$GALLERY_JS  = __DIR__ . '/js/gallery-data.js';
$MAX_SIZE    = 8 * 1024 * 1024; // 8 MB
$ALLOWED     = array('image/jpeg', 'image/png', 'image/webp', 'image/gif');

header('Content-Type: application/json; charset=utf-8');

function fail($msg) {
    echo json_encode(array('ok' => false, 'error' => $msg));
    exit;
}

function loadGallery() {
    $file = __DIR__ . '/js/gallery-data.js';
    if (is_file($file)) {
        $content = file_get_contents($file);
        $start = strpos($content, '[');
        $end   = strrpos($content, ']');
        if ($start !== false && $end !== false && $end > $start) {
            $json = substr($content, $start, $end - $start + 1);
            $data = json_decode($json, true);
            if (is_array($data)) return $data;
        }
    }
    return array();
}

function saveGallery($data) {
    $js = "window.GALLERY_ITEMS = " . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . ";\n";
    file_put_contents(__DIR__ . '/js/gallery-data.js', $js);
}

if (!is_dir($GALLERY_DIR)) {
    if (!@mkdir($GALLERY_DIR, 0755, true)) fail('Could not create images/gallery/ - check folder permissions.');
}

// --- Delete photo ---
if (isset($_POST['delete']) && $_POST['delete'] === '1') {
    $target = isset($_POST['file']) ? $_POST['file'] : '';
    if (strpos($target, 'images/gallery/') !== 0) fail('Invalid file path.');
    $abs = realpath(__DIR__ . '/' . $target);
    $dir = realpath($GALLERY_DIR);
    if ($abs === false || $dir === false || strpos($abs, $dir) !== 0) fail('Invalid file path.');
    if (is_file($abs)) @unlink($abs);

    $data = loadGallery();
    $data = array_values(array_filter($data, function ($item) use ($target) {
        return !(isset($item['src']) && $item['src'] === $target);
    }));
    saveGallery($data);
    echo json_encode(array('ok' => true, 'gallery' => $data));
    exit;
}

// --- Add photo by URL ---
if (isset($_POST['url']) && trim($_POST['url']) !== '') {
    $url = trim($_POST['url']);
    if (preg_match('~^https?://~i', $url) !== 1) fail('URL must start with http:// or https://');
    $caption = isset($_POST['caption']) ? trim($_POST['caption']) : '';
    $data = loadGallery();
    array_unshift($data, array('src' => $url, 'caption' => $caption));
    saveGallery($data);
    echo json_encode(array('ok' => true, 'gallery' => $data));
    exit;
}

// --- Upload photo file ---
if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) fail('No file received. Choose an image first.');
if ($_FILES['file']['size'] > $MAX_SIZE) fail('File is too large (max 8 MB).');
$finfo = new finfo(FILEINFO_MIME_TYPE);
$type  = $finfo->file($_FILES['file']['tmp_name']);
if (!in_array($type, $ALLOWED)) fail('Only JPG, PNG, WEBP or GIF images are allowed.');

$ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
if (!in_array($ext, array('jpg', 'jpeg', 'png', 'webp', 'gif'))) $ext = 'jpg';
$name = 'photo_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
$dest = $GALLERY_DIR . $name;
if (!move_uploaded_file($_FILES['file']['tmp_name'], $dest)) fail('Could not save the file - check folder permissions.');

$caption = isset($_POST['caption']) ? trim($_POST['caption']) : '';
$data = loadGallery();
array_unshift($data, array('src' => 'images/gallery/' . $name, 'caption' => $caption));
saveGallery($data);
echo json_encode(array('ok' => true, 'gallery' => $data));
