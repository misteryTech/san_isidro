// Staff List: Edit button fills the Edit modal; Save sends it to update_staff.php
document.addEventListener("DOMContentLoaded", () => {
  const modalEl = document.getElementById("editModal");
  const form = document.getElementById("editForm");
  if (!modalEl || !form) return;
  const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

  document.addEventListener("click", (event) => {
    const btn = event.target.closest(".edit-staff");
    if (!btn) return;
    const data = JSON.parse(btn.dataset.staff);

    form.reset();
    form.classList.remove("was-validated");
    for (const [key, value] of Object.entries(data)) {
      const field = form.elements[key];
      if (field && key !== "password") field.value = value ?? "";
    }
    // Own account: position and status are locked (server enforces this too)
    form.elements.position.disabled = data.self;
    form.elements.status.disabled = data.self;
    document.getElementById("editSelfNote").classList.toggle("d-none", !data.self);
    form.querySelectorAll("input[data-rule]").forEach((i) => i.dispatchEvent(new Event("input")));
    modal.show();
  });

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (!form.checkValidity()) {
      form.classList.add("was-validated");
      Swal.fire({ icon: "warning", title: "Invalid Form", text: "Please fill in all required fields correctly." });
      return;
    }

    const body = new FormData(form);
    // Disabled selects are not sent; the server keeps the current values for them.
    if (form.elements.position.disabled) body.set("position", form.elements.position.value);
    if (form.elements.status.disabled) body.set("status", form.elements.status.value);

    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      const res = await fetch("transaction/php/update_staff.php", { method: "POST", body });
      const data = await res.json().catch(() => ({}));
      if (res.ok && data.success) {
        modal.hide();
        Swal.fire({ icon: "success", title: data.message, timer: 1600, showConfirmButton: false }).then(() => location.reload());
      } else {
        Swal.fire({ icon: "error", title: "Not saved", text: data.message || "Unable to save changes." });
      }
    } catch (err) {
      Swal.fire({ icon: "warning", title: "Network Error", text: err.message });
    } finally {
      submit.disabled = false;
    }
  });
});
