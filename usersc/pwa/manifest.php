<?php
/**
 * Web app manifest — lets Container Flow be installed to a phone's home screen
 * and open full-screen like an app. Deliberately does NOT load UserSpice: the
 * browser fetches this without cookies, and it must work signed out.
 *
 * Paths are worked out from this file's own URL, so it also works if the site
 * ever lives in a sub-folder.
 */
$root = str_replace('\\', '/', dirname(dirname(dirname($_SERVER['SCRIPT_NAME']))));
$root = rtrim($root, '/') . '/';
$v = '?v=' . @filemtime(__DIR__ . '/icon-512.png');

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');

echo json_encode([
    'id'               => $root,
    'name'             => 'Container Flow',
    'short_name'       => 'Container Flow',
    'description'      => 'Container photo tracking for the warehouse floor.',
    'start_url'        => $root . 'usersc/container_dashboard.php',
    'scope'            => $root,
    'display'          => 'standalone',
    'orientation'      => 'any',
    'background_color' => '#ffffff',
    'theme_color'      => '#0067b8',
    'icons' => [
        ['src' => $root . 'usersc/pwa/icon-192.png' . $v,          'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $root . 'usersc/pwa/icon-512.png' . $v,          'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $root . 'usersc/pwa/icon-maskable-512.png' . $v, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts' => [
        ['name' => 'Dashboard',        'url' => $root . 'usersc/container_dashboard.php', 'icons' => [['src' => $root . 'usersc/pwa/icon-192.png' . $v, 'sizes' => '192x192', 'type' => 'image/png']]],
        ['name' => 'Create container', 'url' => $root . 'usersc/container_create.php',    'icons' => [['src' => $root . 'usersc/pwa/icon-192.png' . $v, 'sizes' => '192x192', 'type' => 'image/png']]],
    ],
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
