<?php require_once __DIR__ . '/../includes/version.php'; ?>
<?php if (isset($content)): /* logged-in pages (templates/layout.php) */ ?>
  <footer id="footer" class="footer">
    <div class="copyright">
      &copy; <?= date('Y') ?> Barangay San Isidro &middot;
      <span class="text-muted" title="Version currently running"><?= htmlspecialchars(app_version_label()) ?></span>
    </div>
  </footer>
<?php else: /* login / register / assistance pages */ ?>
  <div class="text-center position-fixed bottom-0 start-0 end-0 pb-2" style="z-index:2;pointer-events:none;">
    <span class="rounded-pill px-2 py-1" style="font-size:12px;color:#fff;background:rgba(0,0,0,.4);">
      <?= htmlspecialchars(app_version_label()) ?>
    </span>
  </div>
<?php endif; ?>
  <a href="#" class="back-to-top d-flex align-items-center justify-content-center">
      <i class="bi bi-arrow-up-short"></i>
  </a>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <!-- Vendor JS Files -->
  <script src="<?php echo ASSETS_URL; ?>vendor/apexcharts/apexcharts.min.js"></script>
  <script src="<?php echo ASSETS_URL; ?>vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
  <script src="<?php echo ASSETS_URL; ?>vendor/chart.js/chart.umd.js"></script>
  <script src="<?php echo ASSETS_URL; ?>vendor/echarts/echarts.min.js"></script>
  <script src="<?php echo ASSETS_URL; ?>vendor/quill/quill.js"></script>
  <script src="<?php echo ASSETS_URL; ?>vendor/simple-datatables/simple-datatables.js"></script>
  <script src="<?php echo ASSETS_URL; ?>vendor/tinymce/tinymce.min.js"></script>
  <script src="<?php echo ASSETS_URL; ?>vendor/php-email-form/validate.js"></script>


  <!-- Template Main JS File -->
  <script src="<?php echo ASSETS_URL; ?>js/main.js"></script>

</body>
</html>
