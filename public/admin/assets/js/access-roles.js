(() => {
  const boxes = [...document.querySelectorAll('[data-permission-checkbox]')];
  const all = document.querySelector('[data-all-permissions]');
  const allCount = document.querySelector('[data-all-permissions-count]');
  const groups = [...document.querySelectorAll('[data-group-toggle]')];
  const sync = () => {
    const count = boxes.filter(box => box.checked).length;
    if (allCount) allCount.textContent = `${boxes.length} thao tác`;
    if (all) {
      all.checked = boxes.length > 0 && count === boxes.length;
      all.indeterminate = count > 0 && count < boxes.length;
    }
    groups.forEach(group => {
      const items = boxes.filter(box => box.dataset.module === group.dataset.groupToggle);
      const selected = items.filter(box => box.checked).length;
      group.checked = items.length > 0 && selected === items.length;
      group.indeterminate = selected > 0 && selected < items.length;
      const groupCount = group.closest('.access-group-heading')?.querySelector('small');
      if (groupCount) groupCount.textContent = `${items.length} quyền`;
    });
  };
  all?.addEventListener('change', () => {
    boxes.forEach(box => { box.checked = all.checked; });
    sync();
  });
  groups.forEach(group => group.addEventListener('change', () => {
    boxes.filter(box => box.dataset.module === group.dataset.groupToggle)
      .forEach(box => { box.checked = group.checked; });
    sync();
  }));
  boxes.forEach(box => box.addEventListener('change', sync));
  sync();
})();
