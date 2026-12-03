(() => {
  const form = document.querySelector('#maintenance-form');
  const base = new URL(window.HELPDESK_CONFIG?.appUrl || '/', location.origin).pathname.replace(/\/+$/, '');
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const feedback = document.querySelector('#maintenance-feedback');
  const buildingChecks = [...(form?.querySelectorAll('[data-maintenance-building]') || [])];
  const roomChecks = [...(form?.querySelectorAll('[name="room_ids[]"]') || [])];
  const staffChecks = [...(form?.querySelectorAll('[name="staff_ids[]"]') || [])];
  const interval = form?.elements.namedItem('maintenance_interval_days');
  const date = form?.elements.namedItem('starts_on');
  const roomHealth = document.querySelector('#maintenance-room-health');
  function showError(message) { if (feedback) { feedback.textContent = message; feedback.hidden = false; } else alert(message); }
  function selectedRooms() { return roomChecks.filter(input => input.checked && !input.closest('label')?.hidden); }
  function selectedStaff() { return staffChecks.filter(input => input.checked && !input.closest('label')?.hidden); }
  function updateRoomStatus() {
    const selected = selectedRooms();
    const first = selected[0];
    if (!roomHealth) return;
    roomHealth.hidden = !first;
    if (!first) return;
    const info = (window.HELPDESK_MAINTENANCE_ROOMS || {})[first.value];
    roomHealth.classList.toggle('due', Boolean(info?.due));
    const countText = `${selected.length} phòng được chọn; chu kỳ sẽ áp dụng cho tất cả phòng.`;
    roomHealth.textContent = info?.days === null
      ? `${countText} ${first.closest('label')?.textContent.trim()} chưa có lần bảo trì hoàn tất.`
      : info ? `${countText} ${first.closest('label')?.textContent.trim()}: lần bảo trì gần nhất ${info.last}, ${info.days} ngày trước${info.due ? (info.overdue > 0 ? ' — quá hạn ' + info.overdue + ' ngày' : ' — đến hạn hôm nay') : ''}.`
        : countText;
  }
  function filterRooms() {
    const selectedBuildings = new Set(buildingChecks.filter(input => input.checked).map(input => input.value));
    roomChecks.forEach(input => {
      const label = input.closest('label');
      const visible = selectedBuildings.has(label?.dataset.building || '');
      if (label) label.hidden = !visible;
      if (!visible) input.checked = false;
    });
    filterStaff();
  }
  function onBuildingChange(changed) {
    const campuses = new Set(buildingChecks.filter(input => input.checked)
      .map(input => input.closest('label')?.dataset.campus || ''));
    campuses.delete('');
    if (campuses.size > 1) {
      changed.checked = false;
      showError('Mỗi lần tạo lịch chỉ chọn được các dãy thuộc cùng một cơ sở.');
      return;
    }
    if (feedback) feedback.hidden = true;
    filterRooms();
  }
  function filterStaff() {
    const selectedRoom = selectedRooms()[0];
    const campus = selectedRoom?.closest('label')?.dataset.campus || '';
    staffChecks.forEach(input => {
      const label = input.closest('label');
      const visible = !!campus && input.dataset.campuses?.split(',').includes(campus);
      if (label) label.hidden = !visible;
      if (!visible) input.checked = false;
    });
    updateRoomStatus();
  }
  buildingChecks.forEach(input => input.addEventListener('change', () => onBuildingChange(input)));
  roomChecks.forEach(input => input.addEventListener('change', () => {
    const selected = selectedRooms();
    if (selected.length === 1) interval.value = selected[0].dataset.interval || '365';
    filterStaff();
  }));
  staffChecks.forEach(input => input.addEventListener('change', updateRoomStatus));
  interval?.addEventListener('input', updateRoomStatus);
  filterRooms();
  async function request(url, body) {
    const response = await fetch(base + url, {method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(body)});
    const json = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(Object.values(json.errors || {}).flat()[0] || json.message || 'Không thể lưu lịch bảo trì.');
    return json;
  }
  form?.addEventListener('submit', async event => {
    event.preventDefault(); feedback.hidden = true;
    const button = form.querySelector('button[type="submit"]');
    const rooms = selectedRooms().map(input => input.value);
    const staff = selectedStaff().map(input => input.value);
    if (!rooms.length) { showError('Vui lòng chọn ít nhất một phòng.'); return; }
    if (!staff.length) { showError('Vui lòng chọn ít nhất một nhân viên phụ trách.'); return; }
    button.disabled = true;
    try {
      const body = Object.fromEntries(new FormData(form));
      body.room_ids = rooms; body.staff_ids = staff;
      await request('/api/admin/maintenance', body);
      location.reload();
    } catch (error) { showError(error.message); button.disabled = false; }
  });
  document.querySelectorAll('[data-cancel-maintenance]').forEach(button => button.addEventListener('click', async () => {
    if (!confirm('Hủy ca bảo trì này?')) return;
    button.disabled = true;
    try { await request(`/api/admin/maintenance/${button.dataset.cancelMaintenance}/cancel`, {}); location.reload(); }
    catch (error) { showError(error.message); button.disabled = false; }
  }));
})();
