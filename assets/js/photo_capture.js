/*
 * Camera / upload photo picker.
 *
 * Works on any element with [data-photo-capture] that contains:
 *   input[type=file][data-pc-input]   the field sent with the form
 *   [data-pc-camera]                  "Take photo" button
 *   [data-pc-upload]  (optional)      "Upload" button
 *   [data-pc-clear]   (optional)      "Remove" button
 *   img[data-pc-preview] (optional)   preview
 *   [data-pc-msg]     (optional)      status text
 *
 * The captured photo is put into the file input (as a 600x600 JPEG) and a
 * "change" event is fired, so pages that upload on change (My Profile) work too.
 *
 * Browsers only allow the camera on https:// or localhost. Where a live
 * camera isn't available, "Take photo" falls back to the phone's own camera
 * app (or a file picker on a computer).
 */
(function () {
  if (window.__photoCaptureLoaded) return;
  window.__photoCaptureLoaded = true;

  const SIZE = 600;
  const MAX_BYTES = 5 * 1024 * 1024;
  const canStream = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia) && window.isSecureContext;

  function setup(box) {
    if (box.__pc) return;
    box.__pc = true;

    const input = box.querySelector("[data-pc-input]");
    const camBtn = box.querySelector("[data-pc-camera]");
    const upBtn = box.querySelector("[data-pc-upload]");
    const clearBtn = box.querySelector("[data-pc-clear]");
    const preview = box.querySelector("[data-pc-preview]");
    const msg = box.querySelector("[data-pc-msg]");
    if (!input || !camBtn) return;

    let stream = null;
    let facing = "user";
    let previewUrl = null;

    const say = (text, ok) => {
      if (!msg) return;
      msg.textContent = text || "";
      msg.className = "small mt-1 " + (ok ? "text-success" : "text-danger");
    };

    // ---- live camera panel (built once, shown under the buttons) ----
    const panel = document.createElement("div");
    panel.className = "mt-2 d-none";
    panel.innerHTML =
      '<div class="position-relative d-inline-block bg-dark rounded" style="max-width:100%">' +
      '  <video playsinline autoplay muted class="rounded d-block" style="width:320px;max-width:100%;aspect-ratio:1/1;object-fit:cover;"></video>' +
      "</div>" +
      '<div class="d-flex gap-2 mt-2 flex-wrap">' +
      '  <button type="button" class="btn btn-success btn-sm" data-act="snap"><i class="bi bi-camera-fill"></i> Capture</button>' +
      '  <button type="button" class="btn btn-outline-secondary btn-sm" data-act="switch"><i class="bi bi-arrow-repeat"></i> Switch camera</button>' +
      '  <button type="button" class="btn btn-outline-secondary btn-sm" data-act="cancel">Cancel</button>' +
      "</div>";
    box.appendChild(panel);
    const video = panel.querySelector("video");

    // Fallback for when a live stream isn't possible: the device camera app
    const nativeCam = document.createElement("input");
    nativeCam.type = "file";
    nativeCam.accept = "image/*";
    nativeCam.setAttribute("capture", "user");
    nativeCam.hidden = true;
    box.appendChild(nativeCam);

    const stop = () => {
      if (stream) stream.getTracks().forEach((t) => t.stop());
      stream = null;
      video.srcObject = null;
      panel.classList.add("d-none");
    };

    const start = async () => {
      stop();
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: facing, width: { ideal: 1280 }, height: { ideal: 1280 } },
          audio: false,
        });
        video.srcObject = stream;
        // mirror the front camera so it feels like a mirror
        video.style.transform = facing === "user" ? "scaleX(-1)" : "";
        panel.classList.remove("d-none");
        say("Position the face in the frame, then press Capture.", true);
      } catch (err) {
        stop();
        if (err && (err.name === "NotAllowedError" || err.name === "SecurityError")) {
          say("Camera permission was blocked. Allow the camera in the browser settings, or use Upload.", false);
        } else if (err && (err.name === "NotFoundError" || err.name === "OverconstrainedError")) {
          say("No camera was found on this device. Use Upload instead.", false);
        } else {
          say("The camera could not be started. Use Upload instead.", false);
        }
      }
    };

    // Put a File into the real input and update the preview
    const useFile = (file, fromCamera) => {
      const dt = new DataTransfer();
      dt.items.add(file);
      input.files = dt.files;
      showPreview(file);
      say(fromCamera ? "Photo captured." : "Photo selected.", true);
      input.dispatchEvent(new Event("change", { bubbles: true }));
    };

    const showPreview = (file) => {
      if (!preview) return;
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      previewUrl = file ? URL.createObjectURL(file) : null;
      preview.src = previewUrl || preview.dataset.pcDefault || preview.src;
      if (clearBtn) clearBtn.classList.toggle("d-none", !file);
    };

    const snap = () => {
      const w = video.videoWidth, h = video.videoHeight;
      if (!w || !h) return say("The camera is still starting, try again.", false);
      const side = Math.min(w, h); // centre square crop
      const canvas = document.createElement("canvas");
      canvas.width = canvas.height = SIZE;
      const ctx = canvas.getContext("2d");
      if (facing === "user") { ctx.translate(SIZE, 0); ctx.scale(-1, 1); } // save what the user saw
      ctx.drawImage(video, (w - side) / 2, (h - side) / 2, side, side, 0, 0, SIZE, SIZE);
      canvas.toBlob((blob) => {
        if (!blob) return say("Could not capture the photo. Try again.", false);
        stop();
        useFile(new File([blob], "camera-photo.jpg", { type: "image/jpeg" }), true);
      }, "image/jpeg", 0.85);
    };

    // ---- buttons ----
    camBtn.addEventListener("click", () => (canStream ? start() : nativeCam.click()));
    panel.addEventListener("click", (e) => {
      const act = e.target.closest("[data-act]");
      if (!act) return;
      if (act.dataset.act === "snap") snap();
      if (act.dataset.act === "cancel") { stop(); say(""); }
      if (act.dataset.act === "switch") { facing = facing === "user" ? "environment" : "user"; start(); }
    });
    nativeCam.addEventListener("change", () => {
      const f = nativeCam.files[0];
      nativeCam.value = "";
      if (f) checkAndUse(f, true);
    });

    if (upBtn) {
      // The real input is used by the "Upload" button; picking a file there
      // fires its own change event, so only the preview needs updating.
      upBtn.addEventListener("click", () => input.click());
      input.addEventListener("change", () => {
        const f = input.files[0];
        if (f && f.size > MAX_BYTES) {
          say("Photo is too large (maximum 5 MB).", false);
          input.value = "";
          return showPreview(null);
        }
        showPreview(f || null);
      });
    }

    const checkAndUse = (f, fromCamera) => {
      if (f.size > MAX_BYTES) return say("Photo is too large (maximum 5 MB).", false);
      useFile(f, fromCamera);
    };

    if (clearBtn) {
      clearBtn.addEventListener("click", () => {
        input.value = "";
        showPreview(null);
        say("");
      });
    }

    // Reset with the form (after a successful registration), stop camera on leave
    const form = box.closest("form");
    if (form) form.addEventListener("reset", () => { stop(); showPreview(null); say(""); });
    const modal = box.closest(".modal");
    if (modal) modal.addEventListener("hidden.bs.modal", stop);
    window.addEventListener("pagehide", stop);
  }

  const init = () => document.querySelectorAll("[data-photo-capture]").forEach(setup);
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();
