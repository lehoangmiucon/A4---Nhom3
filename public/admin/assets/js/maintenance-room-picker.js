window.HelpdeskMaintenanceRoomPicker = (form) => {
  const floor = form.querySelector('[data-maintenance-floor]');
  const rooms = Array.from(form.querySelectorAll('[name="room_ids[]"]'), input => ({
    input,
    label: input.closest('label'),
  }));
  const empty = form.querySelector('[data-maintenance-room-empty]');
  const count = form.querySelector('[data-maintenance-room-count]');
  const floorOptions = form.querySelector('[data-maintenance-floor-options]');
  const selectVisible = form.querySelector('[data-maintenance-select-visible]');
  const clearRooms = form.querySelector('[data-maintenance-clear-rooms]');
  let buildings = new Set();

  const selectedRooms = () => rooms.filter(({ input }) => input.checked).map(({ input }) => input);

  function updateCount() {
    const selected = selectedRooms();
    const hidden = selected.filter(input => input.closest('label').hidden).length;
    count.hidden = selected.length === 0;
    count.textContent = `${selected.length} phòng đã chọn${hidden ? ` · ${hidden} ngoài tầng đang xem` : ''}`;
    if (selectVisible) selectVisible.disabled = !rooms.some(({ label, input }) => !label.hidden && !input.checked);
    if (clearRooms) clearRooms.disabled = selected.length === 0;
  }

  function showRooms() {
    let visible = 0;
    rooms.forEach(({ label }) => {
      label.hidden = !buildings.has(label.dataset.building) || (floor.value !== '' && label.dataset.floor !== floor.value);
      if (!label.hidden) visible += 1;
    });
    empty.hidden = visible > 0;
    empty.textContent = buildings.size ? 'Không có phòng phù hợp.' : 'Chọn tòa nhà để xem phòng.';
    floorOptions?.querySelectorAll('button').forEach(button => {
      button.setAttribute('aria-pressed', String(!button.disabled && button.value === floor.value));
    });
    updateCount();
  }

  function setBuildings(ids) {
    buildings = new Set(ids);
    const previous = floor.value;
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
    floor.replaceChildren(new Option('Tất cả tầng', ''), ...keys.map(key => new Option(available.get(key), key)));
    floor.value = available.has(previous) ? previous : '';
    floor.disabled = keys.length === 0;
    if (floorOptions) {
      floorOptions.replaceChildren(...[...floor.options].map(option => {
        const button = document.createElement('button');
        button.type = 'button';
        button.value = option.value;
        button.textContent = option.textContent;
        button.disabled = floor.disabled;
        return button;
      }));
    }
    showRooms();
  }

  function roomsChanged() {
    updateCount();
    form.dispatchEvent(new Event('maintenance:rooms-changed'));
  }

  floorOptions?.addEventListener('click', event => {
    const button = event.target.closest('button');
    if (!button) return;
    floor.value = button.value;
    showRooms();
  });
  floor.addEventListener('change', showRooms);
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
