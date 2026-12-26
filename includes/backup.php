<?php
/**
 * Whole-system backup for moving or restoring the site (president only).
 *
 * One zip with:
 *   program files                  everything except .git and database/db_config.php
 *   uploaded files                 profile photos, receipts, claim documents
 *   database/san_isidro_database.sql   every table with all its rows
 *   INSTALL-HOSTINGER.txt          how to put it on a server
 *
 * The database password (db_config.php) is never put in the backup.
 */

const BACKUP_UPLOAD_DIRS = ['assets/uploads', 'assets/js/transaction/uploads'];
const BACKUP_SKIP        = ['.git', 'database/db_config.php', 'database/backups.log'];
const BACKUP_SQL_NAME    = 'database/san_isidro_database.sql';
const BACKUP_LOG         = __DIR__ . '/../database/backups.log';

function backup_root()
{
    return str_replace('\\', '/', realpath(__DIR__ . '/..'));
}

/** Relative paths of the files in a part: 'program' or 'uploads'. */
function backup_files($part)
{
    $root  = backup_root();
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) continue;
        $rel = substr(str_replace('\\', '/', $f->getPathname()), strlen($root) + 1);
        foreach (BACKUP_SKIP as $skip) {
            if ($rel === $skip || strpos($rel, $skip . '/') === 0) continue 2;
        }
        $isUpload = false;
        foreach (BACKUP_UPLOAD_DIRS as $dir) {
            // the folders' own .htaccess (which blocks direct access) counts as program
            if (strpos($rel, $dir . '/') === 0 && basename($rel) !== '.htaccess') $isUpload = true;
        }
        if ($isUpload === ($part === 'uploads')) $files[] = $rel;
    }
    sort($files);
    return $files;
}

/** [count, bytes] for the backup page. */
function backup_size($part)
{
    $root = backup_root();
    $files = backup_files($part);
    return [count($files), array_sum(array_map(fn($f) => filesize("$root/$f"), $files))];
}

function backup_human($bytes)
{
    foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
        if ($bytes < 1024 || $unit === 'GB') return round($bytes, $unit === 'B' ? 0 : 1) . ' ' . $unit;
        $bytes /= 1024;
    }
}

/**
 * Write a full SQL dump (structure + rows) to $file.
 * Collations only newer MariaDB knows (uca1400) become utf8mb4_unicode_ci,
 * so the file also imports on Hostinger's MySQL / older MariaDB.
 */
function backup_dump_database(mysqli $conn, $file)
{
    $conn->set_charset('utf8mb4');
    $out = fopen($file, 'wb');
    $db  = $conn->query('SELECT DATABASE(), VERSION()')->fetch_row();
    fwrite($out, "-- San Isidro database backup\n-- From: {$db[0]} ({$db[1]})\n-- Made: " . date('Y-m-d H:i:s') . "\n"
        . "-- Import in phpMyAdmin into an EMPTY database (it replaces tables with the same names).\n\n"
        . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\nSET time_zone = '+00:00';\n\n");
    // Timestamps are dumped in UTC and read back in UTC: no shift between servers
    $conn->query("SET time_zone = '+00:00'");

    $tables = [];
    foreach ($conn->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $r) $tables[] = array_values($r)[0];

    $rows = 0;
    foreach ($tables as $t) {
        $q = '`' . str_replace('`', '``', $t) . '`';
        $create = $conn->query("SHOW CREATE TABLE $q")->fetch_row()[1];
        $create = preg_replace('/utf8mb4_uca1400_\w+/', 'utf8mb4_unicode_ci', $create);
        fwrite($out, "-- Table $t\nDROP TABLE IF EXISTS $q;\n$create;\n\n");

        $res = $conn->query("SELECT * FROM $q", MYSQLI_USE_RESULT);  // row by row: low memory
        $batch = [];
        while ($row = $res->fetch_row()) {
            $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : "'" . $conn->real_escape_string($v) . "'", $row)) . ')';
            if (count($batch) === 200) {
                fwrite($out, "INSERT INTO $q VALUES\n" . implode(",\n", $batch) . ";\n");
                $rows += 200;
                $batch = [];
            }
        }
        $res->free();
        if ($batch) {
            fwrite($out, "INSERT INTO $q VALUES\n" . implode(",\n", $batch) . ";\n");
            $rows += count($batch);
        }
        fwrite($out, "\n");
    }
    fwrite($out, "SET FOREIGN_KEY_CHECKS = 1;\n");
    fclose($out);
    return [count($tables), $rows];
}

function backup_readme(array $parts, array $dbInfo)
{
    $has = fn($p) => in_array($p, $parts, true);
    $lines = [
        'SAN ISIDRO SYSTEM BACKUP',
        'Made ' . date('F j, Y g:i A') . ' by ' . fee_recorder(),
        'Contains: ' . implode(', ', array_map(fn($p) => ['program' => 'program files', 'uploads' => 'uploaded files', 'database' => "database ({$dbInfo[0]} tables, {$dbInfo[1]} rows)"][$p], $parts)),
        '',
        'This file holds members\' personal data. Keep it private: never share it',
        'or upload it to GitHub, and delete old copies you no longer need.',
        '',
        'PUT IT ON HOSTINGER',
        '',
    ];
    $n = 1;
    if ($has('database')) {
        $lines[] = $n++ . '. hPanel > Databases > MySQL Databases: create a database and a user.';
        $lines[] = '   Write down the database name, user name and password.';
        $lines[] = $n++ . '. phpMyAdmin > that database > Import: choose';
        $lines[] = '   database/san_isidro_database.sql from this zip, then Go.';
    }
    if ($has('program') || $has('uploads')) {
        $lines[] = $n++ . '. hPanel > File Manager > public_html (or a subfolder): upload this zip,';
        $lines[] = '   right-click it > Extract, then delete the zip from the server.';
    }
    if ($has('program')) {
        $lines[] = $n++ . '. In the database folder, copy db_config.example.php to db_config.php';
        $lines[] = '   and fill in the database name, user and password from step 1.';
        $lines[] = '   (On Hostinger the host is usually "localhost".)';
    }
    if ($has('database')) {
        $lines[] = $n++ . '. Delete database/san_isidro_database.sql from the server after the import.';
    }
    $lines[] = $n++ . '. Open the site and log in as president to check it.';
    $lines[] = '';
    $lines[] = 'Notes';
    $lines[] = '- The database password is never in a backup (database/db_config.php is left out).';
    $lines[] = '- database/app_key.php is included: it keeps old links and bookmarks working.';
    $lines[] = '- The site works in public_html or in a subfolder; no address needs editing.';
    return implode("\r\n", $lines) . "\r\n";
}

/**
 * Build the zip in the temp folder. $parts: any of 'program', 'uploads', 'database'.
 * Returns [zip path, download name]. The caller deletes the file.
 */
function backup_build(mysqli $conn, array $parts)
{
    @set_time_limit(0);
    $root = backup_root();
    $tmp  = tempnam(sys_get_temp_dir(), 'sib');
    $zip  = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Could not create the backup file.');
    }

    $sql = null;
    $dbInfo = [0, 0];
    try {
        foreach (['program', 'uploads'] as $part) {
            if (!in_array($part, $parts, true)) continue;
            foreach (backup_files($part) as $rel) $zip->addFile("$root/$rel", $rel);
        }
        if (in_array('database', $parts, true)) {
            $sql = tempnam(sys_get_temp_dir(), 'sis');
            $dbInfo = backup_dump_database($conn, $sql);
            $zip->addFile($sql, BACKUP_SQL_NAME);
        }
        $zip->addFromString('INSTALL-HOSTINGER.txt', backup_readme($parts, $dbInfo));
        if (!$zip->close()) throw new RuntimeException('Could not finish the backup file.');
    } catch (Throwable $ex) {
        @$zip->close();
        @unlink($tmp);
        throw $ex;
    } finally {
        if ($sql) @unlink($sql);   // the zip has its own copy now
    }

    $name = 'san_isidro_backup_' . date('Y-m-d_His') . '.zip';
    backup_log($name, $parts, filesize($tmp));
    return [$tmp, $name];
}

/** Who downloaded which backup (database/backups.log, not reachable from the web). */
function backup_log($name, array $parts, $bytes)
{
    @file_put_contents(BACKUP_LOG, implode("\t", [date('Y-m-d H:i:s'), fee_recorder(), implode('+', $parts), backup_human($bytes), $name]) . "\n", FILE_APPEND | LOCK_EX);
}

/** Latest log lines, newest first. */
function backup_history($limit = 10)
{
    $lines = is_file(BACKUP_LOG) ? file(BACKUP_LOG, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    return array_map(fn($l) => explode("\t", $l), array_slice(array_reverse($lines), 0, $limit));
}
