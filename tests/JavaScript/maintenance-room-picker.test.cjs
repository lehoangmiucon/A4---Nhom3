const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function pickerFixture() {
  class Element extends EventTarget {
    children = [];
    attributes = {};
    replaceChildren(...children) { this.children = children; }
    querySelectorAll() { return this.children; }
    setAttribute(name, value) { this.attributes[name] = value; }
  }

  const rooms = [['A', '0'], ['A', '1'], ['A', '3'], ['B', '3'], ['B', 'unknown']].map(([building, floor], index) => {
    const label = { hidden: false, dataset: { building, floor, floorLabel: floor === 'unknown' ? 'Chưa có tầng' : `Tầng ${floor}` } };
    const input = Object.assign(new Element(), { value: String(index + 1), checked: false, closest: () => label });
    return { input, label };
  });
  const selectors = new Map(['empty', 'count', 'floor-options', 'select-visible', 'clear-rooms'].map(name => [name, new Element()]));
  const floorOptions = selectors.get('floor-options');
  const form = new Element();
  const controls = {
    '[data-maintenance-room-empty]': selectors.get('empty'),
    '[data-maintenance-room-count]': selectors.get('count'),
    '[data-maintenance-floor-options]': floorOptions,
    '[data-maintenance-select-visible]': selectors.get('select-visible'),
    '[data-maintenance-clear-rooms]': selectors.get('clear-rooms'),
  };
  form.querySelector = selector => controls[selector];
  form.querySelectorAll = () => rooms.map(({ input }) => input);

  const window = {};
  vm.runInNewContext(fs.readFileSync('public/admin/assets/js/maintenance-room-picker.js', 'utf8'), {
    window, Event, document: { createElement: () => new Element() },
  });
  const picker = window.HelpdeskMaintenanceRoomPicker(form);
  const button = floor => floorOptions.children.find(child => child.value === floor);
  return {
    ...picker,
    button,
    selectFloor(floor) {
      const event = new Event('click');
      Object.defineProperty(event, 'target', { value: { closest: () => button(floor) } });
      floorOptions.dispatchEvent(event);
    },
    visible: () => rooms.filter(({ label }) => !label.hidden).map(({ input }) => input.value),
    selectVisible: () => selectors.get('select-visible').dispatchEvent(new Event('click')),
  };
}

test('selects the union of selected floors and keeps checked rooms when a floor is hidden', () => {
  const fixture = pickerFixture();
  fixture.setBuildings(['A', 'B']);
  fixture.selectFloor('0');
  fixture.selectFloor('3');
  assert.deepEqual(fixture.visible(), ['1', '3', '4']);
  assert.equal(fixture.button('0').attributes['aria-pressed'], 'true');
  assert.equal(fixture.button('3').attributes['aria-pressed'], 'true');
  assert.equal(fixture.button('').attributes['aria-pressed'], 'false');

  fixture.selectVisible();
  fixture.selectFloor('0');
  assert.deepEqual(fixture.visible(), ['3', '4']);
  assert.deepEqual(Array.from(fixture.selectedRooms(), input => input.value), ['1', '3', '4']);

  fixture.setBuildings(['B']);
  assert.deepEqual(fixture.visible(), ['4']);
  assert.deepEqual(Array.from(fixture.selectedRooms(), input => input.value), ['4']);
  fixture.selectFloor('');
  assert.deepEqual(fixture.visible(), ['4', '5']);
  assert.equal(fixture.button('').attributes['aria-pressed'], 'true');
});
