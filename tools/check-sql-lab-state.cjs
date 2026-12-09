/* SQL Lab asynchronous-state regressions.
 * Executes the real lab.js, worker.js and bundled SQLite WASM against a small
 * DOM adapter and a delayed, simulated WordPress API. This is not a browser or
 * WordPress integration test. No external package/service is required.
 * Run: node tools/check-sql-lab-state.cjs
 */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assets = path.resolve(__dirname, '../src/Modules/SqlLab/assets');
const initSqlJs = require(path.join(assets, 'runtime/sql-wasm.js'));
const assist = require(path.join(assets, 'sql-assist.js'));
const mysql = require(path.join(assets, 'mysql-export.js'));
const labSource = fs.readFileSync(path.join(assets, 'lab.js'), 'utf8');
const workerSource = fs.readFileSync(path.join(assets, 'worker.js'), 'utf8');

function deferred() {
  let resolve;
  const promise = new Promise(done => {resolve = done;});
  return {promise, resolve};
}
async function waitFor(predicate, message = 'Expected asynchronous state was not reached') {
  const deadline = Date.now() + 10000;
  while (!predicate()) {
    if (Date.now() > deadline) throw Error(message);
    await new Promise(resolve => setTimeout(resolve, 2));
  }
}
class Element {
  constructor(tagName, document) {
    this.tagName = tagName.toUpperCase(); this.document = document;
    this.children = []; this.attributes = {}; this.value = ''; this.disabled = false;
    this.hidden = false; this.textContent = ''; this.scrollTop = 0;
    this.scrollLeft = 0; this.clientHeight = 200; this.selectionStart = 0; this.selectionEnd = 0;
    this.style = {setProperty() {}}; this.files = [];
  }
  get value() {return this._value || '';}
  set value(value) {
    value = String(value);
    this._value = this.tagName === 'SELECT' && this.children.length && !this.children.some(option => option.value === value) ? '' : value;
  }
  set innerHTML(html) {
    this.html = html;
    if (this.id !== 'osql') return;
    for (const match of html.matchAll(/<([a-z][a-z0-9-]*)([^>]*\bid="([^"]+)"[^>]*)>/gi)) {
      const element = new Element(match[1], this.document);
      element.id = match[3]; element.hidden = /\bhidden\b/.test(match[2]);
      element.disabled = /\bdisabled\b/.test(match[2]);
      if (element.tagName === 'SELECT') {
        const content = html.slice(match.index + match[0].length).split('</select>')[0];
        element.value = content.match(/<option[^>]*value="([^"]*)"/)?.[1] || '';
      }
      this.document.elements.set(element.id, element);
    }
  }
  querySelector(selector) {return this.document.elements.get(selector.replace(/^#/, '')) || new Element('div', this.document);}
  setAttribute(name, value) {this.attributes[name] = String(value);}
  removeAttribute(name) {delete this.attributes[name];}
  addEventListener() {}
  append(...children) {this.children.push(...children);}
  replaceChildren(...children) {this.children = [...children];if (this.tagName === 'SELECT') this.value = children[0]?.value || '';}
  add(option) {this.children.push(option);}
  closest() {return new Element('div', this.document);}
  getBoundingClientRect() {return {top: 0, left: 0, bottom: 500, width: 800};}
  scrollIntoView() {}
  focus() {this.document.activeElement = this;}
  contains(other) {return this.children.includes(other);}
  createTHead() {const node = new Element('thead', this.document);this.append(node);return node;}
  createTBody() {const node = new Element('tbody', this.document);this.append(node);return node;}
  insertRow() {const node = new Element('tr', this.document);this.append(node);return node;}
  insertCell() {const node = new Element('td', this.document);this.append(node);return node;}
  click() {if (this.tagName === 'A') this.document.downloads.push({name: this.download, blob: this.document.objects.get(this.href)});}
}

async function main() {
  const SQL = await initSqlJs({locateFile: file => path.join(assets, 'runtime', file)});
  function payload(label) {
    const db = new SQL.Database();
    db.run('CREATE TABLE METIERS (id INTEGER PRIMARY KEY, metier TEXT NOT NULL);');
    db.run('INSERT INTO METIERS VALUES (1, ?);', [label]);
    const bytes = db.export(); db.close();
    return {db: Buffer.from(bytes).toString('base64'), sql: '-- ' + label + '\nSELECT * FROM METIERS;'};
  }
  function label(saved) {
    const db = new SQL.Database(Buffer.from(saved.db, 'base64'));
    try {return db.exec('SELECT metier FROM METIERS')[0]?.values[0]?.[0];}
    finally {db.close();}
  }
  let completed = 0;
  async function fixture() {
    const state = {
      rows: new Map([
        [1, {id: 1, title: 'Base A', kind: 'work', owner: 1, owner_label: 'Élève', parent: 0, rev: 1, payload: payload('Base A'), versions: [{id: 101, rev: 0, updated: '2026-12-01 10:00:00'}]}],
        [2, {id: 2, title: 'Base B', kind: 'work', owner: 1, owner_label: 'Élève', parent: 0, rev: 1, payload: payload('Base B'), versions: []}],
        [101, {id: 101, title: 'Base A', kind: 'version', owner: 1, parent: 1, rev: 0, payload: payload('Version restaurée A'), versions: []}]
      ]), calls: [], saves: [], workerCalls: [], gate: null, nextId: 3
    };
    const document = {
      elements: new Map(), downloads: [], objects: new Map(), activeElement: null,
      getElementById(id) {return this.elements.get(id);},
      createElement(tag) {return new Element(tag, this);},
      addEventListener() {}
    };
    const root = new Element('div', document); root.id = 'osql'; document.elements.set('osql', root);
    class Option extends Element {
      constructor(text, value) {super('option', document);this.textContent = text;this.value = String(value);}
    }
    class BrowserURL extends URL {
      static createObjectURL(blob) {const id = 'blob:sql-lab/' + document.objects.size;document.objects.set(id, blob);return id;}
      static revokeObjectURL(id) {document.objects.delete(id);}
    }
    const timers = new Set(), workers = new Set();
    const schedule = (fn, delay) => {
      const timer = setTimeout(() => {timers.delete(timer);fn();}, delay);
      timers.add(timer);return timer;
    };
    const cancel = timer => {timers.delete(timer);clearTimeout(timer);};
    class Worker {
      constructor() {
        this.closed = false; workers.add(this);
        const host = this;
        const self = {
          location: {href: 'file://' + path.join(assets, 'worker.js'), search: ''},
          OuinpoSqlAssist: assist, OuinpoSqlMysql: mysql,
          postMessage(message) {queueMicrotask(() => {if (!host.closed) host.onmessage?.({data: structuredClone(message)});});}
        };
        this.self = self;
        vm.runInContext(workerSource, vm.createContext({self, URL, Uint8Array, TextDecoder, TextEncoder, console, importScripts() {}, initSqlJs: () => Promise.resolve(SQL)}), {filename: 'worker.js'});
      }
      postMessage(message) {
        state.workerCalls.push(structuredClone(message));
        Promise.resolve().then(() => this.self.onmessage({data: structuredClone(message)})).catch(error => {if (!this.closed) this.onerror?.(error);});
      }
      terminate() {this.closed = true; workers.delete(this);}
    }
    state.pause = (method, id) => {
      const arrived = deferred(), released = deferred();
      state.gate = {method, id, arrived, released};
      return {hasArrived: () => !!state.gate?.started, release: released.resolve};
    };
    async function fetch(url, options = {}) {
      const method = options.method || 'GET';
      const suffix = new URL(url).pathname.slice('/api/items'.length);
      const id = suffix ? Number(suffix.slice(1)) : 0;
      const data = options.body ? JSON.parse(options.body) : null;
      state.calls.push({method, id, data});
      const gate = state.gate;
      if (gate && gate.method === method && gate.id === id) {gate.started = true;gate.arrived.resolve();await gate.released.promise;state.gate = null;}
      let body, status = 200;
      if (method === 'GET') {
        body = id ? state.rows.get(id) : [...state.rows.values()].filter(row => row.kind === 'work');
        if (!body) {status = 404;body = {message: 'Base inconnue'};}
      } else if (method === 'POST' && !id) {
        const createdId = state.nextId++;
        state.rows.set(createdId, {id: createdId, title: data.title, kind: 'work', owner: 1, owner_label: 'Élève', parent: 0, rev: 1, payload: data.payload, versions: []});
        body = {id: createdId, rev: 1};
      } else if (method === 'POST') {
        const row = state.rows.get(id);
        if (!row || row.rev !== data.rev) {status = 409;body = {message: 'Conflit'};}
        else {state.saves.push({id, payload: data.payload});row.payload = data.payload;row.rev++;body = {id, rev: row.rev};}
      } else if (method === 'DELETE') {state.rows.delete(id);body = {deleted: true};}
      else {status = 405;body = {message: 'Méthode inconnue'};}
      const snapshot = structuredClone(body);
      return {ok: status >= 200 && status < 300, status, json: async () => snapshot};
    }
    const window = {OuinpoSqlAssist: assist, addEventListener() {}};
    const context = vm.createContext({
      window, document, URL: BrowserURL, Uint8Array, TextDecoder, TextEncoder, Blob, Worker,
      Option, AbortController, console, fetch, setTimeout: schedule, clearTimeout: cancel,
      btoa: value => Buffer.from(value, 'binary').toString('base64'), atob: value => Buffer.from(value, 'base64').toString('binary'),
      confirm: () => true, prompt: () => 'Base nouvelle', location: {href: 'https://sql-lab.test/'},
      OSQL: {api: 'https://sql-lab.test/api/items', worker: 'https://sql-lab.test/worker.js', uid: 1, nonce: 'test', teacher: false, admin: false},
      getComputedStyle: () => ({lineHeight: '20px', paddingTop: '0px', paddingLeft: '0px', fontWeight: '400', fontSize: '14px', fontFamily: 'monospace'})
    });
    vm.runInContext(labSource, context, {filename: 'lab.js'});
    const node = id => document.elements.get('ol-' + id);
    const click = id => node(id).onclick({preventDefault() {}});
    const select = (id, value) => {node(id).value = String(value);node(id).onchange?.();};
    await waitFor(() => node('list').children.length === 3, 'Initial list did not load');
    select('list', 1);
    await waitFor(() => node('status').textContent.includes('Base ouverte : Base A'), 'Base A did not open');
    return {state, document, node, click, select, dispose() {state.gate?.released.resolve();for (const timer of timers) clearTimeout(timer);for (const worker of workers) worker.terminate();}};
  }
  async function trySwitch(fixture) {
    const {node, state, select} = fixture;
    const before = state.calls.filter(call => call.method === 'GET' && call.id === 2).length;
    assert.equal(node('editor').disabled, true, 'Editor must be locked during replacement');
    select('list', 2);
    await waitFor(() => node('status').textContent.includes('Attendez la fin'));
    assert.equal(node('list').value, '1', 'A blocked switch must restore the active base selection');
    assert.equal(state.calls.filter(call => call.method === 'GET' && call.id === 2).length, before, 'No request for B may be started during replacement');
  }
  async function test(name, fn) {
    const current = await fixture();
    try {
      await fn(current);
      assert.equal(label(current.state.rows.get(2).payload), 'Base B', 'The unrelated base B must remain unchanged');
      assert.equal(current.state.saves.some(save => save.id === 2), false, 'A must never be saved into B');
      completed++;process.stdout.write('OK ' + name + '\n');
    } catch (error) {error.message += '\nCurrent UI status: ' + current.node('status').textContent;throw error;}
    finally {current.dispose();}
  }
  await test('Delayed restoration remains attached to its original base', async current => {
    const {state, node, click, select} = current;
    const gate = state.pause('GET', 101);
    select('history', 101);click('restore');
    await waitFor(gate.hasArrived, 'The version request did not start');
    await trySwitch(current);gate.release();
    await waitFor(() => node('status').textContent.includes('Enregistré sur le serveur'));
    assert.equal(state.saves.length, 1);assert.equal(state.saves[0].id, 1);
    assert.equal(label(state.saves[0].payload), 'Version restaurée A');
  });
  await test('A version belonging to another base is rejected before modification', async ({state, node, click, select}) => {
    state.rows.get(101).parent = 2;
    select('history', 101);click('restore');
    await waitFor(() => node('status').textContent.includes('Cette version ne correspond pas'));
    assert.equal(state.saves.length, 0);assert.equal(label(state.rows.get(1).payload), 'Base A');
    assert.equal(node('editor').disabled, false);
  });
  await test('Delayed SQLite file import cannot replace another base', async current => {
    const {state, node, click} = current;
    const released = deferred();let arrived = false;
    const buffer = Buffer.from(payload('Fichier importé A').db, 'base64');
    node('file').files = [{size: buffer.length, async arrayBuffer() {arrived = true;await released.promise;return Uint8Array.from(buffer).buffer;}}];
    const pending = node('file').onchange({target: node('file')});
    await waitFor(() => arrived);await trySwitch(current);released.resolve();await pending;
    click('save');await waitFor(() => node('status').textContent.includes('Enregistré sur le serveur'));
    assert.equal(state.saves.length, 1);assert.equal(state.saves[0].id, 1);
    assert.equal(label(state.saves[0].payload), 'Fichier importé A');
  });
  await test('Delayed SQL script import cannot overwrite another editor', async current => {
    const {state, node, click} = current;
    const script = '-- Script importé pour A\nSELECT * FROM METIERS;';
    const released = deferred();let arrived = false;
    node('script').files = [{size: Buffer.byteLength(script), async text() {arrived = true;await released.promise;return script;}}];
    const pending = node('script').onchange({target: node('script')});
    await waitFor(() => arrived);await trySwitch(current);released.resolve();await pending;
    assert.equal(node('editor').value, script);click('save');
    await waitFor(() => node('status').textContent.includes('Enregistré sur le serveur'));
    assert.equal(state.saves.length, 1);assert.equal(state.saves[0].id, 1);
    assert.equal(state.saves[0].payload.sql, script);assert.equal(label(state.saves[0].payload), 'Base A');
  });
  await test('Delayed deletion cannot clear a newly selected base', async current => {
    const {state, node, click} = current;
    const gate = state.pause('DELETE', 1);click('delete');
    await waitFor(gate.hasArrived);await trySwitch(current);gate.release();
    await waitFor(() => node('status').textContent === 'Base supprimée');
    assert.equal(state.rows.has(1), false);assert.equal(state.saves.length, 0);assert.equal(node('list').value, '');
  });
  await test('Delayed creation cannot lose a concurrent base switch', async current => {
    const {state, node, click} = current;
    const gate = state.pause('POST', 0);click('new');
    await waitFor(gate.hasArrived);await trySwitch(current);gate.release();
    await waitFor(() => node('status').textContent.includes('Base ouverte : Base nouvelle'));
    assert.equal(node('list').value, '3');assert.equal(state.saves.length, 0);assert.equal(label(state.rows.get(1).payload), 'Base A');
  });
  await test('The export UI forwards both collation choices to the real worker', async ({state, document, node, click}) => {
    for (const collation of ['utf8mb4_bin', 'utf8mb4_unicode_ci']) {
      const before = document.downloads.length;node('mysql-collation').value = collation;click('mysql');
      await waitFor(() => document.downloads.length === before + 1);
      const call = state.workerCalls.filter(message => message.action === 'exportMysql').at(-1);
      assert.equal(call.collation, collation);
      assert.ok((await document.downloads.at(-1).blob.text()).includes('COLLATE ' + collation));
    }
    assert.equal(node('list').value, '1');assert.equal(state.saves.length, 0);assert.equal(label(state.rows.get(1).payload), 'Base A');
  });
  process.stdout.write(completed + ' DOM/worker asynchronous-state checks passed.\n');
}
main().catch(error => {console.error(error);process.exitCode = 1;});
