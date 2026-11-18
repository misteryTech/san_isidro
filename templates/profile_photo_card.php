<?php
/*
 * Profile photo with Change / Remove buttons for the logged-in user.
 * Included at the top of the profile card on every role's profile page.
 */
require_once __DIR__ . '/../includes/avatar.php';
$__uid      = (int) ($_SESSION['user_id'] ?? 0);
$__hasPhoto = avatar_file($__uid) !== null;
?>
<div class="text-center mb-2">
  <img src="<?= e(avatar_url($__uid)) ?>" alt="Profile photo" data-avatar-self
       class="rounded-circle border" style="width:120px;height:120px;object-fit:cover;">

  <form id="profilePhotoForm" class="mt-2" enctype="multipart/form-data" data-photo-capture>
    <input type="file" name="photo" id="profilePhotoInput" accept="image/jpeg,image/png,image/webp" hidden data-pc-input>
    <button type="button" class="btn btn-primary btn-sm" data-pc-camera>
      <i class="bi bi-camera"></i> Take photo
    </button>
    <button type="button" class="btn btn-outline-primary btn-sm" id="profilePhotoChange" title="JPG, PNG or WEBP, up to 5 MB">
      <i class="bi bi-upload"></i> Upload
    </button>
    <button type="button" class="btn btn-outline-danger btn-sm <?= $__hasPhoto ? '' : 'd-none' ?>" id="profilePhotoRemove">
      <i class="bi bi-trash"></i> Remove
    </button>
    <div id="profilePhotoMsg" class="small mt-2" data-pc-msg></div>
  </form>
</div>
<script src="../assets/js/photo_capture.js" defer></script>
<script src="../assets/js/profile_photo.js" defer></script>
