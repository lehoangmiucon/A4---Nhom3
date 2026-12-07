(() => {
  const config = window.HELPDESK_CONFIG || {};
  const appBase = new URL(config.appUrl || '/', window.location.origin).pathname.replace(/\/+$/, '');
  const search = document.querySelector('#room-search');
  const floorFilter = document.querySelector('#room-floor-filter');
  const rows = [...document.querySelectorAll('#building-room-list tr')];
  const editButton = document.querySelector('[data-edit-building]');
  const editDialog = document.querySelector('#building-edit-dialog');
  const editForm = document.querySelector('#building-edit-form');
  const codeInput = document.querySelector('#edit-building-code');
  const nameInput = document.querySelector('#edit-building-name');
  const descriptionInput = document.querySelector('#edit-building-description');
  const deleteButton = document.querySelector('[data-delete-building]');
  const feedback = document.querySelector('#building-detail-feedback');

  function showFeedback(message, state = 'success') {
    if (!feedback) return;
    feedback.textContent = message;
    feedback.dataset.state = state;
    feedback.hidden = false;
  }

  editButton?.addEventListener('click', () => {
    if (!editDialog) return;
    if (codeInput) codeInput.value = editButton.dataset.buildingCode || '';
    if (nameInput) nameInput.value = editButton.dataset.buildingName || '';
    if (descriptionInput) descriptionInput.value = editButton.dataset.buildingDescription || '';
    editDialog.showModal();
  });

  document.querySelectorAll('[data-close-building-dialog]').forEach((button) => {
    button.addEventListener('click', () => editDialog?.close());
  });

  editDialog?.addEventListener('click', (event) => {
    if (event.target === editDialog) editDialog.close();
  });

  editForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const buildingId = editButton?.dataset.buildingId;
    if (!buildingId) return;

    const submitButton = editForm.querySelector('button[type="submit"]');
    if (submitButton) submitButton.disabled = true;
    if (feedback) feedback.hidden = true;

    try {
      const response = await fetch(`${appBase}/api/admin/buildings/${encodeURIComponent(buildingId)}`, {
        method: 'PUT',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({
          code: (codeInput?.value || '').trim(),
          name: (nameInput?.value || '').trim(),
          description: (descriptionInput?.value || '').trim() || null,
        }),
      });
      const result = await response.json().catch(() => ({}));
      if (!response.ok) {
        const firstError = result.errors ? Object.values(result.errors).flat()[0] : null;
        throw new Error(firstError || result.message || 'Không thể cập nhật khu nhà.');
      }

      const updated = result.data || {};
      const nextCode = updated.code || (codeInput?.value || '').trim();
      const nextName = updated.name || (nameInput?.value || '').trim();
      const nextDescription = updated.description ?? ((descriptionInput?.value || '').trim() || '');

      const titleEl = document.querySelector('#building-name');
      const subtitleEl = document.querySelector('#building-subtitle');
      const detailNameEl = document.querySelector('#detail-building-name');
      const detailDescEl = document.querySelector('#detail-building-description');
      const detailCodeEl = document.querySelector('#detail-building-code');
      const detailAddressEl = document.querySelector('#detail-building-address');
      const addRoomLink = document.querySelector('#add-building-room');

      if (titleEl) titleEl.textContent = nextName;
      if (subtitleEl) subtitleEl.textContent = nextDescription ? `${nextCode} · ${nextDescription}` : nextCode;
      if (detailNameEl) detailNameEl.textContent = nextName;
      if (detailDescEl) detailDescEl.textContent = nextDescription || 'Chưa có mô tả.';
      if (detailCodeEl) detailCodeEl.textContent = nextCode;
      if (detailAddressEl) detailAddressEl.textContent = nextDescription || '—';
      if (addRoomLink) addRoomLink.href = `locations?create=room&building=${encodeURIComponent(nextCode)}`;

      if (editButton) {
        editButton.dataset.buildingCode = nextCode;
        editButton.dataset.buildingName = nextName;
        editButton.dataset.buildingDescription = nextDescription;
      }
      if (deleteButton) deleteButton.dataset.buildingName = nextName;

      const currentUrl = new URL(window.location.href);
      if (currentUrl.searchParams.has('code') && nextCode) {
        currentUrl.searchParams.set('code', nextCode);
        window.history.replaceState({}, '', currentUrl.toString());
      }

      editDialog?.close();
      showFeedback(result.message || 'Đã cập nhật khu nhà.');
    } catch (error) {
      editDialog?.close();
      showFeedback(error.message || 'Không thể kết nối máy chủ.', 'error');
    } finally {
      if (submitButton) submitButton.disabled = false;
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
