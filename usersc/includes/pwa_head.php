<?php
/**
 * Installable-app tags + offline photo-queue badge.
 *
 * Include this from usersc/includes/head_tags.php (UserSpice prints that file inside
 * <head> on every page) with ONE line:
 *
 *     <?php require_once $abs_us_root.$us_url_root.'usersc/includes/pwa_head.php'; ?>
 *
 * Outputs: favicon, manifest + theme colour + home-screen icons, service-worker
 * registration, and the small "photos waiting to upload" bar that shows on any
 * page other than the container page when the upload queue is not empty.
 */
$cf_root = isset($us_url_root) ? $us_url_root : '/';
$cf_v = function ($rel) {
    global $abs_us_root, $us_url_root;
    return '?v=' . @filemtime($abs_us_root . $us_url_root . $rel);
};
?>
<link rel="icon" type="image/x-icon" href="<?php echo $cf_root; ?>usersc/pwa/favicon.ico<?php echo $cf_v('usersc/pwa/favicon.ico'); ?>">
<link rel="icon" type="image/png" sizes="32x32" href="<?php echo $cf_root; ?>usersc/pwa/favicon-32.png<?php echo $cf_v('usersc/pwa/favicon-32.png'); ?>">
<link rel="icon" type="image/png" sizes="16x16" href="<?php echo $cf_root; ?>usersc/pwa/favicon-16.png<?php echo $cf_v('usersc/pwa/favicon-16.png'); ?>">
<link rel="manifest" href="<?php echo $cf_root; ?>usersc/pwa/manifest.php">
<meta name="theme-color" content="#0067b8">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Container Flow">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<link rel="apple-touch-icon" href="<?php echo $cf_root; ?>usersc/pwa/apple-touch-icon.png<?php echo $cf_v('usersc/pwa/apple-touch-icon.png'); ?>">
<script>
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        navigator.serviceWorker.register('<?php echo $cf_root; ?>usersc/pwa/sw.php', { scope: '<?php echo $cf_root; ?>' }).catch(function () {});
    });
}
</script>
<script defer src="<?php echo $cf_root; ?>usersc/js/cf_queue_badge.js<?php echo $cf_v('usersc/js/cf_queue_badge.js'); ?>"></script>
