<?php
require_once __DIR__ . '/database/connection.php';

// Web path of this folder, worked out from where the files are, so the site
// works in a subfolder (localhost/san_isidro/) and at the top of a domain
// (Hostinger public_html) without editing this file.
if (!defined('BASE_URL')) {
    $appDir  = str_replace('\\', '/', (string) realpath(__DIR__));
    $docRoot = empty($_SERVER['DOCUMENT_ROOT']) ? '' : str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT']));
    $base    = ($docRoot !== '' && stripos($appDir, $docRoot) === 0) ? substr($appDir, strlen($docRoot)) : '/san_isidro';
    define('BASE_URL', '/' . trim($base, '/') . (trim($base, '/') === '' ? '' : '/'));
    unset($appDir, $docRoot, $base);
}
define('ASSETS_URL', BASE_URL . 'assets/');
