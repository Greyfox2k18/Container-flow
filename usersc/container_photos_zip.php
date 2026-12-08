<?php
/**
 * Download every photo on a container as one ZIP file.
 *
 *   container_photos_zip.php?id=<container id>
 *
 * Folder layout inside the ZIP:
 *   Container_<number>/<Photo type label>/01_<original name>.jpg
 *
 * Access mirrors the container page: must be signed in, restricted to the
 * user's warehouse tags (if tagged), and clients only get their own containers.
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once '../users/init.php';
require_once $abs_us_root.$us_url_root.'usersc/includes/container_functions.php';

function zip_fail($code, $message) {
    while (ob_get_level() > 0) { ob_end_clean(); }
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

if (!$user->isLoggedIn()) {
    zip_fail(403, 'Please sign in first.');
}

$container_id = (int) Input::get('id');
if ($container_id <= 0) {
    zip_fail(400, 'Container ID required.');
}

$container = getContainerById($container_id);
if (!$container) {
    zip_fail(404, 'Container not found.');
}

$user_id = (int) $user->data()->id;

// Warehouse restriction (opt-in: untagged users and unassigned containers are unrestricted).
// Use the user's tagged warehouses, not their "active" one, so a direct link
// to a container they are allowed to open still works.
if (!empty($container->warehouse_id)) {
    $allowed = function_exists('getUserTaggedWarehouseIds')
        ? getUserTaggedWarehouseIds($user_id)
        : getUserWarehouseIds($user_id);
    if (!empty($allowed) && !in_array((int) $container->warehouse_id, array_map('intval', $allowed), true)) {
        zip_fail(403, 'You do not have access to this container.');
    }
}

// Clients (portal users) may only download their own client's containers.
if (isClient() && !isSupervisor()) {
    $client = getClientCustomer($user_id);
    if (!$client || (int) $client->id !== (int) $container->customer_id) {
        zip_fail(403, 'You do not have access to this container.');
    }
}

if (!class_exists('ZipArchive')) {
    zip_fail(500, 'ZIP support (php-zip) is not installed on this server.');
}

$photos = getContainerPhotos($container_id);
if (empty($photos)) {
    zip_fail(404, 'This container has no photos to download.');
}

// Make a filesystem-safe name.
function zip_safe_name($s, $fallback = 'file') {
    $s = preg_replace('/[^A-Za-z0-9._ -]+/', '_', (string) $s);
    $s = trim(preg_replace('/\s+/', ' ', $s), " ._-");
    return $s === '' ? $fallback : substr($s, 0, 80);
}

$labels = getPhotoTypes($container->customer_id, $container->type);
$root_dir = rtrim($abs_us_root . $us_url_root, '/\\') . '/';
$uploads_real = realpath($root_dir . 'usersc/uploads');

$top = 'Container_' . zip_safe_name($container->container_number, 'container_' . $container_id);

@set_time_limit(300);
@ignore_user_abort(true);

$tmp = tempnam(sys_get_temp_dir(), 'cfzip_');
$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
    @unlink($tmp);
    zip_fail(500, 'Could not create the ZIP file.');
}

$counters = [];
$added = 0;
$missing = [];
foreach ($photos as $p) {
    $full = realpath($root_dir . ltrim($p->file_path, '/\\'));
    // Must exist and live inside the uploads folder.
    if ($full === false || $uploads_real === false || strpos($full, $uploads_real . DIRECTORY_SEPARATOR) !== 0 || !is_file($full)) {
        $missing[] = $p->file_name;
        continue;
    }

    $type_key = $p->photo_type ?: 'other';
    $folder = zip_safe_name($labels[$type_key] ?? $type_key, 'Photos');
    $counters[$folder] = ($counters[$folder] ?? 0) + 1;

    $orig = $p->file_name ?: basename($full);
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if ($ext === '') { $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION)); }
    $base = zip_safe_name(pathinfo($orig, PATHINFO_FILENAME), 'photo');
    $entry = sprintf('%s/%s/%02d_%s%s', $top, $folder, $counters[$folder], $base, $ext !== '' ? '.' . $ext : '');

    if ($zip->addFile($full, $entry)) {
        // Photos are already compressed; storing them avoids wasted CPU.
        $zip->setCompressionName($entry, ZipArchive::CM_STORE);
        $added++;
    } else {
        $missing[] = $p->file_name;
    }
}

if (!empty($missing)) {
    $zip->addFromString($top . '/MISSING_FILES.txt',
        "These photos are on record but their files could not be found:\r\n\r\n" . implode("\r\n", $missing) . "\r\n");
}

$zip->close();

if ($added === 0) {
    @unlink($tmp);
    zip_fail(404, 'None of this container\'s photo files could be found on the server.');
}

try {
    logContainerActivity($container_id, $user_id, 'photos_zip_downloaded', $added . ' photo(s) downloaded as ZIP');
} catch (\Throwable $e) { /* logging must never block the download */ }

while (ob_get_level() > 0) { ob_end_clean(); }
$filename = $top . '_Photos.zip';
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($tmp));
header('Cache-Control: private, no-transform');
header('Pragma: public');
readfile($tmp);
@unlink($tmp);
exit;
