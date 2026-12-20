<?php
session_start();
include('templates/header.php');
?>

<style>
  body, html {
    height: 100%;
    margin: 0;
  }

  .bg-logo-wrapper {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    overflow: hidden;
    z-index: 0;
  }

  .bg-logo-wrapper::before {
    content: "";
    position: absolute;
    inset: 0;
    background: url('assets/img/san_isidro.png') no-repeat center center;
    background-size: cover;
    filter: blur(8px) brightness(0.4);
    z-index: -1;
  }

  .application-section {
    position: relative;
    z-index: 1;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px 0;
  }
  /* Without this the centered container grows to its widest line and runs
     off narrow screens (phones). */
  .application-section > .container { width: 100%; }
  .logo span {
    font-size: 1.5rem;
    font-weight: bold;
    color: #fff;
    text-shadow: 1px 1px 3px rgba(0,0,0,0.7);
  }
  .logo img { width: 56px; height: 56px; object-fit: contain; }
  .logo span { white-space: nowrap; }
  .required::after { content: " *"; color: #dc3545; }

  .card {
    background-color: rgba(255, 255, 255, 0.95);
    box-shadow: 0 0 20px rgba(0,0,0,0.2);
    border-radius: 8px;
  }

  .card-title {
    font-weight: 600;
    color: #333;
  }

  h6 {
    font-weight: 600;
    color: #444;
    border-bottom: 1px solid #ddd;
    padding-bottom: 6px;
    margin-bottom: 12px;
  }

  .form-label {
    font-weight: 500;
  }

</style>

<div class="bg-logo-wrapper"></div>

<main>
  <section class="application-section">
    <div class="container">
      <div class="row justify-content-center">
        <div class="col-lg-8 col-md-10 mx-auto">

          <div class="d-flex justify-content-center pb-3">
            <a href="login.php" class="logo d-flex align-items-center gap-2 w-auto text-decoration-none">
              <img src="assets/img/san_isidro.png" alt="">
              <span>Barangay San Isidro</span>
            </a>
          </div>

          <div class="card shadow-sm">
            <div class="card-body p-3 p-md-4">

              <!-- Title -->
              <h5 class="card-title text-center">
                Deceased Regular Member Benefit Application
              </h5>
              <p class="text-center text-muted mb-4">
                Please complete the form and upload the required documents.
              </p>

              <!-- Form -->
              <form enctype="multipart/form-data" class="row g-3 needs-validation" novalidate>

                <!-- Deceased Member Info -->
                <h6 class="mt-3 text-center">Deceased Member Information</h6>

                <div class="col-12">
                  <label class="form-label required">OSCA ID Number</label>
                  <input type="text" name="osca_id" data-rule="osca" class="form-control" required>
                  <div class="invalid-feedback">Please enter OSCA ID.</div>
                </div>

                <div class="col-md-6">
                  <label class="form-label required">Deceased First Name</label>
                  <input type="text" name="deceased_first_name" data-rule="name" class="form-control" required>
                  <div class="invalid-feedback">Please enter the deceased member's first name.</div>
                </div>

                <div class="col-md-6">
                  <label class="form-label required">Deceased Last Name</label>
                  <input type="text" name="deceased_last_name" data-rule="name" class="form-control" required>
                  <div class="invalid-feedback">Please enter the deceased member's last name.</div>
                </div>

                <div class="col-md-6">
                  <label class="form-label required">Date of Birth</label>
                  <input type="date" name="dob" class="form-control" required>
                  <div class="invalid-feedback">Please enter date of birth.</div>
                </div>

                <div class="col-md-6">
                  <label class="form-label required">Date of Death</label>
                  <input type="date" name="date_of_death" class="form-control" required>
                  <div class="invalid-feedback">Please enter date of death.</div>
                </div>

                <!-- Claimant Info -->
                <h6 class="mt-4 text-center">Claimant Information</h6>

                <div class="col-md-6">
                  <label class="form-label required">Claimant First Name</label>
                  <input type="text" name="claimant_first_name" data-rule="name" class="form-control" required>
                  <div class="invalid-feedback">Please enter the claimant's first name.</div>
                </div>

                <div class="col-md-6">
                  <label class="form-label required">Claimant Last Name</label>
                  <input type="text" name="claimant_last_name" data-rule="name" class="form-control" required>
                  <div class="invalid-feedback">Please enter the claimant's last name.</div>
                </div>

                <div class="col-md-6">
                  <label class="form-label required">Relationship to Deceased</label>
                  <select name="relationship" class="form-select" required>
                    <option value="">Select</option>
                    <option>Spouse</option>
                    <option>Child</option>
                    <option>Sibling</option>
                    <option>Relative</option>
                  </select>
                  <div class="invalid-feedback">Please select relationship.</div>
                </div>

                <div class="col-md-6">
                  <label class="form-label required">Contact Number</label>
                  <input type="text" name="contact" data-rule="mobile" class="form-control" required>
                  <div class="invalid-feedback">Please enter contact number.</div>
                </div>

                <div class="col-12">
                  <label class="form-label required">Address</label>
                  <input type="text" name="address" data-rule="text" class="form-control" required>
                  <div class="invalid-feedback">Please enter address.</div>
                </div>

                <!-- Document Upload: each document can have several files (pages, front/back) -->
                <h6 class="mt-4 text-center">Required Documents</h6>
                <p class="small text-muted text-center mb-0">
                  You can add up to 5 files per document (e.g. each page, or front and back of an ID).
                  PDF, JPG, PNG, WEBP or Word, up to 5 MB each.
                </p>

                <div class="col-12" data-multi-doc>
                  <label class="form-label mb-1">Death Certificate <span class="text-danger">*</span> <span class="small text-muted">(All pages)</span></label>
                  <input type="file" name="death_certificate[]" class="form-control" multiple data-required
                         accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,application/pdf,image/*">
                  <ul class="list-group list-group-flush small mt-1" data-file-list></ul>
                  <div class="invalid-feedback d-block" data-doc-error></div>
                </div>

                <div class="col-12" data-multi-doc>
                  <label class="form-label mb-1">OSCA ID (Deceased) <span class="text-danger">*</span> <span class="small text-muted">(Front and back)</span></label>
                  <input type="file" name="osca_id_file[]" class="form-control" multiple data-required
                         accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,application/pdf,image/*">
                  <ul class="list-group list-group-flush small mt-1" data-file-list></ul>
                  <div class="invalid-feedback d-block" data-doc-error></div>
                </div>

                <div class="col-12" data-multi-doc>
                  <label class="form-label mb-1">Claimant Valid ID <span class="text-danger">*</span> <span class="small text-muted">(Front and back)</span></label>
                  <input type="file" name="claimant_id[]" class="form-control" multiple data-required
                         accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,application/pdf,image/*">
                  <ul class="list-group list-group-flush small mt-1" data-file-list></ul>
                  <div class="invalid-feedback d-block" data-doc-error></div>
                </div>

                <div class="col-12" data-multi-doc>
                  <label class="form-label mb-1">Barangay Clearance / Certificate  <span class="small text-muted">(Optional)</span></label>
                  <input type="file" name="barangay_clearance[]" class="form-control" multiple 
                         accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,application/pdf,image/*">
                  <ul class="list-group list-group-flush small mt-1" data-file-list></ul>
                  <div class="invalid-feedback d-block" data-doc-error></div>
                </div>

                <!-- Submit -->
                <div class="col-12 mt-3">
                  <div class="d-grid gap-2 d-sm-flex justify-content-sm-center">
                    <button type="submit" class="btn btn-primary btn-lg px-4">
                      <i class="bi bi-send"></i> Submit Application
                    </button>
                    <a href="login.php" class="btn btn-outline-secondary btn-lg px-4">
                      <i class="bi bi-arrow-left"></i> Back to Login
                    </a>
                  </div>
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
<script src="assets/js/deceased_application.js"></script>