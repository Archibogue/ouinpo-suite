const fs=require('fs'),vm=require('vm'),assert=require('assert');
fs.mkdirSync(require('path').join(__dirname,'../tmp'),{recursive:true});
const init=require('../src/Modules/SqlLab/assets/runtime/sql-wasm.js');
(async()=>{
const SQL=await init({locateFile:f=>require('path').join(__dirname,'../src/Modules/SqlLab/assets/runtime',f)});
let handler,result;
const ctx={Uint8Array,URL,Error,JSON,importScripts(){},initSqlJs:()=>Promise.resolve(SQL),self:{location:{href:'http://localhost/assets/worker.js'},postMessage:r=>result=r}};
vm.createContext(ctx);vm.runInContext(fs.readFileSync(require('path').join(__dirname,'../src/Modules/SqlLab/assets/sql-assist.js'),'utf8'),ctx);vm.runInContext(fs.readFileSync(require('path').join(__dirname,'../src/Modules/SqlLab/assets/mysql-export.js'),'utf8'),ctx);vm.runInContext(fs.readFileSync(require('path').join(__dirname,'../src/Modules/SqlLab/assets/worker.js'),'utf8'),ctx);
let n=0;async function call(action,extra={}){result=null;await ctx.self.onmessage({data:{id:++n,action,...extra}});return result;}
assert(!(await call('open')).error);let tests=1;
const good=async sql=>{const r=await call('run',{sql});assert(!r.error,r.error);tests++;return r;};
const bad=async(sql,pattern)=>{const r=await call('run',{sql});assert(r.error && pattern.test(r.error),r.error);tests++;};
await good("CREATE TABLE SECTEUR(id INTEGER PRIMARY KEY,nom TEXT);CREATE TABLE METIER(id INTEGER PRIMARY KEY,nom TEXT NOT NULL,secteur_id INTEGER REFERENCES SECTEUR(id));INSERT INTO SECTEUR VALUES(1,'Numérique');INSERT INTO METIER VALUES(1,'Développeur',1);SELECT m.nom,s.nom FROM METIER m JOIN SECTEUR s ON s.id=m.secteur_id;");
await bad("INSERT INTO METIER VALUES(2,'Invalide',99)",/FOREIGN KEY/);
await bad('PRAGMA foreign_keys=OFF',/étrangères/);
await bad('CREATE TABLE TEST(id);INSERT INTO table_inexistante VALUES(1)',/no such table/);
let r=await good("SELECT count(*) FROM sqlite_schema WHERE name='TEST'");assert.equal(r.results[0].values[0][0],0);tests++;
await good("BEGIN;INSERT INTO SECTEUR VALUES(2,'Réseaux');COMMIT;");
await bad('BEGIN;INSERT INTO SECTEUR VALUES(3,\'inachevé\')',/Transaction ouverte/);
await good("BEGIN;INSERT INTO SECTEUR VALUES(3,'Annulé');ROLLBACK;");
r=await good('SELECT count(*) FROM SECTEUR');assert.equal(r.results[0].values[0][0],2);tests++;
await good('CREATE VIEW noms AS SELECT nom FROM METIER;CREATE INDEX idx_nom ON METIER(nom);CREATE TRIGGER upper_nom AFTER INSERT ON METIER BEGIN UPDATE METIER SET nom=upper(new.nom) WHERE id=new.id;END;INSERT INTO METIER VALUES(2,\'technicien\',1);SELECT * FROM noms;');
r=await good('WITH RECURSIVE n(x) AS (VALUES(1) UNION ALL SELECT x+1 FROM n WHERE x<2000) SELECT x FROM n');assert(r.results[0].truncated);assert.equal(r.results[0].values.length,1000);tests++;
const bytes=r.bytes;r=await call('open',{bytes});assert(!r.error);tests++;
r=await good('SELECT nom FROM METIER WHERE id=2');assert.equal(r.results[0].values[0][0],'TECHNICIEN');tests++;
assert((await call('open',{bytes:new Uint8Array([1,2,3])})).error);tests++;
await bad('SELECT 1;'.repeat(201),/200 instructions/);
r=await call('run',{sql:"-- préface\nSELECT '😀;TEST';\n\n/* commentaire */\nSELEC 2;"});assert.equal(r.sqliteCode,1);assert.equal(r.sqlLine,5);assert.equal(r.statement,2);tests++;
r=await call('run',{sql:"-- FK invalide\n\nINSERT INTO METIER VALUES(50,'Erreur',99);"});assert.equal(r.sqliteCode,19);assert.equal(r.sqlLine,3);assert.equal(r.statement,1);tests++;
r=await call('run',{sql:"SELECT 1;\n-- table absente\nSELECT * FROM absent;"});assert.equal(r.sqliteCode,1);assert.equal(r.sqlLine,3);assert.equal(r.statement,2);tests++;
r=await call('run',{sql:'BEGIN;SELECT 1;'});assert(r.error);assert.equal(r.sqlLine,null);tests++;
fs.writeFileSync(require('path').join(__dirname,'../tmp/sql-lab-fixture'),bytes);
console.log(`${tests} assertions / scenarios SQLite WASM passed; SQLite ${SQL.Database?new SQL.Database().exec('SELECT sqlite_version()')[0].values[0][0]:''}`);
})().catch(e=>{console.error(e);process.exit(1)});

