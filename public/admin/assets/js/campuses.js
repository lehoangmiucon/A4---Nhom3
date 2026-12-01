(() => {
  const form = document.querySelector('#campus-form');
  if (!form) return;

  const dialog = document.querySelector('#campus-dialog');
  const method = form.querySelector('[data-campus-method]');
  const title = document.querySelector('[data-campus-form-title]');
  const eyebrow = document.querySelector('[data-campus-form-eyebrow]');
  const submit = document.querySelector('[data-campus-submit]');
  const cancel = document.querySelector('[data-cancel-campus]');
  const initialAction = form.action;
  document.querySelectorAll('[data-delete-campus]').forEach((button) => button.addEventListener('click', async () => {
    if (!window.confirm('Xóa cơ sở ' + button.dataset.name + '? Chỉ cơ sở trống mới được xóa.')) return;
    button.disabled = true;
    try {
      const response = await fetch(initialAction + '/' + encodeURIComponent(button.dataset.id), {
        method: 'DELETE', credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Không thể xóa cơ sở.');
      window.location.reload();
    } catch (error) {
      window.alert(error.message || 'Không thể xóa cơ sở.');
      button.disabled = false;
    }
  }));

  function resetForm() {
    form.reset();
    form.action = initialAction;
    method.value = 'POST';
    title.textContent = 'Tạo cơ sở mới';
    eyebrow.textContent = 'THÊM ĐỊA ĐIỂM';
    submit.textContent = 'Thêm cơ sở';
    cancel.hidden = false;
    cancel.textContent = 'Hủy';
  }

  document.querySelector('[data-new-campus]')?.addEventListener('click', () => {
    resetForm();
    dialog?.showModal();
    form.elements.code.focus({ preventScroll: true });
  });

  document.querySelectorAll('[data-edit-campus]').forEach((button) => button.addEventListener('click', () => {
    form.reset();
    form.action = `${initialAction}/${encodeURIComponent(button.dataset.id)}`;
    method.value = 'PUT';
    form.elements.code.value = button.dataset.code || '';
    form.elements.name.value = button.dataset.name || '';
    form.elements.description.value = button.dataset.description || '';
    title.textContent = 'Chỉnh sửa cơ sở';
    eyebrow.textContent = `ĐANG SỬA · ${button.dataset.code || ''}`;
    submit.textContent = 'Lưu thay đổi';
    cancel.hidden = false;
    cancel.textContent = 'Hủy';
    dialog?.showModal();
    form.elements.name.focus({ preventScroll: true });
  }));

  const closeDialog = () => {
    dialog?.close();
    resetForm();
  };
  cancel?.addEventListener('click', closeDialog);
  document.querySelector('[data-close-campus-dialog]')?.addEventListener('click', closeDialog);
  dialog?.addEventListener('click', (event) => {
    if (event.target === dialog) closeDialog();
  });
  if (dialog?.dataset.autoOpen === 'true') dialog.showModal();
})();
