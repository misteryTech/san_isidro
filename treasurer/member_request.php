<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('treasurer');
ob_start();
require_once __DIR__ . '/../database/connection.php';

/*
|--------------------------------------------------------------------------
| FETCH PENDING MEMBERSHIP REQUESTS
|--------------------------------------------------------------------------
*/
$membershipStmt = $conn->prepare("
    SELECT
        mt.*,
        ut.first_name,
        ut.last_name,
        ut.birth_date,
        ut.civil_status,
        ut.place_birth,
        ut.account,
        ut.date_registration,
        ut.chapter,
        mt.id AS membership_id
    FROM membership_table mt
    LEFT JOIN user_table ut ON mt.osca_id = ut.osca_id
    WHERE mt.status = 'Pending'
");

$membershipStmt->execute();
$result = $membershipStmt->get_result();
// Server-side search + paging (only this page's rows are rendered)
require_once __DIR__ . '/../includes/paginate.php';
$result = paginate($result);


$membershipFeeCheckStmt = $conn->prepare("
    SELECT 1
    FROM membership_fees
    WHERE osca_id = ? AND (status IS NULL OR status <> 'voided')
    LIMIT 1
");


?>

<section class="section">
    <div class="row">
        <div class="col-lg-12 mx-auto">

            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Member Request to Regular</h5>

                    <?php table_search($result); ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>OSCA ID</th>
                                <th>Date Applied</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if ($result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>

                                <?php

                                $oscaId = $row['osca_id'];

                                        /* CHECK IF OSCA ID EXISTS IN MEMBERSHIP_FEE */
                                        $membershipFeeCheckStmt->bind_param("s", $oscaId);
                                        $membershipFeeCheckStmt->execute();
                                        $feeCheckResult = $membershipFeeCheckStmt->get_result();

                                $hasMembershipFee = $feeCheckResult->num_rows > 0;


                                    $modalId        = "viewModal_" . $row['membership_id'];
                                    $acceptModalId  = "acceptModal_" . $row['membership_id'];
                                    $declineModalId = "declineModal_" . $row['membership_id'];

                                    $fullName = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
                                ?>

                                <tr>
                                    <td><?= htmlspecialchars($fullName); ?></td>
                                    <td><?= htmlspecialchars($row['osca_id']); ?></td>
                                    <td><?= htmlspecialchars($row['date_registration'] ?? ''); ?></td>
                                    <td>
                                        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#<?= $modalId; ?>">View</button>
                                      <button class="btn btn-success btn-sm"
                                        data-bs-toggle="modal"
                                        data-bs-target="#<?= $acceptModalId; ?>"
                                        <?= !$hasMembershipFee ? 'disabled' : ''; ?>>
                                        Accept
                                    </button>

                                        <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#<?= $declineModalId; ?>">Decline</button>
                                    </td>
                                </tr>

                                <?php include __DIR__ . '/../president/transaction_modal.php'; // shared with president ?>

                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    No membership request found.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                    <?php table_pagination($result, 'requests'); ?>

                </div>
            </div>

        </div>
    </div>
</section>

<?php
$membershipStmt->close();
$conn->close();

$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
<script src="../president/transaction/js/dashboard.js"></script><!-- shared accept/decline handler -->
