document.addEventListener("DOMContentLoaded", () => {
    fetchApprovedDeceased();
});

function fetchApprovedDeceased() {
    fetch("../member/transaction/php/fetch_approved_deceased.php")
      .then((response) => response.json())
      .then((data) => {
        const tbody = document.querySelector("#approvedTable tbody");
        tbody.innerHTML = "";

        if (data.length === 0) {
          tbody.innerHTML = `
                    <tr>
                        <td colspan="4" class="text-center text-muted">
                            No approved records found
                        </td>
                    </tr>
                `;
          return;
        }



        data.forEach((row, index) => {
          // Convert created_at into a JS Date object
          const createdAt = new Date(row.created_at);

          // Format: Month name + day number (e.g., December 15)
          const options = { month: "long", day: "numeric" };
          const formattedDate = createdAt.toLocaleDateString("en-US", options);

          // textContent (not innerHTML) so names from the database are shown
          // as text and can never run as HTML/script.
          const tr = document.createElement("tr");
          [index + 1, row.fullname ?? "Unknown", row.osca_id, formattedDate].forEach((value) => {
            const td = document.createElement("td");
            td.textContent = value;
            tr.appendChild(td);
          });
          tbody.appendChild(tr);
        });


      })
      .catch((error) => {
        console.error("Fetch error:", error);
      });
}
