/*
 * Payment receipt modal with Print and Save.
 *   showReceipt('monthly', 12)            // from a page in member/, treasurer/, ...
 *   <button data-receipt="monthly:12">    // or any element with data-receipt
 * Data comes from ../receipt_data.php.
 */
(function () {
  if (window.showReceipt) return;

  const LOGO = "../assets/img/san_isidro.png";
  const HTML2CANVAS = "https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js";
  const esc = (v) => String(v ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));

  // Receipt styles: used in the modal, the print window and the saved image
  const CSS = `
    .si-receipt{font-family:Arial,Helvetica,sans-serif;color:#222;background:#fff;width:100%;max-width:420px;margin:0 auto;padding:22px 24px;border:1px solid #d6dbe4;border-radius:6px}
    .si-receipt .hd{text-align:center;border-bottom:2px dashed #b8c0cc;padding-bottom:12px;margin-bottom:12px}
    .si-receipt .hd img{width:56px;height:56px;object-fit:contain}
    .si-receipt .org{font-weight:700;font-size:16px;margin-top:4px}
    .si-receipt .sub{font-size:12px;color:#555}
    .si-receipt .ttl{font-weight:700;letter-spacing:.12em;margin-top:8px;font-size:13px}
    .si-receipt table{width:100%;border-collapse:collapse;font-size:13px}
    .si-receipt td{padding:5px 0;vertical-align:top}
    .si-receipt td.k{color:#666;width:42%}
    .si-receipt td.v{text-align:right;font-weight:600}
    .si-receipt .amt{border-top:2px dashed #b8c0cc;border-bottom:2px dashed #b8c0cc;margin:12px 0;padding:10px 0;display:flex;justify-content:space-between;align-items:center}
    .si-receipt .amt span{font-size:13px;color:#666}
    .si-receipt .amt b{font-size:22px}
    .si-receipt .ft{text-align:center;font-size:11px;color:#777;margin-top:10px}
    .si-receipt .paid{display:inline-block;border:2px solid #198754;color:#198754;font-weight:700;padding:1px 10px;border-radius:4px;font-size:12px;letter-spacing:.1em}
    .si-receipt{position:relative;overflow:hidden}
    .si-receipt .void-stamp{position:absolute;top:38%;left:50%;transform:translate(-50%,-50%) rotate(-24deg);border:6px solid rgba(220,53,69,.75);color:rgba(220,53,69,.75);font-size:64px;font-weight:900;letter-spacing:.15em;padding:0 18px;border-radius:10px;pointer-events:none}
    .si-receipt .void-box{border:1px solid #f1aeb5;background:#f8d7da;color:#842029;border-radius:4px;padding:8px 10px;font-size:12px;margin-top:10px;text-align:left}
    .si-receipt .void-tag{display:inline-block;border:2px solid #dc3545;color:#dc3545;font-weight:700;padding:1px 10px;border-radius:4px;font-size:12px;letter-spacing:.1em}`;

  function receiptHtml(r) {
    const row = (k, v) => (v ? `<tr><td class="k">${esc(k)}</td><td class="v">${esc(v)}</td></tr>` : "");
    const ref = { membership: "MF", monthly: "MD", regional: "RF", mortuary: "MC" }[r.type] + "-" + String(r.id).padStart(6, "0");
    return `
      <div class="si-receipt">
        ${r.voided ? '<div class="void-stamp">VOID</div>' : ""}
        <div class="hd">
          <img src="${LOGO}" alt="" crossorigin="anonymous">
          <div class="org">Barangay San Isidro</div>
          <div class="sub">Senior Citizens Association</div>
          <div class="ttl">PAYMENT RECEIPT</div>
        </div>
        <table>
          ${row("Receipt No.", r.receipt_no)}
          ${row("Date Paid", r.paid_at)}
          ${row("Received From", r.member || "—")}
          ${row("OSCA ID", r.osca_id)}
          ${row("Chapter", r.chapter)}
          ${row("Payment For", r.fee + (r.period ? " — " + r.period : ""))}
          ${r.type === "mortuary" ? row("Method", r.method) : ""}
          ${r.type === "mortuary" && r.reference_no && r.reference_no !== r.receipt_no ? row("Reference No.", r.reference_no) : ""}
        </table>
        <div class="amt"><span>AMOUNT PAID</span><b>&#8369;${esc(r.amount)}</b></div>
        <table>
          ${row("Status", r.status)}
          ${row("Received By", r.recorded_by)}
        </table>
        ${r.voided ? `<div class="void-box"><b>VOIDED</b> ${esc(r.voided_at)}${r.voided_by ? " by " + esc(r.voided_by) : ""}<br>Reason: ${esc(r.void_reason || "—")}</div>` : ""}
        <div class="ft">${r.voided ? '<span class="void-tag">VOID</span>' : '<span class="paid">PAID</span>'}<br><br>
          Reference ${esc(ref)} &middot; Printed ${esc(new Date().toLocaleString())}<br>
          Thank you! Please keep this receipt.</div>
      </div>`;
  }

  let modal, bsModal, current;

  function ensureModal() {
    if (modal) return;
    const style = document.createElement("style");
    style.textContent = CSS;
    document.head.appendChild(style);

    modal = document.createElement("div");
    modal.className = "modal fade";
    modal.tabIndex = -1;
    modal.innerHTML = `
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title"><i class="bi bi-receipt"></i> Payment Receipt</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body bg-light" data-body></div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-danger me-auto d-none" data-act="void"><i class="bi bi-x-octagon"></i> Void</button>
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            <button type="button" class="btn btn-outline-primary" data-act="save"><i class="bi bi-download"></i> Save</button>
            <button type="button" class="btn btn-primary" data-act="print"><i class="bi bi-printer"></i> Print</button>
          </div>
        </div>
      </div>`;
    document.body.appendChild(modal);
    bsModal = new bootstrap.Modal(modal);
    modal.addEventListener("click", (e) => {
      const act = e.target.closest("[data-act]");
      if (!act || !current) return;
      if (act.dataset.act === "print") printReceipt(current, act);
      else if (act.dataset.act === "save") saveReceipt(current, act);
      else if (act.dataset.act === "void") voidReceipt(current, act);
    });
  }

  function printReceipt(r) {
    const w = window.open("", "_blank", "width=520,height=720");
    if (!w) return alert("Please allow pop-ups to print the receipt.");
    w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>Receipt ${esc(r.receipt_no)}</title>
      <base href="${location.href}"><style>${CSS} body{margin:16px} @media print{body{margin:0}.si-receipt{border:none}}</style></head>
      <body>${receiptHtml(r)}<script>window.onload=function(){window.focus();window.print();setTimeout(function(){window.close()},300)};<\/script></body></html>`);
    w.document.close();
  }

  function loadScript(src) {
    return new Promise((ok, fail) => {
      if (window.html2canvas) return ok();
      const s = document.createElement("script");
      s.src = src; s.onload = ok; s.onerror = fail;
      document.head.appendChild(s);
    });
  }

  // Save as a PNG image (easy to send by Messenger / SMS / email)
  async function saveReceipt(r, btn) {
    const label = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving...';
    try {
      await loadScript(HTML2CANVAS);
      const node = modal.querySelector(".si-receipt");
      const canvas = await window.html2canvas(node, { scale: 2, backgroundColor: "#ffffff", useCORS: true });
      const a = document.createElement("a");
      a.download = "receipt-" + String(r.receipt_no || r.id).replace(/[^A-Za-z0-9_-]+/g, "_") + ".png";
      a.href = canvas.toDataURL("image/png");
      document.body.appendChild(a); a.click(); a.remove();
    } catch (e) {
      // No internet for the image tool: the print window can save a PDF instead
      alert('Could not save the image. Use Print and choose "Save as PDF" as the printer.');
    } finally {
      btn.disabled = false;
      btn.innerHTML = label;
    }
  }

  // Void: reason required; the payment is kept and marked VOID
  async function voidReceipt(r, btn) {
    const res = await Swal.fire({
      icon: "warning", title: "Void this payment?",
      html: "<b>" + esc(r.fee) + "</b> &middot; &#8369;" + esc(r.amount) + (r.receipt_no ? " &middot; Receipt " + esc(r.receipt_no) : "") +
            "<br><small>The payment is kept but marked VOID and no longer counts as paid. This cannot be undone.</small>",
      input: "text", inputLabel: "Reason", inputPlaceholder: "e.g. Wrong member / duplicate entry / wrong amount",
      showCancelButton: true, confirmButtonText: "Void payment", confirmButtonColor: "#dc3545",
      inputValidator: (v) => (!v || !v.trim() ? "Please give a reason." : null),
    });
    if (!res.isConfirmed) return;
    btn.disabled = true;
    try {
      const out = await fetch("../void_payment.php", {
        method: "POST", body: new URLSearchParams({ type: r.type, id: r.id, reason: res.value.trim() }),
      }).then((x) => x.json());
      if (out.status !== "success") throw new Error(out.message);
      await window.showReceipt(r.type, r.id);           // show it with the VOID stamp
      window.dispatchEvent(new CustomEvent("payment:voided", { detail: { type: r.type, id: r.id } }));
    } catch (e) {
      btn.disabled = false;
      Swal.fire("Not voided", e.message || "Network error. Please try again.", "error");
    }
  }

  window.showReceipt = async function (type, id) {
    ensureModal();
    const body = modal.querySelector("[data-body]");
    current = null;
    body.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary"></div></div>';
    modal.querySelectorAll("[data-act]").forEach((b) => (b.disabled = true));
    bsModal.show();
    try {
      const res = await fetch("../receipt_data.php?type=" + encodeURIComponent(type) + "&id=" + encodeURIComponent(id));
      const data = await res.json();
      if (data.status !== "success") throw new Error(data.message || "Receipt not found.");
      current = data.receipt;
      body.innerHTML = receiptHtml(current);
      modal.querySelectorAll("[data-act]").forEach((b) => (b.disabled = false));
      modal.querySelector('[data-act="void"]').classList.toggle("d-none", !current.can_void);
    } catch (e) {
      body.innerHTML = '<div class="alert alert-danger mb-0">' + esc(e.message || "Could not load the receipt.") + "</div>";
    }
  };

  // Any element with data-receipt="type:id" opens the receipt
  document.addEventListener("click", (e) => {
    const el = e.target.closest("[data-receipt]");
    if (!el) return;
    e.preventDefault();
    const [type, id] = el.dataset.receipt.split(":");
    window.showReceipt(type, id);
  });
})();
