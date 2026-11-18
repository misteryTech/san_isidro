<?php require_once __DIR__ . '/../includes/auth.php'; require_access_page('treasurer', 'payments'); // treasurer, or staff granted payment access ?>
<!-- CONFIRM CASHLESS PAYMENT MODAL -->
<div class="modal fade" id="cashlessConfirmModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-warning">
        <h5 class="modal-title">Confirm Payment</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <p class="mb-0">
          Are you sure you want to mark this
          <strong>cashless payment</strong> as completed?
        </p>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
          Cancel
        </button>
        <button type="button" class="btn btn-success" id="confirmCashlessBtn">
          Yes, Confirm
        </button>
      </div>
    </div>
  </div>
</div>
