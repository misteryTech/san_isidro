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
    .si-receipt .paid{display:inline-block;border:2px solid #198754;color:#198754;font-weight:700;padding:1px 10px;border-radius:4px;font-size:12px;letter-spacing:.1em}`;

  function receiptHtml(r) {
    const row = (k, v) => (v ? `<tr><td class="k">${esc(k)}</td><td class="v">${esc(v)}</td></tr>` : "");
    const ref = { membership: "MF", monthly: "MD", regional: "RF" }[r.type] + "-" + String(r.id).padStart(6, "0");
    return `
      <div class="si-receipt">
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
        </table>
        <div class="amt"><span>AMOUNT PAID</span><b>&#8369;${esc(r.amount)}</b></div>
        <table>
          ${row("Status", r.status)}
          ${row("Received By", r.recorded_by)}
        </table>
        <div class="ft"><span class="paid">PAID</span><br><br>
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
      if (act && current) (act.dataset.act === "print" ? printReceipt : saveReceipt)(current, act);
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
