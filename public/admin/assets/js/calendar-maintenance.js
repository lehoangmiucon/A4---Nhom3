(() => {
  const modal = document.querySelector('#calendar-modal');
  const form = modal?.querySelector('#calendar-maintenance-form');
  if (!modal || !form) return;
  const canCreateMaintenance = modal.dataset.canMaintenanceCreate === '1';
  const panel = modal.querySelector('[data-modal-maintenance]');
  const assignmentPanel = modal.querySelector('[data-modal-assignment]');
  const assignmentActions = modal.querySelector('[data-modal-assignment-actions]');
  const actions = modal.querySelector('[data-modal-maintenance-actions]');
  const details = modal.querySelector('[data-modal-details-actions]');
  const eventList = modal.querySelector('[data-modal-events]');
  const empty = modal.querySelector('[data-modal-empty]');
  const building = form.querySelector('[data-maintenance-building]');
  const roomPicker = window.HelpdeskMaintenanceRoomPicker(form);
  const staffChecks = [...form.querySelectorAll('[name="staff_ids[]"]')];
  const staffEmpty = form.querySelector('[data-maintenance-staff-empty]');
  const interval = form.elements.namedItem('maintenance_interval_days');
  const feedback = form.querySelector('[data-maintenance-feedback]');
  const base = new URL(window.HELPDESK_CONFIG?.appUrl || '/', location.origin).pathname.replace(/\/+$/, '');
  const selectedRooms = roomPicker.selectedRooms;
  const selectedStaff = () => staffChecks.filter(input => input.checked && !input.closest('label')?.hidden);
  function filterStaff() {
    const first = selectedRooms()[0];
    const campus = first?.closest('label')?.dataset.campus || '';
    let availableStaff = 0;
    staffChecks.forEach(input => {
      const label = input.closest('label');
      const visible = !!campus && input.dataset.campuses?.split(',').includes(campus);
      if (label) label.hidden = !visible;
      if (!visible) input.checked = false;
      if (visible) availableStaff += 1;
    });
    if (staffEmpty) {
      staffEmpty.hidden = availableStaff > 0;
      staffEmpty.textContent = campus ? 'Không có nhân viên phù hợp với cơ sở này.' : 'Chọn phòng để xem nhân viên phù hợp.';
    }
  }
  function filterRooms() {
    roomPicker.setBuildings(building.value ? [building.value] : []);
    filterStaff();
  }
  building.addEventListener('change', filterRooms);
  filterRooms();
  form.addEventListener('maintenance:rooms-changed', () => {
    const rooms = selectedRooms();
    if (rooms.length === 1) interval.value = rooms[0].dataset.interval || '365';
    filterStaff();
  });
  let returnToAssignment = false;
  let maintenanceFormDate = '';
  function openMaintenance(fromAssignment) {
    if (!canCreateMaintenance) return;
    const selectedDate = modal.dataset.selectedDate || '';
    if (!selectedDate) return;
    returnToAssignment = fromAssignment;
    if (fromAssignment) modal.dispatchEvent(new Event('helpdesk:save-assignment-draft'));
    else modal.dispatchEvent(new Event('helpdesk:clear-assignment-draft'));
    if (maintenanceFormDate !== selectedDate) { form.reset(); maintenanceFormDate = selectedDate; }
    feedback.hidden = true;
    panel.hidden = false; actions.hidden = false; details.hidden = true;
    assignmentPanel.hidden = true; assignmentActions.hidden = true;
    eventList.hidden = true; empty.hidden = true;
    building.dispatchEvent(new Event('change'));
  }
  modal.querySelector('[data-modal-open-maintenance]')?.addEventListener('click', () => openMaintenance(false));
  modal.querySelector('[data-modal-switch-maintenance]')?.addEventListener('click', () => openMaintenance(true));
  modal.querySelector('[data-maintenance-back]')?.addEventListener('click', () => {
    panel.hidden = true; actions.hidden = true;
    if (returnToAssignment) {
      returnToAssignment = false; assignmentPanel.hidden = false; assignmentActions.hidden = false;
      details.hidden = true; eventList.hidden = false; empty.hidden = eventList.children.length > 0; return;
    }
    details.hidden = false; eventList.hidden = false; empty.hidden = eventList.children.length > 0;
  });
  modal.querySelector('[data-maintenance-switch-assignment]')?.addEventListener('click', () => {
    panel.hidden = true; actions.hidden = true; modal.dispatchEvent(new Event('helpdesk:show-assignment'));
  });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    const button = actions.querySelector('[type="submit"]');
    button.disabled = true; feedback.hidden = true;
    try {
      const rooms = selectedRooms().map(input => input.value);
      const staff = selectedStaff().map(input => input.value);
      if (!rooms.length) throw new Error('Vui lòng chọn ít nhất một phòng.');
      if (!staff.length) throw new Error('Vui lòng chọn ít nhất một nhân viên phụ trách.');
      const body = Object.fromEntries(new FormData(form));
      body.room_ids = rooms; body.staff_ids = staff; body.starts_on = modal.dataset.selectedDate;
      const response = await fetch(base + '/api/admin/maintenance', {method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content || ''},body:JSON.stringify(body)});
      const result = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Không lưu được lịch bảo trì.');
      location.reload();
    } catch (error) { feedback.textContent = error.message; feedback.hidden = false; button.disabled = false; }
  });
})();
