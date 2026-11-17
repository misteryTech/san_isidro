<?php
/**
 * App version shown in the page footer.
 *
 * Raise APP_VERSION when you release:
 *   1.1.0 -> 1.1.1  small fix
 *   1.1.0 -> 1.2.0  new feature
 *
 * If the site runs from a Git checkout, the exact commit and branch are
 * added automatically (read from .git; Git itself doesn't need to be
 * installed). Uploaded by FTP without .git, only APP_VERSION is shown.
 */
const APP_VERSION = '1.1.0';

function app_version_label()
{
    static $label = null;
    if ($label !== null) {
        return $label;
    }

    $label = 'v' . APP_VERSION;
    $git = dirname(__DIR__) . '/.git';
    $head = @file_get_contents($git . '/HEAD');
    if ($head === false) {
        return $label;
    }

    $head = trim($head);
    $branch = null;
    $hash = null;

    if (strpos($head, 'ref: ') === 0) {
        $ref = substr($head, 5);                       // refs/heads/main
        $branch = basename($ref);
        $hash = @file_get_contents($git . '/' . $ref);
        if ($hash === false) {                         // ref may be packed
            $packed = @file_get_contents($git . '/packed-refs');
            if ($packed !== false && preg_match('/^([0-9a-f]{40}) ' . preg_quote($ref, '/') . '$/m', $packed, $m)) {
                $hash = $m[1];
            }
        }
    } else {
        $hash = $head;                                 // detached HEAD
    }

    if ($hash && preg_match('/^[0-9a-f]{7,40}/', trim($hash), $m)) {
        $label .= ' (' . substr($m[0], 0, 7) . ($branch ? ' · ' . $branch : '') . ')';
    }
    return $label;
}
