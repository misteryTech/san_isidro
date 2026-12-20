/*
 * Input rules for registration forms. Add data-rule="name|osca|text|mobile"
 * to an input. Characters that aren't allowed are removed as you type (with
 * a short note), and the field is marked invalid until it matches, so the
 * form's normal validity check blocks submission.
 * The server applies the same rules (includes/validate.php).
 */
(function () {
  if (window.__inputRulesLoaded) return;
  window.__inputRulesLoaded = true;

  const RULES = {
    name: {
      re: /^\p{L}[\p{L} .'\-]*$/u, strip: /[^\p{L} .'\-]/gu, max: 50,
      msg: "Letters, spaces, period (.), hyphen (-) and apostrophe (') only.",
    },
    osca: {
      re: /^[A-Za-z0-9][A-Za-z0-9\/\-_ ]*$/, strip: /[^A-Za-z0-9\/\-_ ]/g, max: 30,
      msg: "Letters, numbers, slash (/), hyphen (-) and underscore (_) only.",
    },
    text: {
      re: /^[\p{L}\p{N} .,'#\/()\-]*$/u, strip: /[^\p{L}\p{N} .,'#\/()\-]/gu, max: 150,
      msg: "Letters, numbers, spaces and . , - ' # / ( ) only.",
    },
    mobile: {
      re: /^09\d{9}$/, strip: /\D/g, max: 11,
      msg: "Mobile number must be 11 digits and start with 09 (e.g. 09171234567).",
    },
  };

  // Message shown under the field (uses the field's .invalid-feedback when present)
  function feedbackFor(input) {
    const wrap = input.closest(".input-group") || input;
    let fb = wrap.parentElement.querySelector(".invalid-feedback");
    if (!fb) {
      fb = document.createElement("div");
      fb.className = "invalid-feedback";
      wrap.insertAdjacentElement("afterend", fb);
    }
    if (!fb.dataset.original) fb.dataset.original = fb.textContent;
    return fb;
  }

  function hint(input, text) {
    let h = input.parentElement.querySelector(".rule-hint");
    if (!h) {
      h = document.createElement("div");
      h.className = "rule-hint form-text text-danger";
      (input.closest(".input-group") || input).insertAdjacentElement("afterend", h);
    }
    h.textContent = text;
    clearTimeout(h.__t);
    h.__t = setTimeout(() => (h.textContent = ""), 3000);
  }

  // atSubmit: also flag required fields that are still empty
  function check(input, atSubmit) {
    const rule = RULES[input.dataset.rule];
    const value = input.value.trim();
    const fb = feedbackFor(input);
    if (value === "") {
      // Spaces only would satisfy "required", so treat them as empty here
      const missing = input.required && (atSubmit === true || input.value !== "");
      input.setCustomValidity(missing ? "This field is required." : "");
      input.classList.toggle("is-invalid", missing);
      fb.textContent = fb.dataset.original || "This field is required.";
      return;
    }
    const ok = rule.re.test(value) && value.length <= rule.max;
    input.setCustomValidity(ok ? "" : rule.msg);
    input.classList.toggle("is-invalid", !ok); // red border + message, even on novalidate forms
    if (!ok) fb.textContent = rule.msg;
  }

  function setup(input) {
    const rule = RULES[input.dataset.rule];
    if (!rule || input.__rule) return;
    input.__rule = true;
    input.maxLength = rule.max;
    if (input.dataset.rule === "mobile") {
      input.type = "text";
      input.inputMode = "numeric";
      input.autocomplete = "tel";
      if (!input.placeholder) input.placeholder = "09XXXXXXXXX";
    }

    input.addEventListener("input", () => {
      const cleaned = input.value.replace(rule.strip, "").slice(0, rule.max);
      if (cleaned !== input.value) {
        const pos = input.selectionStart - (input.value.length - cleaned.length);
        input.value = cleaned;
        try { input.setSelectionRange(pos, pos); } catch (e) {}
        hint(input, input.dataset.rule === "mobile" ? "Numbers only, 11 digits." : "Special characters are not allowed here.");
      }
      check(input);
    });
    input.addEventListener("blur", () => check(input));
    check(input);
  }

  function init() {
    document.querySelectorAll("input[data-rule]").forEach(setup);
    // re-check right before submit (covers autofill / pasted values)
    document.querySelectorAll("form").forEach((form) => {
      // Capture phase: runs before the page's own submit handler, so a field
      // that breaks its rule stops the submit even on forms marked novalidate
      // (e.g. Edit Profile). Other checks are left to the page and the server.
      form.addEventListener("submit", (e) => {
        const fields = [...form.querySelectorAll("input[data-rule]")];
        fields.forEach((i) => check(i, true));
        const bad = fields.find((i) => i.validity.customError);
        if (bad) {
          e.preventDefault();
          e.stopImmediatePropagation();
          form.classList.add("was-validated"); // show the other missing fields too
          bad.focus();
        }
      }, true);
      // after a successful registration the form is reset: clear old errors
      form.addEventListener("reset", () => setTimeout(() => form.querySelectorAll("input[data-rule]").forEach((i) => check(i))));
    });
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();
