<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('member');
ob_start();
require_once __DIR__ . '/../database/connection.php';

/* ===============================
   GET USER REGISTRATION DATE
================================ */
$userRegistrationDate = $_SESSION['date_registration'] ?? null;

if (!$userRegistrationDate) {
    die('User registration date not found in session.');
}

/* ===============================
   FETCH DECEASED APPLICATIONS
   FROM USER REGISTRATION ONWARDS
================================ */
$sql = "
    SELECT
        id,
        osca_id,
        status,
        updated_at
    FROM deceased_benefit_applications
    WHERE DATE(updated_at) >= ?
    ORDER BY updated_at DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $userRegistrationDate);
$stmt->execute();
$result = $stmt->get_result();
// Server-side search + paging (only this page's rows are rendered)
require_once __DIR__ . '/../includes/paginate.php';
$result = paginate($result);
?>

<section class="section">
    <div class="row">
        <div class="col-lg-12 mx-auto">
            <div class="card">
                <div class="card-body">

                    <h5 class="card-title">
                        Deceased Benefit Applications (From Registration Date)
                    </h5>

                    <?php table_search($result); ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>OSCA ID</th>
                                <th>Status</th>
                                <th>Date Updated</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if ($result->num_rows > 0): ?>
                            <?php $counter = $result->offset; ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <?php $counter++; ?>

                                <tr>
                                    <!-- OSCA ID -->
                                    <td><?= htmlspecialchars($row['osca_id']); ?></td>

                                    <!-- Status -->
                                    <td>
                                        <span class="badge
                                            <?= $row['status'] === 'Approved' ? 'bg-success' :
                                               ($row['status'] === 'Pending' ? 'bg-warning text-dark' : 'bg-secondary'); ?>">
                                            <?= htmlspecialchars($row['status']); ?>
                                        </span>
                                    </td>

                                    <!-- Date Updated -->
                                    <td>
                                        <?= !empty($row['updated_at'])
                                            ? date("F j, Y g:i A", strtotime($row['updated_at']))
                                            : '—'; ?>
                                    </td>

                                    <!-- Action -->
                                    <td>
                                        <button
                                            class="btn btn-primary btn-sm"
                                            data-bs-toggle="modal"
                                            data-bs-target="#viewModal<?= $counter; ?>">
                                            <i class="bi bi-eye"></i> View
                                        </button>
                                    </td>
                                </tr>

                                <?php include 'payment_modal.php'; ?>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    No deceased benefit applications found.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                    <?php table_pagination($result, 'deceased members'); ?>

                </div>
            </div>
        </div>
    </div>
</section>

<?php
$stmt->close();
$conn->close();

$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
