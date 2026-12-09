import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

class Element {
  constructor(tag, text = '') { this.tag = tag; this.textContent = text; this.children = []; this.listeners = {}; this.disabled = false; this.dataset = {}; this.value = ''; }
  append(...nodes) { nodes.forEach(n => { n.parent = this; this.children.push(n); }); }
  prepend(...nodes) { nodes.forEach(n => { n.parent = this; }); this.children.unshift(...nodes); }
  replaceChildren(...nodes) { this.children = []; this.append(...nodes); }
  remove() { this.parent.children = this.parent.children.filter(n => n !== this); }
  setAttribute(key, value) { this[key] = value; }
  addEventListener(event, fn) { this.listeners[event] = fn; }
  querySelectorAll(query) { const tags = query.split(','); return flatten(this).slice(1).filter(n => tags.includes(n.tag)); }
}
const flatten = n => [n, ...n.children.flatMap(flatten)];
const clone = x => JSON.parse(JSON.stringify(x));
const definition = JSON.parse(fs.readFileSync(new URL('./templates/patadesk/SPOPI-qualification-v4.json', import.meta.url)));
const records = new Map();
const assignments = new Set();
let failTarget = true;
const calls = [];
const api = async (path, method = 'GET', body) => {
  calls.push({path, method, body});
  if (path === '/attempts') return [];
  if (path.startsWith('/targets')) return [{type:'class',id:'10',label:'Classe A'}, {type:'subgroup',id:'10:B',label:'Groupe B'}];
  if (path === '/scenarios') {
    if (method === 'GET') return clone([...records.values()]);
    assert.equal(body.status, 'draft');
    const record = {...clone(body), id: records.size + 1, revision: 1, title: body.definition.title};
    records.set(record.id, record); return clone(record);
  }
  const id = Number(path.split('/')[2]);
  if (path.endsWith('/assignments')) {
    assert.equal(records.get(id).status, 'published');
    if (body.target === '10:B' && failTarget) throw new Error('Accès refusé');
    assignments.add(`${id}:${body.type}:${body.target}`); return {ok:true};
  }
  const record = records.get(id);
  if (method === 'PATCH') {
    assert.equal(body.revision, record.revision);
    Object.assign(record, clone(body), {revision: record.revision + 1});
  }
  return clone(record);
};
const el = (tag, text) => new Element(tag, text);
const errors = [];
const ui = {api, el, error: (root,e) => errors.push(e.message), button(text, fn) {
  const node = el('button', text); node.addEventListener('click', fn); return node;
}, field(parent, label) { const node = el('input'); parent.append(node); return node; }};
const window = {OuinpoTicketUI: ui, OuinpoTicketing: {name:'PataDesk'}};
const source = fs.readFileSync(new URL('../assets/js/admin/ticket-simulator-admin.js', import.meta.url), 'utf8');
vm.runInNewContext(source.replace(/  document\s*\n/, '  window.TestAdmin = Admin;\n  document\n'), {window, document:{querySelectorAll:()=>[]}});
const admin = Object.create(window.TestAdmin.prototype);
admin.root = el('main'); admin.manage = true;
await admin.home(); assert.deepEqual(errors, []);
const click = async text => {
  const node = flatten(admin.root).find(n => n.tag === 'button' && n.textContent === text);
  assert.ok(node, text); await node.listeners.click();
};
const input = flatten(admin.root).find(n => n.type === 'file');
assert.equal(input.multiple, true);
const file = (name, value) => ({name, size:100, text: async () => JSON.stringify(value)});
input.files = [file('one.json',definition),file('catalogue.json',{scenarios:[]}),file('two.json', {...definition,title:'Deuxième'})];
input.listeners.change(); await click('Importer en brouillons');
assert.equal(records.size, 2);
assert.ok(flatten(admin.root).some(n => n.textContent.includes('catalogue.json : Format')));
await click('Importer en brouillons'); assert.equal(records.size, 2, 'Retry does not duplicate successful imports');
await click('Afficher / rechercher les destinataires');
const targets = flatten(admin.root).filter(n => n.type === 'checkbox' && !n['aria-label']);
targets.forEach(n => { n.checked = true; n.listeners.change(); });
await click('Publier et affecter la sélection');
assert.equal(assignments.size, 2);
assert.ok([...records.values()].every(r => r.status === 'published'));
assert.ok(flatten(admin.root).some(n => n.textContent.includes('1/2 affectations réussies')));
failTarget = false;
await click('Publier et affecter la sélection');
assert.equal(assignments.size, 4, 'Retry completes failed recipients without duplicate assignments');
assert.equal(calls.filter(c => c.method === 'PATCH').length, 2, 'Retry does not republish');
await click('Tout sélectionner'); records.get(1).revision++;
const previousCalls = calls.length;
await click('Publier la sélection');
assert.ok(flatten(admin.root).some(n => n.textContent.includes('modifié ailleurs')));
assert.equal(calls.slice(previousCalls).filter(c => c.method === 'PATCH').length, 0, 'Stale scenario is not overwritten');
assert.equal(admin.batchRunning, false);
assert.ok(flatten(admin.root).filter(n => ['button','input'].includes(n.tag)).every(n => !n.disabled));
console.log('Bulk operations passed: multi-file import, invalid file isolation, retry, publication, multiple recipients, partial failures and revision conflicts.');
