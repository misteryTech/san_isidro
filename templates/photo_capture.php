<?php
/*
 * Profile photo field for registration forms: take a photo with the camera
 * or upload a file. The photo is sent with the form as "photo".
 * Behaviour: assets/js/photo_capture.js
 */
require_once __DIR__ . '/../config.php'; // ASSETS_URL (role pages render this before the header)
$__defaultAvatar = 'data:image/svg+xml;utf8,' . rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><rect width="120" height="120" fill="#e0e6f1"/>'
  . '<circle cx="60" cy="46" r="22" fill="#9aa9c4"/><path d="M20 112c4-24 20-36 40-36s36 12 40 36z" fill="#9aa9c4"/></svg>');
?>
<div class="col-12" data-photo-capture>
  <label class="form-label d-block">Profile Photo <span class="text-muted small">(optional)</span></label>
  <div class="d-flex align-items-center gap-3 flex-wrap">
    <img src="<?= $__defaultAvatar ?>" data-pc-preview data-pc-default="<?= $__defaultAvatar ?>" alt="Profile photo preview"
         class="rounded-circle border" style="width:96px;height:96px;object-fit:cover;">
    <div class="d-flex gap-2 flex-wrap">
      <button type="button" class="btn btn-primary btn-sm" data-pc-camera><i class="bi bi-camera"></i> Take photo</button>
      <button type="button" class="btn btn-outline-primary btn-sm" data-pc-upload><i class="bi bi-upload"></i> Upload</button>
      <button type="button" class="btn btn-outline-danger btn-sm d-none" data-pc-clear><i class="bi bi-x-lg"></i> Remove</button>
    </div>
  </div>
  <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-pc-input hidden>
  <div class="small mt-1" data-pc-msg></div>
</div>
<script src="<?= ASSETS_URL ?>js/photo_capture.js" defer></script>
