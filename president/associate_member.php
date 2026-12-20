<?php
require_once __DIR__ . '/../includes/auth.php';
require_role_page('president');
ob_start();
require_once __DIR__ . '/../database/connection.php';

$stmt = $conn->prepare("
  SELECT id, first_name, last_name, osca_id, date_registration FROM user_table AS ut WHERE position = 'member' AND account = 'Associate'
");

$stmt->execute();
$result = $stmt->get_result();
// Server-side search + paging (only this page's rows are rendered)
require_once __DIR__ . '/../includes/paginate.php';
$result = paginate($result);

// PREPARE CHECKER STATEMENT
?>

<section class="section">
    <div class="row">
        <div class="col-lg-12 mx-auto">

            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Associate Members</h5>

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
                                <tr>
                                    <td><?= htmlspecialchars(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')); ?></td>
                                    <td><?= htmlspecialchars($row['osca_id']); ?></td>
                                    <td><?= htmlspecialchars($row['date_registration'] ?? ''); ?></td>
                                    <td><a href="<?= e(page_link('view_user', 'user', $row['id'])) ?>" class="btn btn-sm btn-primary"><i class="bi bi-eye"></i> View</a></td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>
                            <!-- ✅ TABLE-ONLY MESSAGE -->
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    No Associate Member Found.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                    <?php table_pagination($result, 'members'); ?>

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
