window.HelpdeskMaintenanceRoomPicker = (form) => {
  const rooms = Array.from(form.querySelectorAll('[name="room_ids[]"]'), input => ({
    input,
    label: input.closest('label'),
  }));
  const empty = form.querySelector('[data-maintenance-room-empty]');
  const count = form.querySelector('[data-maintenance-room-count]');
  const floorOptions = form.querySelector('[data-maintenance-floor-options]');
  const selectVisible = form.querySelector('[data-maintenance-select-visible]');
  const clearRooms = form.querySelector('[data-maintenance-clear-rooms]');
  const selectedFloors = new Set();
  let buildings = new Set();

  const selectedRooms = () => rooms.filter(({ input }) => input.checked).map(({ input }) => input);

  function updateCount() {
    const selected = selectedRooms();
    const hidden = selected.filter(input => input.closest('label').hidden).length;
    count.hidden = selected.length === 0;
    count.textContent = `${selected.length} phòng đã chọn${hidden ? ` · ${hidden} ngoài bộ lọc tầng` : ''}`;
    if (selectVisible) selectVisible.disabled = !rooms.some(({ label, input }) => !label.hidden && !input.checked);
    if (clearRooms) clearRooms.disabled = selected.length === 0;
  }

  function showRooms() {
    let visible = 0;
    rooms.forEach(({ label }) => {
      label.hidden = !buildings.has(label.dataset.building)
        || (selectedFloors.size > 0 && !selectedFloors.has(label.dataset.floor));
      if (!label.hidden) visible += 1;
    });
    empty.hidden = visible > 0;
    empty.textContent = buildings.size ? 'Không có phòng phù hợp.' : 'Chọn tòa nhà để xem phòng.';
    floorOptions.querySelectorAll('button').forEach(button => {
      const pressed = button.value === '' ? selectedFloors.size === 0 : selectedFloors.has(button.value);
      button.setAttribute('aria-pressed', String(!button.disabled && pressed));
    });
    updateCount();
  }

  function setBuildings(ids) {
    buildings = new Set(ids);
    const available = new Map();
    rooms.forEach(({ input, label }) => {
      if (buildings.has(label.dataset.building)) {
        available.set(label.dataset.floor, label.dataset.floorLabel);
      } else {
        input.checked = false;
      }
    });
    const sortFloor = key => key === 'unknown' ? Infinity : Number(key);
    const keys = [...available.keys()].sort((a, b) => sortFloor(a) - sortFloor(b));
    selectedFloors.forEach(key => { if (!available.has(key)) selectedFloors.delete(key); });
    floorOptions.replaceChildren(...['', ...keys].map(key => {
      const button = document.createElement('button');
      button.type = 'button';
      button.value = key;
      button.textContent = key === '' ? 'Tất cả tầng' : available.get(key);
      button.disabled = keys.length === 0;
      return button;
    }));
    showRooms();
  }

  function roomsChanged() {
    updateCount();
    form.dispatchEvent(new Event('maintenance:rooms-changed'));
  }

  floorOptions.addEventListener('click', event => {
    const button = event.target.closest('button');
    if (!button || button.disabled) return;
    if (button.value === '') selectedFloors.clear();
    else if (selectedFloors.has(button.value)) selectedFloors.delete(button.value);
    else selectedFloors.add(button.value);
    showRooms();
  });
  rooms.forEach(({ input }) => input.addEventListener('change', roomsChanged));
  selectVisible?.addEventListener('click', () => {
    rooms.forEach(({ label, input }) => { if (!label.hidden) input.checked = true; });
    roomsChanged();
  });
  clearRooms?.addEventListener('click', () => {
    selectedRooms().forEach(input => { input.checked = false; });
    roomsChanged();
  });
  return { selectedRooms, setBuildings };
};
