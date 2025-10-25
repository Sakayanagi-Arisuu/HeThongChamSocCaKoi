let feedModal;
document.addEventListener("DOMContentLoaded", () => {
  feedModal = new bootstrap.Modal(document.getElementById("feedModal"));
  loadFishOptions();
  loadFeeds();
});

async function loadFishOptions() {
  try {
    const res = await fetch(
      "http://localhost:8080/HeThongChamSocCaKoi/backend/api/customer/ponds/kois/list.php"
    );
    const kois = await res.json();

    document.getElementById("FeedFishID").innerHTML = kois
      .map(
        (k) => `<option value="${k.FishID}">${k.Name} (${k.FishID})</option>`
      )
      .join("");
  } catch (err) {
    console.error("Load fish options failed:", err);
    alert("Không thể tải danh sách cá Koi!");
  }
}

async function loadFeeds() {
  try {
    const res = await fetch(
      "http://localhost:8080/HeThongChamSocCaKoi/backend/api/customer/ponds/feeding/list.php"
    );
    const items = await res.json();

    document.getElementById("feedList").innerHTML = items
      .map(
        (f) => `
      <tr>
        <td>${f.FeedID}</td>
        <td>${f.FishName || f.FishID}</td>
        <td>${f.FeedTime}</td>
        <td>${f.FoodType}</td>
        <td>${f.Amount}</td>
        <td>
          <button class="btn btn-sm btn-warning" onclick='editFeed(${JSON.stringify(
            f
          )})'>Edit</button>
          <button class="btn btn-sm btn-danger" onclick="deleteFeed(${
            f.FeedID
          })">Del</button>
        </td>
      </tr>`
      )
      .join("");
  } catch (err) {
    console.error("Load feeds failed:", err);
    alert("Không thể tải danh sách cho ăn!");
  }
}

function showAdd() {
  document.getElementById("FeedID").value = "";
  document.getElementById("FeedTime").value = "";
  document.getElementById("FoodType").value = "";
  document.getElementById("FeedAmount").value = "";
  document.getElementById("feedTitle").innerText = "Add Feed";
  feedModal.show();
}

function editFeed(f) {
  document.getElementById("FeedID").value = f.FeedID;
  document.getElementById("FeedFishID").value = f.FishID;
  document.getElementById("FeedTime").value = new Date(f.FeedTime)
    .toISOString()
    .slice(0, 16);
  document.getElementById("FoodType").value = f.FoodType;
  document.getElementById("FeedAmount").value = f.Amount;
  document.getElementById("feedTitle").innerText = "Edit Feed";
  feedModal.show();
}

async function saveFeed() {
  const data = {
    FeedID: document.getElementById("FeedID").value,
    FishID: parseInt(document.getElementById("FeedFishID").value || 0),
    FeedTime: document.getElementById("FeedTime").value,
    FoodType: document.getElementById("FoodType").value,
    Amount: parseFloat(document.getElementById("FeedAmount").value || 0),
  };

  const endpoint = data.FeedID
    ? "edit.php"
    : "add.php";

  const url = `http://localhost:8080/HeThongChamSocCaKoi/backend/api/customer/ponds/feeding/${endpoint}`;

  try {
    await fetch(url, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(data),
    });

    alert("Lưu thành công!");
    feedModal.hide();
    loadFeeds();
  } catch (err) {
    console.error("Save feed failed:", err);
    alert("Không thể lưu thông tin cho ăn!");
  }
}

async function deleteFeed(id) {
  if (!confirm("Delete feed?")) return;

  try {
    await fetch(
      `http://localhost:8080/HeThongChamSocCaKoi/backend/api/customer/ponds/feeding/delete.php?FeedID=${id}`
    );
    alert("Đã xóa bản ghi!");
    loadFeeds();
  } catch (err) {
    console.error("Delete feed failed:", err);
    alert("Không thể xóa bản ghi!");
  }
}
