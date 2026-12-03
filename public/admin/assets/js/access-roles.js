(() => {
  const boxes = [...document.querySelectorAll('[data-permission-checkbox]')];
  const form = document.querySelector('.access-role-form');
  const audienceSelect = document.querySelector('#access-role-audience');
  const currentAudience = () => audienceSelect?.value || form?.dataset.currentAudience || 'admin';
  const visibleBoxes = () => boxes.filter(box => box.dataset.audience === currentAudience());
  const syncAudience = () => {
    document.querySelectorAll('.access-matrix-group[data-audience]').forEach(group => {
      const hidden = group.dataset.audience !== currentAudience();
      group.hidden = hidden;
      group.querySelectorAll('input').forEach(input => { input.disabled = hidden; if (hidden) input.checked = false; });
    });
    sync();
  };
  const all = document.querySelector('[data-all-permissions]');
  const allCount = document.querySelector('[data-all-permissions-count]');
  const groups = [...document.querySelectorAll('[data-group-toggle]')];
  const sync = () => {
    const relevant = visibleBoxes();
    const count = relevant.filter(box => box.checked).length;
    if (allCount) allCount.textContent = `${relevant.length} thao tác`;
    all.checked = relevant.length > 0 && count === relevant.length;
    all.indeterminate = count > 0 && count < relevant.length;
    groups.forEach(group => {
      const items = visibleBoxes().filter(box => box.dataset.module === group.dataset.groupToggle);
      const selected = items.filter(box => box.checked).length;
      group.checked = items.length > 0 && selected === items.length;
      group.indeterminate = selected > 0 && selected < items.length;
      const groupCount = group.closest('.access-group-heading')?.querySelector('small');
      if (groupCount) groupCount.textContent = `${items.length} quyền`;
    });
  };
  all?.addEventListener('change', () => { visibleBoxes().forEach(box => box.checked = all.checked); sync(); });
  groups.forEach(group => group.addEventListener('change', () => { boxes.filter(box => box.dataset.module === group.dataset.groupToggle).forEach(box => box.checked = group.checked); sync(); }));
  boxes.forEach(box => box.addEventListener('change', sync));
  audienceSelect?.addEventListener('change', syncAudience);
  if (all) syncAudience();
})();
