<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('staff');
ob_start();
require_once __DIR__ . '/../database/connection.php';

$query = "
SELECT
    u.osca_id,
    u.status AS user_status,
    u.date_registration,
    u.position,

    -- total approved deceased benefits *after user registration*
    COUNT(dba.id) AS total_deceased_benefits,

    -- total payments made by user
    COALESCE(SUM(p.payment_count), 0) AS total_payments,

    -- missed payments
    COUNT(dba.id) - COALESCE(SUM(p.payment_count), 0) AS total_missed_payments

FROM user_table u

-- join approved deceased benefits after user registration
LEFT JOIN deceased_benefit_applications dba
    ON dba.status = 'APPROVED'
    AND dba.updated_at >= u.date_registration

-- join payments per user
LEFT JOIN (
    SELECT osca_id COLLATE utf8mb4_unicode_ci AS osca_id, deceased_benefit_id, COUNT(*) AS payment_count
    FROM payments WHERE (payment_status IS NULL OR payment_status <> 'voided')
    GROUP BY osca_id, deceased_benefit_id
) p
    ON p.osca_id = u.osca_id COLLATE utf8mb4_unicode_ci
    AND p.deceased_benefit_id = dba.id

    WHERE u.position='member'

GROUP BY u.osca_id, u.date_registration
ORDER BY total_missed_payments DESC


";

$result = mysqli_query($conn, $query);
// Server-side search + paging (only this page's rows are rendered)
require_once __DIR__ . '/../includes/paginate.php';
$result = paginate($result);
?>

<section class="section">
    <div class="row">
        <div class="col-lg-12 mx-auto">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Payment Details</h5>
                    <?php table_search($result); ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>OSCA ID</th>
                                <th>Status</th>
                                <th>Registration Date</th>
                                <th>Total Approved Benefits</th>
                                <th>Payments Made</th>
                                <th>Total Missed Payments</th>
                                <th>Payment Status</th>

                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($result->num_rows > 0): ?>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <tr data-osca-id="<?= htmlspecialchars($row['osca_id']) ?>">
                                    <td><?= htmlspecialchars($row['osca_id']) ?></td>
                                    <td><?= htmlspecialchars($row['user_status']) ?></td>
                                    <td><?= htmlspecialchars($row['date_registration']) ?></td>
                                    <td><?= (int)$row['total_deceased_benefits'] ?></td>
                                    <td><?= (int)$row['total_payments'] ?></td>
                                    <td><?= (int)$row['total_missed_payments'] ?></td>
                                    <td>
                                        <?php if ($row['total_missed_payments'] >= 3): ?>
                                            <span class="badge bg-danger">Overdue</span>
                                        <?php else: ?>
                                            <span class="badge bg-success">Good Standing</span>
                                        <?php endif; ?>
                                    </td>

                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">
                                    No payment records found.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                    <?php table_pagination($result, 'payments'); ?>
                </div>
            </div>
        </div>
    </div>
</section>



<?php
$content = ob_get_clean();
include __DIR__ . '/../templates/layout.php';
?>
<script src="transaction/js/payment.js"></script>
