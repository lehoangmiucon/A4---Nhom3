(() => {
  const form = document.querySelector('#maintenance-form');
  const base = new URL(window.HELPDESK_CONFIG?.appUrl || '/', location.origin).pathname.replace(/\/+$/, '');
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const feedback = document.querySelector('#maintenance-feedback');
  const campusSelect = form?.querySelector('[data-maintenance-create-campus]');
  const buildingChecks = [...(form?.querySelectorAll('[data-maintenance-building]') || [])];
  const roomPicker = form && window.HelpdeskMaintenanceRoomPicker(form);
  const staffChecks = [...(form?.querySelectorAll('[name="staff_ids[]"]') || [])];
  const interval = form?.elements.namedItem('maintenance_interval_days');
  const roomHealth = document.querySelector('#maintenance-room-health');
  const summaryCount = roomHealth?.querySelector('[data-maintenance-summary-count]');
  const summaryInterval = roomHealth?.querySelector('[data-maintenance-summary-interval]');
  const summaryRooms = roomHealth?.querySelector('[data-maintenance-summary-rooms]');
  const roomData = window.HELPDESK_MAINTENANCE_ROOMS || {};
  let intervalEdited = false;

  function showError(message) { if (feedback) { feedback.textContent = message; feedback.hidden = false; } else alert(message); }
  function selectedRooms() { return roomPicker?.selectedRooms() || []; }
  function selectedStaff() { return staffChecks.filter(input => input.checked && !input.disabled); }

  function updateSummaryInterval() {
    summaryInterval.textContent = interval.validity.valid ? `Chu kỳ mới · ${interval.value} ngày / phòng` : 'Nhập chu kỳ hợp lệ';
  }

  function roomSummary(input) {
    const label = input.closest('label');
    const info = roomData[input.value];
    const row = document.createElement('li');
    const heading = document.createElement('div');
    heading.className = 'maintenance-summary-room-heading';
    const name = document.createElement('strong');
    name.textContent = label.querySelector('[data-maintenance-room-name]').textContent;
    heading.append(name);
    if (info?.due) {
      const badge = document.createElement('span');
      badge.className = 'maintenance-summary-due';
      badge.textContent = 'Cần bảo trì';
      if (info.last) badge.textContent = info.overdue > 0 ? `Quá hạn ${info.overdue} ngày` : 'Đến hạn hôm nay';
      heading.append(badge);
    }
    const location = document.createElement('small');
    location.textContent = label.querySelector('[data-maintenance-room-location]').textContent;
    const last = document.createElement('small');
    last.textContent = info?.last
      ? `Bảo trì gần nhất · ${info.last} (${info.days === 0 ? 'hôm nay' : `${info.days} ngày trước`})`
      : 'Chưa có lần bảo trì hoàn tất';
    row.append(heading, location, last);
    return row;
  }

  function updateRoomStatus() {
    const selected = selectedRooms();
    roomHealth.hidden = selected.length === 0;
    if (selected.length === 1 && !intervalEdited) {
      interval.value = selected[0].dataset.interval || interval.defaultValue;
    }
    summaryCount.textContent = `${selected.length} phòng đã chọn`;
    updateSummaryInterval();
    summaryRooms.replaceChildren(...selected.map(roomSummary));
  }

  function updateBuildings() {
    roomPicker.setBuildings(buildingChecks.filter(input => input.checked && !input.disabled).map(input => input.value));
    updateRoomStatus();
  }

  function filterChoices(checks, empty, belongsToCampus, message, reset) {
    let hasChoices = false;
    checks.forEach(input => {
      const visible = campusSelect.value !== '' && belongsToCampus(input);
      input.closest('label').hidden = !visible;
      input.disabled = !visible;
      if (!visible || reset) input.checked = false;
      hasChoices ||= visible;
    });
    empty.hidden = hasChoices;
    if (!hasChoices) empty.textContent = message;
  }

  function updateCampus(reset = false) {
    const campus = campusSelect.value;
    if (reset) {
      interval.value = interval.defaultValue;
      intervalEdited = false;
    }
    filterChoices(buildingChecks, form.querySelector('[data-maintenance-building-empty]'),
      input => input.closest('label').dataset.campus === campus,
      campus ? 'Cơ sở này chưa có tòa nhà.' : 'Chọn cơ sở để xem tòa nhà.', reset);
    filterChoices(staffChecks, form.querySelector('[data-maintenance-staff-empty]'),
      input => input.dataset.campuses?.split(',').includes(campus),
      campus ? 'Cơ sở này chưa có nhân viên phụ trách.' : 'Chọn cơ sở để xem nhân viên.', reset);
    updateBuildings();
  }

  if (form) {
    campusSelect.addEventListener('change', () => updateCampus(true));
    buildingChecks.forEach(input => input.addEventListener('change', updateBuildings));
    form.addEventListener('maintenance:rooms-changed', () => {
      feedback.hidden = true;
      updateRoomStatus();
    });
    form.addEventListener('change', () => { feedback.hidden = true; });
    interval.addEventListener('input', () => {
      intervalEdited = true;
      updateSummaryInterval();
    });
    updateCampus();
  }

  const history = document.querySelector('.maintenance-room-filter');
  if (history) {
    const { history_campus_id: campus, building_id: building, floor, room_id: room } = history.elements;
    const buildingOptions = [...building.options];
    const floorOptions = [...floor.options];
    const roomOptions = [...room.options];

    function replaceOptions(select, options) {
      const previous = select.value;
      select.replaceChildren(...options);
      select.value = options.some(option => option.value === previous) ? previous : '';
    }

    function updateHistoryFilters() {
      const campusId = campus?.value;
      replaceOptions(building, buildingOptions.filter(option =>
        !option.value || !campusId || option.dataset.campus === campusId));
      const matchingRooms = roomOptions.filter(option => option.value &&
        (!campusId || option.dataset.campus === campusId) &&
        (!building.value || option.dataset.building === building.value));
      const availableFloors = new Set(matchingRooms.map(option => option.dataset.floor));
      replaceOptions(floor, floorOptions.filter(option => !option.value || availableFloors.has(option.value)));
      replaceOptions(room, [roomOptions[0], ...matchingRooms.filter(option =>
        !floor.value || option.dataset.floor === floor.value)]);
    }

    [campus, building, floor].forEach(control => control?.addEventListener('change', updateHistoryFilters));
    updateHistoryFilters();
  }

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
