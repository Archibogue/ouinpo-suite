import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const listeners = {};
const title = { value: 'Mon travail libre', addEventListener: (event, callback) => { listeners.input = callback; } };
const select = {
    value: '0', selectedIndex: 0,
    options: [{ dataset: {} }, { dataset: { title: 'Devoir 1_Classe-Test_Fictif_Echantillon' } }],
    addEventListener: (event, callback) => { listeners.change = callback; }
};
const label = {};
const form = { querySelector: (selector) => selector === '[name="ouinpo_assignment"]' ? select : selector === '[name="ouinpo_title"]' ? title : label };
vm.runInNewContext(fs.readFileSync(new URL('../assets/js/front/submissions-upload.js', import.meta.url), 'utf8'), {
    document: { querySelectorAll: () => [form] }
});
assert.equal(title.required, true);
assert.equal(title.readOnly, false);
title.value = 'Version libre corrigée';
listeners.input();
select.value = '10';
select.selectedIndex = 1;
listeners.change();
assert.equal(title.required, false, 'An automatically generated title must not require student input');
assert.equal(title.readOnly, true);
assert.equal(title.value, 'Devoir 1_Classe-Test_Fictif_Echantillon');
assert.equal(label.textContent, 'Titre généré automatiquement');
select.value = '0';
select.selectedIndex = 0;
listeners.change();
assert.equal(title.required, true, 'Switching back to free submission must restore required title');
assert.equal(title.readOnly, false);
assert.equal(title.value, 'Version libre corrigée');
console.log('Free/assigned title requirements, generated titles and free-title preservation: OK.');
