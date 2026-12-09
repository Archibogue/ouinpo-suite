/* Regression checks for SQL Lab's real worker and bundled SQLite WASM.
 * Run from any directory: node tools/check-sql-worker-export.cjs
 * No browser, network service or external database is required.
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
const source = fs.readFileSync(path.join(assets, 'worker.js'), 'utf8');

async function main() {
  const SQL = await initSqlJs({locateFile: file => path.join(assets, 'runtime', file)});
  let count = 0;
  const exportedOptions = [];
  const messages = [];
  const self = {
    location: {href: 'file://' + path.join(assets, 'worker.js'), search: ''},
    OuinpoSqlAssist: assist,
    OuinpoSqlMysql: {
      exportDatabase(db, options) {
        exportedOptions.push(options);
        return mysql.exportDatabase(db, options);
      }
    },
    postMessage: message => messages.push(message)
  };
  const context = vm.createContext({
    self, URL, Uint8Array, TextDecoder, TextEncoder, console,
    importScripts() {},
    initSqlJs: () => Promise.resolve(SQL)
  });
  vm.runInContext(source, context, {filename: 'worker.js'});
  async function call(action, extra = {}) {
    const id = messages.length + 1;
    await self.onmessage({data: {id, action, ...extra}});
    const result = messages.at(-1);
    assert.equal(result.id, id, 'The worker must answer the current request');
    return result;
  }
  async function run(sql) {
    const result = await call('run', {sql});
    assert.equal(result.error, undefined, result.error);
    return result;
  }
  async function rows(sql) {
    return JSON.parse(JSON.stringify((await run(sql)).results[0]?.values || []));
  }
  async function check(name, test) {
    await test();
    count++;
    process.stdout.write('OK ' + name + '\n');
  }
  await call('open');
  await run("CREATE TABLE METIERS (id INTEGER PRIMARY KEY, metier TEXT NOT NULL); INSERT INTO METIERS VALUES (1, 'Développeur web');");

  await check('TEMP tables cannot disappear behind a success message', async () => {
    const result = await call('run', {sql: "INSERT INTO METIERS VALUES (2, 'Non conservé'); CREATE TEMP TABLE TEMP_T (id INTEGER); INSERT INTO TEMP_T VALUES (7);"});
    assert.match(result.error, /temporaire|TEMP/);
    assert.deepEqual(await rows('SELECT id FROM METIERS;'), [[1]], 'Failure must preserve the previous main database');
  });
  await check('TEMP views and triggers are also refused', async () => {
    for (const sql of [
      'CREATE TEMP VIEW TEMP_V AS SELECT * FROM METIERS;',
      'CREATE TEMP TRIGGER TEMP_TR AFTER INSERT ON METIERS BEGIN UPDATE METIERS SET metier = metier; END;'
    ]) {
      assert.match((await call('run', {sql})).error, /temporaire|TEMP/);
    }
    assert.deepEqual(await rows('SELECT id FROM METIERS;'), [[1]]);
  });
  await check('A TEMP name beginning with SQLITEX is not mistaken for an internal object', async () => {
    assert.match((await call('run', {sql: 'CREATE TEMP TABLE SQLITEX (id INTEGER);'})).error, /temporaire|TEMP/);
  });
  await check('TEMP objects created and dropped within one script remain usable', async () => {
    const result = await run('CREATE TEMP TABLE TEMP_T (id INTEGER PRIMARY KEY AUTOINCREMENT); INSERT INTO TEMP_T VALUES (7); SELECT id FROM TEMP_T; DROP TABLE TEMP_T;');
    assert.deepEqual(JSON.parse(JSON.stringify(result.results[0].values)), [[7]]);
    assert.deepEqual(await rows('SELECT id FROM METIERS;'), [[1]]);
  });
  await check('Attached databases cannot disappear behind a success message', async () => {
    const result = await call('run', {sql: "INSERT INTO METIERS VALUES (2, 'Non conservé'); ATTACH DATABASE ':memory:' AS annexe; CREATE TABLE annexe.EXTRA (id INTEGER); INSERT INTO annexe.EXTRA VALUES (7);"});
    assert.match(result.error, /attachée|DETACH/);
    assert.deepEqual(await rows('SELECT id FROM METIERS;'), [[1]]);
  });
  await check('An attached database explicitly detached before completion is allowed', async () => {
    const result = await run("ATTACH DATABASE ':memory:' AS annexe; CREATE TABLE annexe.EXTRA (id INTEGER); INSERT INTO annexe.EXTRA VALUES (7); SELECT id FROM annexe.EXTRA; DETACH DATABASE annexe;");
    assert.deepEqual(JSON.parse(JSON.stringify(result.results[0].values)), [[7]]);
    assert.deepEqual(await rows('SELECT id FROM METIERS;'), [[1]]);
  });
  await check('Ordinary SQLITEX tables stay visible in the returned schema', async () => {
    const result = await run('CREATE TABLE SQLITEX (id INTEGER);');
    assert.ok(result.schema[0].values.some(row => row[0] === 'SQLITEX'));
  });
  await check('Foreign keys remain enforced after a snapshot', async () => {
    await run('CREATE TABLE LIENS (id INTEGER PRIMARY KEY, id_metier INTEGER REFERENCES METIERS(id));');
    const result = await call('run', {sql: 'INSERT INTO LIENS VALUES (1, 999);'});
    assert.match(result.error, /FOREIGN KEY/);
    assert.deepEqual(await rows('SELECT id FROM LIENS;'), []);
  });
  await check('MySQL export forwards the selected collation and leaves the active base intact', async () => {
    const other = new SQL.Database();
    other.run("CREATE TABLE EXPORT_SOURCE (id INTEGER PRIMARY KEY, libelle TEXT); INSERT INTO EXPORT_SOURCE VALUES (4, 'Autre base');");
    const bytes = other.export();
    other.close();
    for (const collation of ['utf8mb4_bin', 'utf8mb4_unicode_ci']) {
      const result = await call('exportMysql', {bytes, collation});
      assert.equal(result.error, undefined, result.error);
      assert.equal(exportedOptions.at(-1).collation, collation);
      assert.match(result.sql, /CREATE TABLE `EXPORT_SOURCE`/);
      assert.doesNotMatch(result.sql, /CREATE TABLE `METIERS`/);
      assert.deepEqual(await rows('SELECT id, metier FROM METIERS;'), [[1, 'Développeur web']]);
    }
  });
  await check('An invalid export request leaves the active database available', async () => {
    assert.ok((await call('exportMysql')).error);
    assert.deepEqual(await rows('SELECT id FROM METIERS;'), [[1]]);
  });
  await check('The SQL size limit counts UTF-8 bytes consistently with server saves', async () => {
    const sql = '-- ' + 'é'.repeat(50001) + '\nSELECT 1;';
    assert.ok(sql.length < 100000);
    assert.ok(Buffer.byteLength(sql, 'utf8') > 100000);
    assert.match((await call('run', {sql})).error, /100 Ko.*UTF-8/);
    assert.deepEqual(await rows('SELECT id FROM METIERS;'), [[1]]);
  });
  process.stdout.write(count + ' worker regression checks passed.\n');
}
main().catch(error => {console.error(error);process.exitCode = 1;});
