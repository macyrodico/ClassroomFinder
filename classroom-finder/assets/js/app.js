function showAlert(el, message, isError = false) {
  el.textContent = message;
  el.className = `alert show ${isError ? 'error' : 'success'}`;
}

function getTodayDateString() {
  const now = new Date();
  const yyyy = now.getFullYear();
  const mm = String(now.getMonth() + 1).padStart(2, '0');
  const dd = String(now.getDate()).padStart(2, '0');
  return `${yyyy}-${mm}-${dd}`;
}

// Block past dates on the date picker immediately
const scheduleDateInput = document.getElementById('scheduleDateInput');
if (scheduleDateInput) {
  scheduleDateInput.min = getTodayDateString();
}

async function loadRooms() {
  const grid = document.getElementById('roomsGrid');
  const select = document.getElementById('reserveRoomSelect');
  const alertEl = document.getElementById('roomsAlert');

  try {
    const res = await fetch('api/rooms.php');
    if (!res.ok) {
      throw new Error(`HTTP ${res.status}`);
    }
    const data = await res.json();
    grid.innerHTML = '';
    select.innerHTML = '';

    (data.rooms || []).forEach((room) => {
      const opt = document.createElement('option');
      opt.value = room.id;
      opt.textContent = `Room ${room.room_code} — Floor ${room.floor_number} (${room.status})`;
      select.appendChild(opt);

      const tile = document.createElement('div');
      tile.className = 'room-tile';
      tile.innerHTML = `
        <div class="room-header">
          <span class="room-code">Room ${room.room_code}</span>
          <span class="badge badge-${room.status.replace(/\s+/g, '-')}">${room.status}</span>
        </div>
        <div style="font-size:0.84rem; color:var(--text-muted);">Floor ${room.floor_number} • Cap: ${room.capacity}</div>
        <select aria-label="Change status for Room ${room.room_code}" data-room-id="${room.id}" class="room-status-select">
          ${['Vacant', 'Scheduled', 'Reserved', 'Checked-In']
            .map((st) => `<option value="${st}" ${st === room.status ? 'selected' : ''}>${st}</option>`)
            .join('')}
        </select>
      `;
      grid.appendChild(tile);
    });

    document.querySelectorAll('.room-status-select').forEach((sel) => {
      sel.addEventListener('change', async (e) => {
        const roomId = Number(e.target.dataset.roomId);
        const status = e.target.value;
        const r = await fetch('api/rooms.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ room_id: roomId, status }),
        });
        const out = await r.json();
        if (!r.ok) {
          showAlert(alertEl, out.error || 'Failed to update status.', true);
        } else {
          showAlert(alertEl, out.message, false);
          loadRooms();
        }
      });
    });
  } catch (err) {
    showAlert(alertEl, 'Could not load rooms from server. Check XAMPP Apache/MySQL.', true);
  }
}

async function loadEquipmentLogs() {
  const tbody = document.getElementById('equipmentTableBody');
  try {
    const res = await fetch('api/equipment.php');
    if (!res.ok) {
      throw new Error(`HTTP ${res.status}`);
    }
    const data = await res.json();
    tbody.innerHTML = '';

    if (!data.logs || data.logs.length === 0) {
      tbody.innerHTML = `
        <tr>
          <td colspan="6" style="text-align:center; color:var(--text-muted);">
            No equipment checkout logs yet. Borrow a Remote or HDMI above to log one.
          </td>
        </tr>
      `;
      return;
    }

    data.logs.forEach((row) => {
      const tr = document.createElement('tr');
      tr.innerHTML = `
        <td>${row.item_name}</td>
        <td>${row.borrower_name}</td>
        <td>Room ${row.room_code}</td>
        <td>${row.quantity}</td>
        <td>${row.state}</td>
        <td>
          ${
            row.state === 'Checked-Out'
              ? `<button type="button" class="secondary return-btn" data-id="${row.id}">Mark Returned</button>`
              : 'Returned'
          }
        </td>
      `;
      tbody.appendChild(tr);
    });

    document.querySelectorAll('.return-btn').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const r = await fetch('api/equipment.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'return', log_id: Number(btn.dataset.id) }),
        });
        const out = await r.json();
        if (r.ok) {
          loadEquipmentLogs();
        } else {
          alert(out.error || 'Could not update equipment.');
        }
      });
    });
  } catch (err) {
    tbody.innerHTML = `
      <tr>
        <td colspan="6" style="text-align:center; color:#6e1224;">
          Unable to load equipment logs from server.
        </td>
      </tr>
    `;
  }
}

document.getElementById('reserveForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertEl = document.getElementById('reserveAlert');
  const formData = new FormData(e.target);
  const selectedDate = formData.get('schedule_date');
  const start = formData.get('start_time');
  const end = formData.get('end_time');

  if (selectedDate < getTodayDateString()) {
    showAlert(alertEl, 'Past dates cannot be selected for room reservations.', true);
    return;
  }

  if (start >= end) {
    showAlert(alertEl, 'End time must be later than start time.', true);
    return;
  }

  const res = await fetch('api/reserve.php', { method: 'POST', body: formData });
  const data = await res.json();
  if (!res.ok) {
    showAlert(alertEl, data.error || 'Reservation failed.', true);
    return;
  }
  showAlert(alertEl, data.message, false);
  e.target.reset();
  if (scheduleDateInput) {
    scheduleDateInput.min = getTodayDateString();
  }
  loadRooms();
});

document.getElementById('equipmentForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertEl = document.getElementById('equipmentAlert');
  const formData = new FormData(e.target);
  const payload = Object.fromEntries(formData.entries());
  payload.quantity = 1; // Enforced 1-to-1 per room

  const res = await fetch('api/equipment.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  const data = await res.json();
  if (!res.ok) {
    showAlert(alertEl, data.error || 'Could not log equipment.', true);
    return;
  }
  showAlert(alertEl, data.message, false);
  e.target.reset();
  loadEquipmentLogs();
});

document.getElementById('registerForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertEl = document.getElementById('registerAlert');
  const formData = new FormData(e.target);
  const res = await fetch('api/register.php', { method: 'POST', body: formData });
  const data = await res.json();
  if (!res.ok) {
    showAlert(alertEl, data.error || 'Registration failed.', true);
    return;
  }
  showAlert(alertEl, data.message, false);
  e.target.reset();
});

document.getElementById('csvForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertEl = document.getElementById('csvAlert');
  const formData = new FormData(e.target);
  const res = await fetch('api/seed_csv.php', { method: 'POST', body: formData });
  const data = await res.json();
  if (!res.ok) {
    showAlert(alertEl, data.error || 'CSV seeding failed.', true);
    return;
  }
  const warningText = data.warnings && data.warnings.length > 0
    ? ` (${data.warnings.join(' ')})`
    : '';
  showAlert(alertEl, data.message + warningText, false);
  e.target.reset();
  loadRooms();
});

const roleSelect = document.getElementById('roleSelect');
const idPhotoField = document.getElementById('idPhotoField');
roleSelect.addEventListener('change', () => {
  idPhotoField.style.display = roleSelect.value === 'student_leader' ? 'grid' : 'none';
});

const dpaModal = document.getElementById('dpaModal');
document.getElementById('openDpaBtn').addEventListener('click', () => dpaModal.classList.add('show'));
document.getElementById('closeDpaBtn').addEventListener('click', () => dpaModal.classList.remove('show'));

loadRooms();
loadEquipmentLogs();