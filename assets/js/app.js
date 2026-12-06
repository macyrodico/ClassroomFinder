/* ===================== helpers ===================== */
const $ = (id) => document.getElementById(id);

let currentUser = null;
let refreshTimer = null;

const ROLE_LABELS = {
  student_leader: 'Student Leader',
  class_officer: 'Class Officer',
  faculty: 'Faculty',
  admin: 'Admin',
};

function esc(v) {
  return String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function showAlert(el, message, isError = false) {
  el.textContent = message;
  el.className = `alert show ${isError ? 'error' : 'success'}`;
}

function clearAlert(el) {
  el.textContent = '';
  el.className = 'alert';
}

function getTodayDateString() {
  const now = new Date();
  const yyyy = now.getFullYear();
  const mm = String(now.getMonth() + 1).padStart(2, '0');
  const dd = String(now.getDate()).padStart(2, '0');
  return `${yyyy}-${mm}-${dd}`;
}

// fetch wrapper: never throws on non-JSON/PHP errors, always returns {ok, status, data}
async function api(url, options) {
  try {
    const res = await fetch(url, { credentials: 'same-origin', ...options });
    const text = await res.text();
    let data;
    try {
      data = JSON.parse(text);
    } catch {
      console.error('Non-JSON response from', url, text);
      return { ok: false, status: res.status, data: { error: 'Server error (see PHP error log / browser console).' } };
    }
    if (res.status === 401 && currentUser && !url.includes('login')) {
      handleSignedOut('Your session expired. Please log in again.');
    }
    return { ok: res.ok, status: res.status, data };
  } catch {
    return { ok: false, status: 0, data: { error: 'Cannot reach the server. Is Apache running?' } };
  }
}

/* ===================== auth / views ===================== */
function applyRole() {
  const role = currentUser.role;

  // Show only the modules this role may use (the server enforces this too)
  document.querySelectorAll('[data-roles]').forEach((el) => {
    const allowed = role === 'admin' || el.dataset.roles.split(' ').includes(role);
    el.classList.toggle('hidden', !allowed);
  });

  // Reservation form adapts to the role
  const title = { student_leader: 'Reserve a Room — Org Meeting', class_officer: 'Reserve a Room — Class Use', admin: 'Reserve a Room' }[role];
  if (title) $('reserveTitle').textContent = title;

  $('purposeField').classList.toggle('hidden', role !== 'admin');
  $('purposeSelect').required = role === 'admin';

  $('approvalField').classList.toggle('hidden', role === 'class_officer');
  $('approvalInput').required = role === 'student_leader';
  $('approvalLabel').textContent = role === 'student_leader'
    ? 'Approval Document (PDF, JPG, PNG — max 5 MB, required)'
    : 'Approval Document (optional — PDF, JPG, PNG, max 5 MB)';
}

function showApp(user) {
  currentUser = user;
  $('authView').classList.add('hidden');
  $('appView').classList.remove('hidden');
  $('userBar').classList.remove('hidden');
  $('userName').textContent = user.full_name;
  $('userRole').textContent = ROLE_LABELS[user.role] || user.role;
  $('borrowerName').textContent = user.full_name;
  $('scheduleDateInput').min = getTodayDateString();

  applyRole();
  loadRooms();
  loadEquipmentLogs();
  if (user.role === 'admin') loadUsers();

  clearInterval(refreshTimer);
  refreshTimer = setInterval(loadRooms, 60000); // statuses are time-based, so refresh every minute
}

function handleSignedOut(message) {
  currentUser = null;
  clearInterval(refreshTimer);
  $('appView').classList.add('hidden');
  $('userBar').classList.add('hidden');
  $('authView').classList.remove('hidden');
  clearAlert($('loginAlert'));
  if (message) showAlert($('loginAlert'), message, true);
}

$('loginForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertEl = $('loginAlert');
  const payload = Object.fromEntries(new FormData(e.target).entries());
  const { ok, data } = await api('api/login.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  if (!ok) {
    showAlert(alertEl, data.error || 'Login failed.', true);
    return;
  }
  e.target.reset();
  clearAlert(alertEl);
  showApp(data.user);
});

$('logoutBtn').addEventListener('click', async () => {
  await api('api/logout.php', { method: 'POST' });
  handleSignedOut();
});

const roleSelect = $('roleSelect');
const idPhotoField = $('idPhotoField');
function syncIdField() {
  idPhotoField.style.display = ['student_leader', 'class_officer'].includes(roleSelect.value) ? 'grid' : 'none';
}
roleSelect.addEventListener('change', syncIdField);

$('registerForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertEl = $('registerAlert');
  const formData = new FormData(e.target);

  if (formData.get('password') !== formData.get('password_confirm')) {
    showAlert(alertEl, 'Passwords do not match.', true);
    return;
  }

  const { ok, data } = await api('api/register.php', { method: 'POST', body: formData });
  if (!ok) {
    showAlert(alertEl, data.error || 'Registration failed.', true);
    return;
  }
  showAlert(alertEl, data.message, false);
  e.target.reset();
  syncIdField();
});

/* ===================== rooms ===================== */
function roomNowText(room) {
  switch (room.status) {
    case 'Checked-In':
      return `In use: ${esc(room.current_title)} until ${esc(room.current_end)}`;
    case 'Reserved':
      return `Reserved: ${esc(room.current_title)} until ${esc(room.current_end)} (awaiting check-in)`;
    case 'Scheduled':
      return `Class: ${esc(room.current_title)} until ${esc(room.current_end)}`;
    default:
      return room.next_title
        ? `Free until ${esc(room.next_start)} — next: ${esc(room.next_title)}`
        : 'Free for the rest of today';
  }
}

async function loadRooms() {
  const grid = $('roomsGrid');
  const reserveSelect = $('reserveRoomSelect');
  const equipSelect = $('equipRoomSelect');
  const alertEl = $('roomsAlert');

  const { ok, data } = await api('api/rooms.php');
  if (!ok) {
    if (currentUser) showAlert(alertEl, data.error || 'Could not load rooms from server. Check XAMPP Apache/MySQL.', true);
    return;
  }
  clearAlert(alertEl);

  // keep what the user already picked in the forms while the list refreshes
  const keepReserve = reserveSelect.value;
  const keepEquip = equipSelect.value;

  grid.innerHTML = '';
  reserveSelect.innerHTML = '';
  equipSelect.innerHTML = '';
  $('serverTime').textContent = data.server_time || '—';

  (data.rooms || []).forEach((room) => {
    const opt = document.createElement('option');
    opt.value = room.id;
    opt.textContent = `Room ${room.room_code} — Floor ${room.floor_number}`;
    reserveSelect.appendChild(opt);

    const opt2 = document.createElement('option');
    opt2.value = room.room_code;
    opt2.textContent = `Room ${room.room_code}`;
    equipSelect.appendChild(opt2);

    const tile = document.createElement('div');
    tile.className = 'room-tile';
    tile.innerHTML = `
      <div class="room-header">
        <span class="room-code">Room ${esc(room.room_code)}</span>
        <span class="badge badge-${esc(room.status)}">${esc(room.status)}</span>
      </div>
      <div class="room-meta">Floor ${esc(room.floor_number)} • Cap: ${esc(room.capacity)}</div>
      <div class="room-now">${roomNowText(room)}</div>
      ${room.checkin_schedule_id
        ? `<button type="button" class="checkin-btn" data-sid="${esc(room.checkin_schedule_id)}">Check In</button>`
        : ''}
    `;
    grid.appendChild(tile);
  });

  if (keepReserve) reserveSelect.value = keepReserve;
  if (keepEquip) equipSelect.value = keepEquip;

  document.querySelectorAll('.checkin-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      btn.disabled = true;
      const r = await api('api/checkin.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ schedule_id: Number(btn.dataset.sid) }),
      });
      showAlert(alertEl, r.ok ? r.data.message : (r.data.error || 'Check-in failed.'), !r.ok);
      loadRooms();
    });
  });
}

/* ===================== equipment ===================== */
async function loadEquipmentLogs() {
  const tbody = $('equipmentTableBody');
  const { ok, data } = await api('api/equipment.php');
  if (!ok) {
    if (currentUser) {
      tbody.innerHTML = `<tr><td colspan="6" style="text-align:center; color:#6e1224;">Unable to load equipment logs from server.</td></tr>`;
    }
    return;
  }
  tbody.innerHTML = '';

  if (!data.logs || data.logs.length === 0) {
    tbody.innerHTML = `
      <tr>
        <td colspan="6" style="text-align:center; color:var(--text-muted);">
          No equipment checkout logs yet. Borrow a Remote or HDMI above to log one.
        </td>
      </tr>`;
    return;
  }

  data.logs.forEach((row) => {
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td>${esc(row.item_name)}</td>
      <td>${esc(row.borrower_name)}</td>
      <td>Room ${esc(row.room_code)}</td>
      <td>${esc(row.quantity)}</td>
      <td>${esc(row.state)}</td>
      <td>${row.can_return
        ? `<button type="button" class="secondary return-btn" data-id="${esc(row.id)}">Mark Returned</button>`
        : (row.state === 'Returned' ? 'Returned' : '—')}</td>
    `;
    tbody.appendChild(tr);
  });

  document.querySelectorAll('.return-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const { ok: done, data: out } = await api('api/equipment.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'return', log_id: Number(btn.dataset.id) }),
      });
      if (done) {
        loadEquipmentLogs();
      } else {
        showAlert($('equipmentAlert'), out.error || 'Could not update equipment.', true);
      }
    });
  });
}

$('equipmentForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertEl = $('equipmentAlert');
  const formData = new FormData(e.target);
  const payload = { item_name: formData.get('item_name'), room_code: formData.get('room_code') };

  const { ok, data } = await api('api/equipment.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  if (!ok) {
    showAlert(alertEl, data.error || 'Could not log equipment.', true);
    return;
  }
  showAlert(alertEl, data.message, false);
  loadEquipmentLogs();
});

/* ===================== reservation ===================== */
$('reserveForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertEl = $('reserveAlert');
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

  const { ok, data } = await api('api/reserve.php', { method: 'POST', body: formData });
  if (!ok) {
    showAlert(alertEl, data.error || 'Reservation failed.', true);
    return;
  }
  showAlert(alertEl, data.message, false);
  e.target.reset();
  $('scheduleDateInput').min = getTodayDateString();
  loadRooms();
});

/* ===================== CSV seeding (faculty/admin) ===================== */
$('csvForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const alertEl = $('csvAlert');
  const formData = new FormData(e.target);
  const { ok, data } = await api('api/seed_csv.php', { method: 'POST', body: formData });
  if (!ok) {
    showAlert(alertEl, data.error || 'CSV seeding failed.', true);
    return;
  }
  const warningText = data.warnings && data.warnings.length > 0 ? ` (${data.warnings.join(' ')})` : '';
  showAlert(alertEl, data.message + warningText, false);
  e.target.reset();
  loadRooms();
});

/* ===================== user management (admin) ===================== */
async function loadUsers() {
  const tbody = $('usersTableBody');
  const alertEl = $('usersAlert');
  const { ok, data } = await api('api/users.php');
  if (!ok) {
    showAlert(alertEl, data.error || 'Could not load users.', true);
    return;
  }
  tbody.innerHTML = '';

  data.users.forEach((u) => {
    const isMe = Number(u.id) === Number(data.me);
    const active = Number(u.is_active) === 1;
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td>${esc(u.full_name)}</td>
      <td>${esc(u.email)}</td>
      <td>
        <select class="user-role-select" data-id="${esc(u.id)}" ${isMe ? 'disabled' : ''} aria-label="Role for ${esc(u.full_name)}">
          ${Object.entries(ROLE_LABELS)
            .map(([val, label]) => `<option value="${val}" ${val === u.role ? 'selected' : ''}>${label}</option>`)
            .join('')}
        </select>
      </td>
      <td>${active ? 'Active' : '<strong>Pending approval</strong>'}</td>
      <td>${Number(u.has_id) ? `<a href="api/id_photo.php?user_id=${esc(u.id)}" target="_blank" rel="noopener">View ID</a>` : '—'}</td>
      <td>${isMe
        ? 'You'
        : `<button type="button" class="${active ? 'secondary' : ''} user-active-btn" data-id="${esc(u.id)}" data-active="${active ? 0 : 1}">${active ? 'Deactivate' : 'Approve'}</button>`}</td>
    `;
    tbody.appendChild(tr);
  });

  document.querySelectorAll('.user-role-select').forEach((sel) => {
    sel.addEventListener('change', async () => {
      const r = await api('api/users.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'set_role', user_id: Number(sel.dataset.id), role: sel.value }),
      });
      showAlert(alertEl, r.ok ? r.data.message : (r.data.error || 'Could not change role.'), !r.ok);
      loadUsers();
    });
  });

  document.querySelectorAll('.user-active-btn').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const r = await api('api/users.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'set_active', user_id: Number(btn.dataset.id), active: Number(btn.dataset.active) }),
      });
      showAlert(alertEl, r.ok ? r.data.message : (r.data.error || 'Could not update account.'), !r.ok);
      loadUsers();
    });
  });
}

/* ===================== DPA modal + boot ===================== */
const dpaModal = $('dpaModal');
$('openDpaBtn').addEventListener('click', () => dpaModal.classList.add('show'));
$('closeDpaBtn').addEventListener('click', () => dpaModal.classList.remove('show'));

syncIdField();

(async function boot() {
  const { data } = await api('api/me.php');
  if (data && data.user) {
    showApp(data.user);
  }
})();
