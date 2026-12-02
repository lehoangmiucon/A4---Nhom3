(() => {
  const config = window.HELPDESK_CONFIG || {};
  const appBase = new URL(config.appUrl || '/', window.location.origin).pathname.replace(/\/+$/, '');
  const search = document.querySelector('#room-search');
  const floorFilter = document.querySelector('#room-floor-filter');
  const rows = [...document.querySelectorAll('#building-room-list tr')];
  const deleteButton = document.querySelector('[data-delete-building]');
  const editButton = document.querySelector('[data-edit-building]');
  const editDialog = document.querySelector('#building-edit-dialog');
  const editForm = document.querySelector('#building-edit-form');
  const editName = document.querySelector('#edit-building-name');
  const editDescription = document.querySelector('#edit-building-description');
  const feedback = document.querySelector('#building-detail-feedback');

  function showFeedback(message, state = 'success') {
    if (!feedback) return;
    feedback.textContent = message;
    feedback.dataset.state = state;
    feedback.hidden = false;
  }

  editButton?.addEventListener('click', () => {
    editName.value = document.querySelector('#detail-building-name')?.textContent.trim() || '';
    const description = document.querySelector('#detail-building-description')?.textContent.trim() || '';
    editDescription.value = description === 'Chưa có mô tả.' ? '' : description;
    editDialog?.showModal();
    editName.focus();
  });

  document.querySelectorAll('[data-close-building-dialog]').forEach((button) => {
    button.addEventListener('click', () => editDialog?.close());
  });

  editDialog?.addEventListener('click', (event) => {
    if (event.target === editDialog) editDialog.close();
  });

  editForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!editButton || !editName.value.trim()) return;

    const saveButton = editForm.querySelector('[type="submit"]');
    if (saveButton) saveButton.disabled = true;
    if (feedback) feedback.hidden = true;

    try {
      const response = await fetch(`${appBase}/api/admin/buildings/${encodeURIComponent(editButton.dataset.buildingId)}`, {
        method: 'PUT',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
          name: editName.value.trim(),
          description: editDescription.value.trim() || null,
        }),
      });
      const result = await response.json().catch(() => ({}));
      if (!response.ok) {
        const validation = Object.values(result.errors || {}).flat().join(' ');
        throw new Error(validation || result.message || 'Không thể cập nhật khu nhà.');
      }

      const building = result.data || {};
      const name = building.name || editName.value.trim();
      const description = building.description || '';
      document.querySelector('#building-name').textContent = name;
      document.querySelector('#detail-building-name').textContent = name;
      document.querySelector('#detail-building-description').textContent = description || 'Chưa có mô tả.';
      document.querySelector('#building-subtitle').textContent = `${document.querySelector('#detail-building-code')?.textContent.trim() || ''} · ${description}`;
      document.querySelector('#detail-building-address').textContent = description || '—';
      editDialog?.close();
      showFeedback('Đã cập nhật thông tin khu nhà.');
    } catch (error) {
      showFeedback(error.message || 'Không thể kết nối máy chủ.', 'error');
    } finally {
      if (saveButton) saveButton.disabled = false;
    }
  });

  function filterRooms() {
    const query = (search?.value || '').trim().toLocaleLowerCase('vi');
    const floor = floorFilter?.value || '';
    rows.forEach((row) => {
      const matchesText = row.textContent.toLocaleLowerCase('vi').includes(query);
      const matchesFloor = !floor || row.cells[2]?.textContent.trim() === floor;
      row.hidden = !(matchesText && matchesFloor);
    });
  }

  search?.addEventListener('input', filterRooms);
  floorFilter?.addEventListener('change', filterRooms);

  deleteButton?.addEventListener('click', async () => {
    const buildingName = deleteButton.dataset.buildingName || 'khu nhà này';
    const confirmed = window.confirm(
      `Xóa "${buildingName}" và toàn bộ phòng thuộc khu nhà? Phiếu sự cố cũ vẫn được giữ nhưng sẽ mất liên kết với phòng. Thao tác này không thể hoàn tác.`,
    );
    if (!confirmed) return;

    deleteButton.disabled = true;
    if (feedback) feedback.hidden = true;
    try {
      const response = await fetch(`${appBase}/api/admin/buildings/${encodeURIComponent(deleteButton.dataset.buildingId)}`, {
        method: 'DELETE',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      const result = await response.json().catch(() => ({}));
      if (!response.ok) throw new Error(result.message || 'Không thể xóa khu nhà.');
      window.location.assign('locations');
    } catch (error) {
      if (feedback) {
        feedback.textContent = error.message || 'Không thể kết nối máy chủ.';
        feedback.dataset.state = 'error';
        feedback.hidden = false;
      }
      deleteButton.disabled = false;
    }
  });
})();
