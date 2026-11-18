<?php
require_once __DIR__ . '/includes/auth.php';
// Already logged in -> go to your own dashboard
if ($dashboard = dashboard_for_current_user()) {
    header("Location: $dashboard");
    exit;
}
include('templates/header.php');
?>
<style>
  body, html { height: 100%; margin: 0; }
  .bg-logo-wrapper { position: fixed; inset: 0; overflow: hidden; z-index: 0; }
  .bg-logo-wrapper::before {
    content: ""; position: absolute; inset: 0;
    background: url('assets/img/san_isidro.png') no-repeat center center; background-size: cover;
    filter: blur(8px) brightness(0.4); z-index: -1;
  }
  .login-section { position: relative; z-index: 1; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
  .card { background-color: rgba(255, 255, 255, 0.95); box-shadow: 0 0 20px rgba(0,0,0,0.2); }
  .logo span { font-size: 1.5rem; font-weight: bold; color: white; text-shadow: 1px 1px 3px rgba(0,0,0,0.7); }
</style>

<div class="bg-logo-wrapper"></div>

<main>
  <section class="login-section">
    <div class="container">
      <div class="row justify-content-center">
        <div class="col-lg-5 col-md-7 d-flex flex-column align-items-center justify-content-center">

          <div class="d-flex justify-content-center py-4">
            <a href="login.php" class="logo d-flex align-items-center w-auto"><span>Barangay San Isidro</span></a>
          </div>

          <div class="card mb-3 w-100">
            <div class="card-body">
              <div class="pt-4 pb-2">
                <h5 class="card-title text-center pb-0 fs-4">Forgot your password?</h5>
                <p class="text-center small mb-0">
                  Enter your OSCA ID and the mobile number you registered with.
                  Your request goes to the staff, who will check your identity and give you a temporary password.
                </p>
              </div>

              <form id="forgotForm" class="row g-3 needs-validation mt-1" novalidate>
                <div id="forgotResponse"></div>

                <div class="col-12">
                  <label for="osca_id" class="form-label">OSCA ID Number</label>
                  <input type="text" name="osca_id" id="osca_id" class="form-control" data-rule="osca" required>
                  <div class="invalid-feedback">Please enter your OSCA ID.</div>
                </div>

                <div class="col-12">
                  <label for="mobileno" class="form-label">Registered Mobile No. (Guardian / Contact Person)</label>
                  <input type="text" name="mobileno" id="mobileno" class="form-control" data-rule="mobile" required>
                  <div class="invalid-feedback">Please enter the 11-digit mobile number.</div>
                </div>

                <div class="col-12">
                  <button class="btn btn-primary w-100" type="submit" id="forgotSubmit">Send request</button>
                </div>
                <div class="col-12">
                  <p class="small mb-0">Remembered it? <a href="login.php">Back to login</a></p>
                </div>
              </form>
            </div>
          </div>

        </div>
      </div>
    </div>
  </section>
</main>

<?php include('templates/footer.php'); ?>
<script src="assets/js/input_rules.js"></script>
<script>
document.getElementById('forgotForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const form = e.target, box = document.getElementById('forgotResponse'), btn = document.getElementById('forgotSubmit');
  if (!form.checkValidity()) { form.classList.add('was-validated'); return; }
  btn.disabled = true;
  try {
    const res = await fetch('forgot_password_submit.php', { method: 'POST', body: new FormData(form) });
    const data = await res.json();
    box.className = 'alert ' + (data.status === 'success' ? 'alert-success' : 'alert-danger');
    box.textContent = data.message;
    if (data.status === 'success') { form.reset(); form.classList.remove('was-validated'); }
  } catch (err) {
    box.className = 'alert alert-danger';
    box.textContent = 'Network error. Please try again.';
  } finally {
    btn.disabled = false;
  }
});
</script>
