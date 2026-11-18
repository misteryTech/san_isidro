// Death-benefit application (assistance_page.php)
// Each document accepts several files: picking files ADDS them to that
// document's list (instead of replacing), and each file can be removed.
document.addEventListener("DOMContentLoaded", function () {
  const form = document.querySelector("form");
  const MAX_FILES = 5;                    // per document
  const MAX_FILE = 5 * 1024 * 1024;       // per file
  const MAX_TOTAL = 30 * 1024 * 1024;     // whole application (server limit is higher)
  const OK_EXT = ["pdf", "jpg", "jpeg", "png", "webp", "doc", "docx"];
  const docs = [...form.querySelectorAll("[data-multi-doc]")];

  const sizeText = (b) => (b >= 1048576 ? (b / 1048576).toFixed(1) + " MB" : Math.max(1, Math.round(b / 1024)) + " KB");

  docs.forEach((box) => {
    const input = box.querySelector('input[type="file"]');
    const list = box.querySelector("[data-file-list]");
    const error = box.querySelector("[data-doc-error]");
    box.files = [];

    const render = () => {
      // keep the real input in sync so FormData sends exactly these files
      const dt = new DataTransfer();
      box.files.forEach((f) => dt.items.add(f));
      input.files = dt.files;

      list.innerHTML = "";
      box.files.forEach((f, i) => {
        const li = document.createElement("li");
        li.className = "list-group-item d-flex justify-content-between align-items-center px-2 py-1";
        const name = document.createElement("span");
        name.className = "text-truncate me-2";
        name.textContent = (i + 1) + ". " + f.name + " (" + sizeText(f.size) + ")";
        const rm = document.createElement("button");
        rm.type = "button";
        rm.className = "btn btn-sm btn-link text-danger p-0";
        rm.setAttribute("aria-label", "Remove " + f.name);
        rm.innerHTML = '<i class="bi bi-x-circle"></i> Remove';
        rm.addEventListener("click", () => { box.files.splice(i, 1); error.textContent = ""; render(); });
        li.append(name, rm);
        list.appendChild(li);
      });
    };

    input.addEventListener("change", () => {
      const picked = [...input.files];
      const problems = [];
      for (const f of picked) {
        const ext = (f.name.split(".").pop() || "").toLowerCase();
        if (!OK_EXT.includes(ext)) problems.push(f.name + ": file type not allowed");
        else if (f.size > MAX_FILE) problems.push(f.name + ": larger than 5 MB");
        else if (box.files.length >= MAX_FILES) { problems.push("Only " + MAX_FILES + " files per document"); break; }
        else if (!box.files.some((g) => g.name === f.name && g.size === f.size)) box.files.push(f);
      }
      error.textContent = problems.join(" · ");
      render();
    });

    box.reset = () => { box.files = []; error.textContent = ""; render(); };
  });

  form.addEventListener("submit", function (e) {
    e.preventDefault();

    // Text fields first (the form is novalidate), then documents
    let ok = form.checkValidity(), total = 0;
    form.classList.add("was-validated");
    docs.forEach((box) => {
      const err = box.querySelector("[data-doc-error]");
      total += box.files.reduce((s, f) => s + f.size, 0);
      if (box.querySelector("[data-required]") && box.files.length === 0) {
        err.textContent = "Please add at least one file.";
        ok = false;
      }
    });
    if (total > MAX_TOTAL) {
      alert("The files are too large together (" + sizeText(total) + "). Please keep the total under 30 MB, e.g. by using smaller photos.");
      return;
    }
    if (!ok) {
      form.querySelector("[data-doc-error]:not(:empty)")?.scrollIntoView({ behavior: "smooth", block: "center" });
      return;
    }

    const btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    const label = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Uploading...';

    fetch("assets/js/transaction/submit_deceased_documents.php", { method: "POST", body: new FormData(form) })
      .then((res) => res.json())
      .then((data) => {
        alert(data.message);
        if (data.status) {
          form.reset();
          docs.forEach((box) => box.reset());
        }
      })
      .catch((err) => {
        console.error(err);
        alert("Something went wrong. Please try again.");
      })
      .finally(() => {
        btn.disabled = false;
        btn.innerHTML = label;
      });
  });
});
