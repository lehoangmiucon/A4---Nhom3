(() => {
  const config = window.HELPDESK_CONFIG || {};
  const apiBase = (config.apiBase || '/api').replace(/\/+$/, '');
  const appBase = new URL(config.appUrl || '/', window.location.origin).pathname.replace(/\/+$/, '');
  const apiEnabled = config.apiEnabled === true;
  const feedbackTimers = new WeakMap();
  const assignmentSelector = 'form[data-require-complete-assignment]';
  const savingForms = new WeakSet();

  const assignmentIsComplete = (form) => ['staff_id', 'scheduled_at', 'note'].every((name) => {
    const field = form.elements.namedItem(name);
    return field && !field.disabled && field.value.trim() && field.checkValidity();
  });

  const updateAssignmentButton = (form) => {
    const button = form.querySelector('button[type="submit"]');
    if (button) button.disabled = savingForms.has(form) || !assignmentIsComplete(form);
  };
  document.querySelectorAll(assignmentSelector).forEach(updateAssignmentButton);
  ['input', 'change'].forEach((eventName) => document.addEventListener(eventName, (event) => {
    const form = event.target.closest(assignmentSelector);
    if (form) updateAssignmentButton(form);
  }));

  const endpointUrl = (endpoint) => {
    const path = endpoint.startsWith('/') ? endpoint : `${apiBase}/${endpoint.replace(/^\/+/, '')}`;
    return new URL(`${appBase}/${path.replace(/^\/+/, '')}`, window.location.origin);
  };

  const ticketEndpoint = (endpoint) => {
    const ticketId = new URLSearchParams(window.location.search).get('ticket');
    return endpoint.includes('{id}') && ticketId
      ? endpoint.replace('{id}', encodeURIComponent(ticketId))
      : endpoint;
  };

  const csrfToken = () => {
    const metaToken = document.querySelector('meta[name="csrf-token"]')?.content;
    if (metaToken) return metaToken;
    const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='));
    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
  };

  const messageFrom = (payload) => payload?.message
    || Object.values(payload?.errors || {}).flat().join(' ')
    || 'Không thể hoàn thành thao tác.';

  const showFeedback = (form, message, state = 'success') => {
    const feedback = form?.querySelector('[data-api-feedback]') || form?.querySelector('[role="status"]');
    if (!feedback) return;
    feedback.textContent = message;
    feedback.dataset.state = state;
    feedback.hidden = false;
    window.clearTimeout(feedbackTimers.get(feedback));
    feedbackTimers.set(feedback, window.setTimeout(() => {
      feedback.hidden = true;
    }, 5000));
  };

  document.addEventListener('DOMContentLoaded', () => {
    const email = new URLSearchParams(window.location.search).get('email');
    const emailInput = document.querySelector('input[name="email"]');
    if (email && emailInput && !emailInput.value) emailInput.value = email;
  });

  document.addEventListener('submit', async (event) => {
    const form = event.target.closest('form[data-api-endpoint]');
    if (!form) return;
    event.preventDefault();
    if (savingForms.has(form) || form.dataset.locationLoading === 'true') return;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) return;
    if (form.matches(assignmentSelector)) {
      if (!assignmentIsComplete(form)) {
        updateAssignmentButton(form);
        showFeedback(form, 'Vui lòng chọn nhân viên, ngày giờ xử lý và nhập ghi chú phân công trước khi lưu.', 'error');
        return;
      }
    }
    if (!form.reportValidity()) return;
    if (!apiEnabled) {
      showFeedback(form, 'API chưa được bật.', 'error');
      return;
    }

    const password = form.querySelector('[name="password"]');
    const confirmation = form.querySelector('[name="password_confirmation"]');
    if (password && confirmation && password.value !== confirmation.value) {
      confirmation.setCustomValidity('Mật khẩu xác nhận chưa khớp.');
      confirmation.reportValidity();
      confirmation.addEventListener('input', () => confirmation.setCustomValidity(''), { once: true });
      return;
    }

    const button = form.querySelector('button[type="submit"]');
    savingForms.add(form);
    form.setAttribute('aria-busy', 'true');
    if (button) button.disabled = true;
    const feedback = form.querySelector('[data-api-feedback]');
    if (feedback) feedback.hidden = true;

    try {
      const method = (form.dataset.apiMethod || form.method || 'POST').toUpperCase();
      const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken(),
      };
      const options = { method, credentials: 'same-origin', headers };
      if (method !== 'GET' && method !== 'HEAD') options.body = new FormData(form);

      const response = await fetch(endpointUrl(ticketEndpoint(form.dataset.apiEndpoint)), options);
      const isJson = (response.headers.get('content-type') || '').includes('application/json');
      if (!isJson) throw new Error(response.redirected || response.status === 419
        ? 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
        : 'Chưa xác nhận được kết quả. Vui lòng kiểm tra trước khi gửi lại.');
      const payload = await response.json();
      if (!response.ok) throw new Error(messageFrom(payload));
      const isDuplicateReport = method === 'POST'
        && form.dataset.apiEndpoint === '/api/tickets'
        && response.status === 200;

      if (form.dataset.apiEndpoint.endsWith('/login') && payload.redirect) {
        window.location.assign(payload.redirect);
        return;
      }
      if (form.dataset.successRedirect) {
        const redirectPath = form.dataset.successRedirect;
        const destination = redirectPath.startsWith('/')
          ? new URL(`${appBase}/${redirectPath.replace(/^\/+/, '')}`, window.location.origin)
          : new URL(redirectPath, document.baseURI);
        if (form.elements.email?.value && destination.pathname.endsWith('verify-otp')) {
          destination.searchParams.set('email', form.elements.email.value);
        }
        const message = payload.message || form.dataset.successMessage || 'Đã gửi thành công.';
        if (window.HelpdeskFeedback) window.HelpdeskFeedback.redirect(message, destination.href, {
          variant: isDuplicateReport ? 'warning' : (form.dataset.feedbackVariant || 'success'),
          position: form.dataset.feedbackPosition || 'top-right',
        });
        else window.location.assign(destination.href);
        return;
      }

      showFeedback(form, payload.message || form.dataset.successMessage || 'Đã lưu thành công.', isDuplicateReport ? 'error' : 'success');
      if (form.dataset.resetOnSuccess === 'true') form.reset();
      if (/\/(assign|status|close|reopen|reject)$/.test(form.dataset.apiEndpoint)) {
        if (window.HelpdeskFeedback) window.HelpdeskFeedback.reload(payload.message || form.dataset.successMessage);
        else window.location.reload();
      }
    } catch (error) {
      showFeedback(form, error.message || 'Không thể kết nối máy chủ.', 'error');
    } finally {
      savingForms.delete(form);
      form.removeAttribute('aria-busy');
      if (button) {
        if (form.matches(assignmentSelector)) {
          updateAssignmentButton(form);
        } else button.disabled = false;
      }
    }
  });

  document.addEventListener('click', async (event) => {
    const action = event.target.closest('[data-api-action]');
    if (!action) return;
    event.preventDefault();
    const form = action.closest('form');
    const email = form?.querySelector('[name="email"]')?.value;
    if (!email) {
      form?.querySelector('[name="email"]')?.reportValidity();
      return;
    }

    const originalLabel = action.textContent;
    action.disabled = true;
    try {
      const response = await fetch(endpointUrl(action.dataset.apiAction), {
        method: action.dataset.apiMethod || 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify({ email }),
      });
      const payload = await response.json();
      if (!response.ok) throw new Error(messageFrom(payload));
      showFeedback(form, payload.message || 'Đã gửi lại mã xác thực.');
    } catch (error) {
      showFeedback(form, error.message || 'Không thể gửi lại mã.', 'error');
    } finally {
      action.disabled = false;
      action.textContent = originalLabel;
    }
  });
})();
