// Profile photo upload / remove (templates/profile_photo_card.php)
document.addEventListener("DOMContentLoaded", () => {
  const input = document.getElementById("profilePhotoInput");
  const changeBtn = document.getElementById("profilePhotoChange");
  const removeBtn = document.getElementById("profilePhotoRemove");
  const msg = document.getElementById("profilePhotoMsg");
  if (!input || !changeBtn) return;

  const show = (text, ok) => {
    msg.textContent = text;
    msg.className = "small mt-2 " + (ok ? "text-success" : "text-danger");
  };

  // Update every picture of the logged-in user on the page (profile + top bar)
  const refresh = (url) => {
    document.querySelectorAll("[data-avatar-self]").forEach((img) => (img.src = url));
  };

  const send = async (body) => {
    changeBtn.disabled = removeBtn.disabled = true;
    try {
      const res = await fetch("../profile_photo.php", { method: "POST", body });
      const data = await res.json();
      show(data.message, data.status === "success");
      if (data.status === "success") {
        refresh(data.url);
        return true;
      }
    } catch (err) {
      show("Upload failed. Please check your connection and try again.", false);
    } finally {
      changeBtn.disabled = removeBtn.disabled = false;
    }
    return false;
  };

  changeBtn.addEventListener("click", () => input.click());

  input.addEventListener("change", async () => {
    const file = input.files[0];
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) {
      show("Photo is too large (maximum 5 MB).", false);
      input.value = "";
      return;
    }
    const body = new FormData();
    body.append("photo", file);
    if (await send(body)) removeBtn.classList.remove("d-none");
    input.value = "";
  });

  removeBtn.addEventListener("click", async () => {
    if (!confirm("Remove your profile photo?")) return;
    const body = new FormData();
    body.append("action", "remove");
    if (await send(body)) removeBtn.classList.add("d-none");
  });
});
