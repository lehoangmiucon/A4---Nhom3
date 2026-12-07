(() => {
  const target = document.querySelector('[data-schedule-delay-alerts]');
  if (!target) return;
  let loading = false;
  async function refresh() {
    if (loading || document.hidden) return;
    loading = true;
    try {
      const wasOpen = target.querySelector('.schedule-delay-panel')?.open || false;
      const response = await fetch(target.dataset.url, {
        credentials: 'same-origin',
        headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
      });
      if (!response.ok || response.redirected) return;
      target.innerHTML = await response.text();
      const refreshedPanel = target.querySelector('.schedule-delay-panel');
      if (refreshedPanel) refreshedPanel.open = wasOpen;
      const count = Number(target.querySelector('[data-current-delay-count]')?.dataset.currentDelayCount || 0);
      const badge = document.querySelector('[data-delay-count]');
      if (badge) {
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.hidden = count === 0;
        badge.setAttribute('aria-label', count + ' công việc quá giờ dự kiến');
      }
    } catch (_) {
      // Keep the last successfully rendered alert list on transient network errors.
    } finally {
      loading = false;
    }
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
  window.setInterval(refresh, 60000);
})();
