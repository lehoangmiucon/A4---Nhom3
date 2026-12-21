(() => {
  const config = window.HELPDESK_CONFIG || {};
  const base = new URL(config.appUrl || '/', window.location.origin).pathname.replace(/\/+$/, '');
  const sequence = new WeakMap();
  const clock = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Ho_Chi_Minh', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
  });
  const time = (value) => clock.format(new Date(value));
  const label = (value) => new Date(`${value}T00:00:00`).toLocaleDateString('vi-VN');

  async function render(target, { staffId, date, start, durationMinutes = 60, excludeScheduleId = '' }) {
    if (!target) return;
    const current = (sequence.get(target) || 0) + 1;
    sequence.set(target, current);
    target.replaceChildren();
    if (!staffId || !date) {
      target.textContent = 'Ch\u1ecdn nh\u00e2n vi\u00ean v\u00e0 ng\u00e0y \u0111\u1ec3 xem c\u00e1c ca \u0111\u00e3 c\u00f3.';
      return;
    }
    target.textContent = '\u0110ang t\u1ea3i l\u1ecbch c\u1ee7a nh\u00e2n vi\u00ean...';
    try {
      const params = new URLSearchParams({ staff_id: staffId, date });
      const response = await fetch(`${base}/api/admin/schedule-availability?${params}`, {
        credentials: 'same-origin', headers: { Accept: 'application/json' },
      });
      if (!response.ok) throw new Error('Kh\u00f4ng th\u1ec3 t\u1ea3i l\u1ecbch nh\u00e2n vi\u00ean.');
      const payload = await response.json();
      if (sequence.get(target) !== current) return;
      const slots = payload.data || [];
      target.replaceChildren();
      const heading = document.createElement('strong');
      heading.textContent = `C\u00e1c ca ng\u00e0y ${label(date)}`;
      target.append(heading);
      if (!slots.length) {
        const empty = document.createElement('p');
        empty.textContent = 'Nh\u00e2n vi\u00ean ch\u01b0a c\u00f3 ca n\u00e0o trong ng\u00e0y n\u00e0y.';
        target.append(empty);
        return;
      }
      const proposedStart = start ? new Date(`${start}+07:00`) : null;
      const proposedEnd = proposedStart && !Number.isNaN(proposedStart.getTime())
        ? new Date(proposedStart.getTime() + Number(durationMinutes) * 60000) : null;
      let hasConflict = false;
      for (const [period, entries] of [
        ['Bu\u1ed5i s\u00e1ng', slots.filter(slot => time(slot.starts_at) < '12:00')],
        ['Bu\u1ed5i chi\u1ec1u', slots.filter(slot => time(slot.starts_at) >= '12:00')],
      ]) {
        if (!entries.length) continue;
        const group = document.createElement('div');
        group.className = 'staff-availability-group';
        const title = document.createElement('span');
        title.textContent = period;
        group.append(title);
        entries.forEach((slot) => {
          const row = document.createElement('small');
          const isCurrent = String(slot.id) === String(excludeScheduleId);
          const slotStart = new Date(slot.starts_at);
          const slotEnd = new Date(slot.ends_at);
          const overlap = !isCurrent && proposedStart && proposedEnd
            && proposedStart < new Date(slotEnd.getTime() + 15 * 60000)
            && new Date(proposedEnd.getTime() + 15 * 60000) > slotStart;
          const ongoing = !isCurrent && slot.in_progress && proposedStart
            && proposedStart <= new Date(Date.now() + 4 * 3600000);
          if (overlap || ongoing) { row.classList.add('is-conflict'); hasConflict = true; }
          row.textContent = `${time(slot.starts_at)} - ${time(slot.ends_at)}${slot.kind === 'maintenance' ? ' | Bảo trì phòng' : ''}${isCurrent ? ' | L\u1ecbch \u0111ang s\u1eeda' : slot.in_progress ? ' | \u0110ang x\u1eed l\u00fd' : ''}`;
          group.append(row);
        });
        target.append(group);
      }
      if (hasConflict) {
        const warning = document.createElement('p');
        warning.className = 'staff-availability-warning';
        warning.textContent = 'Gi\u1edd \u0111ang ch\u1ecdn v\u01b0\u1edbng l\u1ecbch c\u1ee7a nh\u00e2n vi\u00ean. H\u00e3y \u0111\u1ed5i gi\u1edd ho\u1eb7c ch\u1ecdn ng\u01b0\u1eddi kh\u00e1c.';
        target.append(warning);
      }
    } catch (error) {
      if (sequence.get(target) === current) target.textContent = error.message;
    }
  }

  window.HelpdeskScheduleAvailability = { render };
  const form = document.querySelector('form[data-require-complete-assignment]');
  const panel = form?.querySelector('[data-assignment-availability]');
  if (form && panel) {
    let timer;
    const refresh = () => {
      window.clearTimeout(timer);
      timer = window.setTimeout(() => {
        const dateTime = form.elements.namedItem('scheduled_at')?.value || '';
        render(panel, {
          staffId: form.elements.namedItem('staff_id')?.value || '',
          date: dateTime.slice(0, 10), start: dateTime,
          durationMinutes: form.elements.namedItem('duration_minutes')?.value || 60,
          excludeScheduleId: form.elements.namedItem('schedule_id')?.value || '',
        });
      }, 120);
    };
    form.querySelectorAll('[name="staff_id"], [name="scheduled_at"], [name="duration_minutes"]')
      .forEach(field => ['change', 'input'].forEach(event => field.addEventListener(event, refresh)));
    refresh();
  }
})();
