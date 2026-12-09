import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

let desk = null;
const window = {};
const document = {
  querySelector: selector => selector === '[data-segfault-attempt]' ? desk : null,
  querySelectorAll: () => [],
  getElementById: () => null,
  addEventListener() {},
};
const source = fs.readFileSync(new URL('../assets/js/front/segfault.js', import.meta.url), 'utf8');
vm.runInNewContext(source.replace('function patadeskContext()', 'window.readPatadeskContext = patadeskContext; function patadeskContext()'), {window, document});
const context = () => JSON.parse(JSON.stringify(window.readPatadeskContext()));
assert.deepEqual(context(), {});
desk = {dataset:{segfaultAttempt:'12', segfaultTicket:'T1'}};
assert.deepEqual(context(), {patadesk:{attempt_id:12,ticket_id:'T1'}});
desk.dataset.segfaultTicket = 'T2';
assert.equal(context().patadesk.ticket_id, 'T2');
desk.dataset.segfaultAttempt = '15';
assert.equal(context().patadesk.attempt_id, 15);
delete desk.dataset.segfaultAttempt;
delete desk.dataset.segfaultTicket;
assert.deepEqual(context(), {});
console.log('SegFault context: absent, active attempt, ticket switch, attempt switch and cleared context passed.');
