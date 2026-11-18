<?php
/**
 * Documents attached to a death-benefit application. Each document column
 * holds either one path (older claims) or a JSON list of paths, e.g.
 * ["uploads/deceased/a1b2.pdf","uploads/deceased/c3d4.jpg"].
 */

const DECEASED_DOCS = [
    'death_certificate'  => ['label' => 'Death Certificate',           'required' => true],
    'osca_id_file'       => ['label' => 'OSCA ID (Deceased)',          'required' => true],
    'claimant_id'        => ['label' => 'Claimant Valid ID',           'required' => true],
    'barangay_clearance' => ['label' => 'Barangay Clearance',          'required' => false],
];
const DECEASED_DOCS_MAX_FILES = 5;   // per document (5 paths fit the 255-character column)

/** List of file paths stored in one document column. */
function deceased_doc_files($value)
{
    $value = trim((string) $value);
    if ($value === '') {
        return [];
    }
    if ($value[0] === '[') {
        $list = json_decode($value, true);
        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }
    return [$value];
}

/** Value to store for a list of paths (null when there are none). */
function deceased_doc_value(array $paths)
{
    return $paths ? json_encode(array_values($paths), JSON_UNESCAPED_SLASHES) : null;
}

/** The uploaded files of one multi-file input as a list of single-file arrays. */
function uploaded_files_list($field)
{
    $f = $_FILES[$field] ?? null;
    if (!$f) {
        return [];
    }
    if (!is_array($f['name'])) {
        return [$f];                                   // single file (old form)
    }
    $out = [];
    foreach ($f['name'] as $i => $name) {
        if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = ['name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i],
                  'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}
