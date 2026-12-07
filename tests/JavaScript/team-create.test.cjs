const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/admin/assets/js/team.js'), 'utf8');

function setup(role) {
  const listeners = {};
  const roleSelect = { value: role, addEventListener() {} };
  const feedback = { hidden: true, dataset: {} };
  const category = { value: '7', checked: true, disabled: false };
  const campus = { value: '3', checked: true };
  const adminRole = { value: '4', checked: true, disabled: false };
  const picker = (item) => ({ hidden: false, disabled: false, querySelectorAll(selector) {
    if (selector.includes(':checked')) return item.checked && !item.disabled ? [item] : [];
    return [item];
  } });
  const categoryPicker = picker(category);
  const campusPicker = picker(campus);
  const adminRolePicker = picker(adminRole);
  const button = { disabled: false };
  const form = {
    elements: { name: { value: 'Test' }, phone: { value: '' }, email: { value: 'test@example.com' }, password: { value: 'password123' } },
    reportValidity: () => true,
    addEventListener: (type, listener) => { listeners[type] = listener; },
    querySelector(selector) {
      return ({ '[data-team-form-feedback]': feedback, '#team-account-role': roleSelect,
        '[data-staff-category-picker]': categoryPicker, '[data-campus-picker]': campusPicker,
        '[data-admin-role-picker]': adminRolePicker, '[type="submit"]': button })[selector] || null;
    },
  };
  const document = {
    querySelector(selector) { return ({ '#team-account-modal': {}, '#team-account-form': form })[selector] || null; },
    querySelectorAll: () => [],
  };
  const requests = [];
  const window = { HELPDESK_CONFIG: {}, location: { origin: 'http://localhost', reload() {} } };
  vm.runInNewContext(source, { document, window, URL, URLSearchParams, fetch: async (url, options) => {
    requests.push(JSON.parse(options.body));
    return { ok: true, json: async () => ({ message: 'OK' }) };
  } });
  return { feedback, requests, roleSelect, adminRole, submit: () => listeners.submit({ preventDefault() {} }) };
}

test('creating staff submits categories without requiring a hidden manager role', async () => {
  const page = setup('staff');
  await page.submit();
  assert.equal(page.requests.length, 1);
  assert.deepEqual(page.requests[0].category_ids, [7]);
  assert.equal('access_role_ids' in page.requests[0], false);
});

test('creating a manager submits selected roles and requires at least one', async () => {
  const page = setup('admin');
  page.adminRole.checked = false;
  await page.submit();
  assert.equal(page.requests.length, 0);
  assert.match(page.feedback.textContent, /vai trò quản lý/);
  page.adminRole.checked = true;
  await page.submit();
  assert.deepEqual(page.requests[0].access_role_ids, [4]);
});
