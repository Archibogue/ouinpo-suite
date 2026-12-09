import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

// A minimal DOM/transport double exercises real client handlers, without a browser.
const source = fs.readFileSync(new URL('../assets/js/front/online-assessments.js', import.meta.url), 'utf8');
const elements = new Map();
const element = key => {
  if (!elements.has(key)) elements.set(key, {textContent: '', value: '', disabled: false, hidden: false, dataset: {}, listeners: {},
    classList: {toggle() {}}, addEventListener(type, fn) { this.listeners[type] = fn; },
    setAttribute(k) { this[k] = true; }, removeAttribute(k) { this[k] = false; }, insertAdjacentHTML() {},
    querySelector: element, querySelectorAll: selector => selector.includes('data-answer') ? answers : []});
  return elements.get(key);
};
const answers = [element('answer1'), element('answer2')]; answers[0].dataset.answer = 'q1'; answers[1].dataset.answer = 'q2';
const root = element('root'); root.dataset = {teacher: '0', session: '12', root: '/api/', nonce: 'test', home: '/'};
let revision = 0, status = 'working', requestCount = 0, nextResult = null;
const calls = [], intervals = [];
const response = () => ({title: 'Test', instructions: '', tools: '', mode: 'home', opens: 1, closes: 9999999999, duration: 60, extra: 0, now: Date.now()/1000,
  questions: [{id:'q1', type:'code', points:2, prompt:'Code'}, {id:'q2', type:'text', points:1, prompt:'Texte'}],
  resources: [], copy: {revision, status, deadline: Date.now()/1000 + 3600, answers: {}}});
const context = vm.createContext({document: {querySelectorAll: () => [root], addEventListener() {}}, window: {addEventListener() {}},
  crypto: {randomUUID: () => 'request-' + String(++requestCount).padStart(20,'0')}, Date, Object, String, Number, Map, JSON, Error, Promise,
  setInterval: fn => (intervals.push(fn), intervals.length), clearInterval() {}, setTimeout: () => 1, clearTimeout() {},
  AbortController, confirm: () => true, structuredClone,
  fetch: async (url, options) => {
    calls.push({url, body: options.body ? JSON.parse(options.body) : null});
    if (nextResult) return await nextResult();
    return {ok:true, json:async()=>response()};
  }});
vm.runInContext(source, context);
await new Promise(resolve => setImmediate(resolve));
assert.match(element('[data-message]').textContent, /chargée depuis le serveur/);
answers[0].value = 'first'; answers[0].listeners.input();
let deliver;
nextResult = () => new Promise(resolve => { deliver = resolve; });
const firstSave = element('[data-save]').onclick();
await new Promise(resolve => setImmediate(resolve));
assert.match(element('[data-message]').textContent, /en cours/);
assert.doesNotMatch(element('[data-message]').textContent, /confirmée/);
answers[0].value = 'new edit while saving'; answers[0].listeners.input();
revision = 1; deliver({ok:true,json:async()=>response()}); await firstSave;
assert.match(element('[data-message]').textContent, /nouvelles modifications en attente/);
nextResult = async () => { throw new Error('network lost'); };
await element('[data-save]').onclick();
const lost = calls.at(-1).body;
assert.match(element('[data-message]').textContent, /non confirmée/);
assert.equal(answers[0].value, 'new edit while saving');
nextResult = null; revision = 2;
await element('[data-retry]').onclick();
assert.deepEqual(calls.at(-1).body, lost, 'Retry must replay the exact body and idempotency key');
assert.match(element('[data-message]').textContent, /confirmée par le serveur/);
nextResult = async () => ({ok:false,status:409,json:async()=>({message:'Concurrent save'})});
answers[0].value = 'conflict'; answers[0].listeners.input();
await element('[data-save]').onclick();
const count = calls.length;
for (const fn of intervals) fn();
await new Promise(resolve => setImmediate(resolve));
assert.equal(calls.length, count, 'Conflict must stop autosave instead of overwriting another page');
assert.equal(answers[0].value, 'conflict');
console.log('Client: server acknowledgments, edits during flight, exact network retry, text preservation and concurrent-save stop passed.');
