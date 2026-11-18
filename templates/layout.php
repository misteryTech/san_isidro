<?php
// Auth runs before any output. The folder a page lives in (member/, staff/,
// treasurer/, president/) is the only role allowed to view it.
require_once __DIR__ . '/../includes/auth.php';
// Pages check access themselves (role, or a permission the president
// granted); this is a fallback for any page that forgot to.
if (!page_access_ok()) {
    require_role_page(basename(dirname($_SERVER['SCRIPT_FILENAME'])));
}

include __DIR__ . '/header.php';
require_once __DIR__ . '/../database/connection.php';

// Session variables for use
$fullname = $_SESSION['first_name'] . ' ' . $_SESSION['last_name'];
$position = $_SESSION['position'];
$chapter  = $_SESSION['chapter'];
$account  = $_SESSION['account'];
$osca_id  = $_SESSION['osca_id'];

?>
<body>

<?php include __DIR__ . '/topnav.php'; ?>
<?php include __DIR__ . '/sidenav.php'; ?>

<main id="main" class="main">
    <?php echo $content; ?>
</main>

<?php include __DIR__ . '/footer.php'; ?>


</body>
</html>
