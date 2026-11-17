document.addEventListener("DOMContentLoaded", () => {
  // Handle both acceptForm and declineForm
  document
    .querySelectorAll("form[id^='acceptForm'], form[id^='declineForm']")
    .forEach((form) => {
      form.addEventListener("submit", function (e) {
        e.preventDefault(); // 🚫 stop normal submit

        const formData = new FormData(this);

        fetch("../president/transaction/php/membership_transaction.php", {
          method: "POST",
          body: formData,
        })
          .then((res) => res.json())
          .then((data) => {
            if (data.status === "success") {
              alert(data.message);

              // Reload so the decided request leaves the Pending list
              // (used by both the president and treasurer pages).
              location.reload();
            } else {
              alert(data.message);
            }
          })
          .catch((err) => {
            alert("Error: " + err.message);
          });
      });
    });
});
