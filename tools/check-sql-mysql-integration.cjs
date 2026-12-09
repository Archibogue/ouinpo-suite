const assert=require('node:assert/strict'),path=require('node:path'),fs=require('node:fs'),vm=require('node:vm'),{spawnSync}=require('node:child_process');
const base=path.join(__dirname,'../src/Modules/SqlLab/assets');
const init=require(path.join(base,'runtime/sql-wasm.js'));
const {exportDatabase}=require(path.join(base,'mysql-export.js'));
(async()=>{
 const SQL=await init({locateFile:f=>path.join(base,'runtime',f)});let passed=0;
 function test(label,fn){fn();passed++;console.log('PASS '+label);}
 function rejects(sql,pattern){const db=new SQL.Database();try{db.run(sql);assert.throws(()=>exportDatabase(db),pattern);}finally{db.close();}}
 const db=new SQL.Database();db.run(`PRAGMA foreign_keys=ON;
 CREATE TABLE DOMAINE(id INTEGER PRIMARY KEY AUTOINCREMENT,nom TEXT NOT NULL UNIQUE);
 CREATE TABLE METIER(id INTEGER PRIMARY KEY,nom TEXT NOT NULL,description TEXT DEFAULT 'à compléter',domaine_id INTEGER NOT NULL REFERENCES DOMAINE(id) ON UPDATE CASCADE ON DELETE RESTRICT,niveau INTEGER CHECK(niveau >= 0 AND niveau <= 8),note REAL,contenu BLOB);
 CREATE INDEX idx_metier ON METIER(nom);
 CREATE TABLE LIEN(metier_id INTEGER REFERENCES METIER(id),domaine_id INTEGER REFERENCES DOMAINE(id),PRIMARY KEY(metier_id,domaine_id));
 CREATE TABLE GRAND(nombre INTEGER,texte TEXT);
 INSERT INTO DOMAINE VALUES(1,'Numérique'),(12,'Supprimé');DELETE FROM DOMAINE WHERE id=12;
 INSERT INTO METIER VALUES(0,'Métier zéro','',1,0,0.12345678901234567,X'0001FEFF');
 INSERT INTO METIER VALUES(1,'L''informatique 😀','description',1,5,NULL,NULL);
 INSERT INTO LIEN VALUES(1,1);INSERT INTO GRAND VALUES(9223372036854775806,'texte');`);
 const long='É'.repeat(2500)+'\n\\ chemin\0fin';const st=db.prepare('UPDATE METIER SET description=? WHERE id=1');st.run([long]);st.free();
 db.run('WITH RECURSIVE n(x) AS(VALUES(1) UNION ALL SELECT x+1 FROM n WHERE x<1205) INSERT INTO GRAND SELECT x,\'ligne\' FROM n;');
 const before=Buffer.from(db.export());db.run('PRAGMA foreign_keys=ON');const dump=exportDatabase(db);
 test('complete data beyond display limit',()=>{assert.equal(dump.tables,4);assert.equal(dump.rows,1210);assert.equal((dump.sql.match(/INSERT INTO/g)||[]).length,1210);});
 test('relationships, defaults, indexes and checks',()=>{for(const part of ['FOREIGN KEY','ON DELETE RESTRICT','ON UPDATE CASCADE','UNIQUE KEY','KEY `osql_idx_','CHECK (','AUTO_INCREMENT=13','DEFAULT (CONVERT'])assert(dump.sql.includes(part),part);});
 test('exact large integer, text, blob and zero IDs',()=>{assert(dump.sql.includes('9223372036854775806'));assert(dump.sql.includes("X'0001FEFF'"));assert(dump.sql.includes(Buffer.from(long).toString('hex').toUpperCase()));assert(dump.sql.includes('NO_AUTO_VALUE_ON_ZERO'));});
 test('export leaves original database untouched',()=>assert.deepEqual(Buffer.from(db.export()),before));
 for(const [label,sql,pattern] of [
 ['empty database','',/aucune table/],
 ['view','CREATE TABLE T(id INTEGER);CREATE VIEW v AS SELECT * FROM T',/vues/],
 ['trigger','CREATE TABLE T(id INTEGER);CREATE TRIGGER tr AFTER INSERT ON T BEGIN SELECT 1;END;',/déclencheurs/],
 ['partial index','CREATE TABLE T(id INTEGER);CREATE INDEX ix ON T(id) WHERE id>0',/partiel/],
 ['expression index','CREATE TABLE T(nom TEXT);CREATE INDEX ix ON T(lower(nom))',/calculé/],
 ['generated column','CREATE TABLE T(id INTEGER,g INTEGER AS(id+1))',/générées/],
 ['custom collation','CREATE TABLE T(nom TEXT COLLATE NOCASE)',/COLLATE/],
 ['unsupported check','CREATE TABLE T(id INTEGER CHECK(typeof(id)=\'integer\'))',/CHECK non portable/],
 ['type mismatch','CREATE TABLE T(id INTEGER);INSERT INTO T VALUES(\'oops\')',/incompatible/],
 ['long indexed text',"CREATE TABLE T(nom TEXT UNIQUE);INSERT INTO T SELECT replace(hex(zeroblob(300)),'0','a')",/255/],
 ['orphan foreign key','CREATE TABLE P(id INTEGER PRIMARY KEY);CREATE TABLE T(id INTEGER REFERENCES P);INSERT INTO T VALUES(9)',/étrangères invalides/],
 ['unsupported type','CREATE TABLE T(d DATE)',/type DATE/],
 ['default expression','CREATE TABLE T(d TEXT DEFAULT CURRENT_TIMESTAMP)',/défaut non portable/],
 ['nullable primary key','CREATE TABLE T(id TEXT PRIMARY KEY);INSERT INTO T VALUES(NULL)',/primaire NULL/],
 ['primary key order','CREATE TABLE T(id INTEGER PRIMARY KEY DESC)',/descendant/],
 ['deferred FK','CREATE TABLE P(id INTEGER PRIMARY KEY);CREATE TABLE T(id INTEGER REFERENCES P DEFERRABLE INITIALLY DEFERRED)',/DEFERRABLE/],
 ])test('refuses without partial file: '+label,()=>rejects(sql,pattern));
 test('quoted SQL names cannot inject statements',()=>{const quoted=new SQL.Database();quoted.run('CREATE TABLE "T`; DROP TABLE X; --"("a`b" TEXT);');const result=exportDatabase(quoted);assert(result.sql.includes('`T``; DROP TABLE X; --`'));quoted.close();});
 const cycle=new SQL.Database();cycle.run('PRAGMA foreign_keys=OFF;CREATE TABLE A(id INTEGER PRIMARY KEY,b INTEGER REFERENCES B(id));CREATE TABLE B(id INTEGER PRIMARY KEY,a INTEGER REFERENCES A(id));INSERT INTO A VALUES(1,1);INSERT INTO B VALUES(1,1);');const cycleDump=exportDatabase(cycle);
 test('cyclic references created after loading with FK checks enabled',()=>assert(cycleDump.sql.indexOf('ALTER TABLE')>cycleDump.sql.indexOf('COMMIT;')));
 let result;const ctx={URL,Uint8Array,TextEncoder,TextDecoder,Error,JSON,importScripts(){},initSqlJs:()=>Promise.resolve(SQL),self:{location:{href:'http://localhost/assets/worker.js'},postMessage:r=>result=r}};vm.createContext(ctx);
 for(const f of ['sql-assist.js','mysql-export.js','worker.js'])vm.runInContext(fs.readFileSync(path.join(base,f),'utf8'),ctx);
 await ctx.self.onmessage({data:{id:1,action:'open',bytes:db.export()}});assert(!result.error,result.error);
 await ctx.self.onmessage({data:{id:2,action:'exportMysql',bytes:db.export()}});
 test('worker exports active bytes rather than editor content',()=>{assert(!result.error,result.error);assert.equal(result.rows,1210);assert.equal(result.id,2);});
 await ctx.self.onmessage({data:{id:3,action:'exportMysql',bytes:new Uint8Array([1,2,3])}});test('worker reports corrupt input',()=>assert(result.error));
 await ctx.self.onmessage({data:{id:4,action:'run',sql:'SELECT COUNT(*) FROM METIER;'}});test('failed export preserves worker state',()=>{assert(!result.error,result.error);assert.equal(result.results[0].values[0][0],2);});
 if(process.argv.includes('--mysql-test')){
  const mysql=process.env.MYSQL_BIN||'C:/xampp/mysql/bin/mysql.exe',port=process.env.MYSQL_PORT||'3397',schema='osql_export_test_'+process.pid;
  const call=(sql,database)=>{const r=spawnSync(mysql,['--host=127.0.0.1','--port='+port,'--user=root','--batch','--raw','--skip-column-names','--default-character-set=utf8mb4',...(database?['--database='+database]:[])],{input:sql,encoding:'utf8',maxBuffer:20e6});if(r.error)throw r.error;if(r.status!==0)throw Error(r.stderr);return r.stdout.trim();};
  try{
   console.log('Target '+call('SELECT VERSION();'));call('CREATE DATABASE `'+schema+'` CHARACTER SET utf8mb4 COLLATE utf8mb4_bin;');call(dump.sql,schema);
   test('real SQL server imports all rows',()=>assert.equal(call('SELECT COUNT(*) FROM GRAND;',schema),'1206'));
   test('real SQL server preserves integer precision',()=>assert.equal(call('SELECT MAX(nombre) FROM GRAND;',schema),'9223372036854775806'));
   test('real SQL server preserves zero, accents, emoji, NUL and long text',()=>{assert.equal(call('SELECT HEX(description) FROM METIER WHERE id=1;',schema),Buffer.from(long).toString('hex').toUpperCase());assert.equal(call('SELECT HEX(nom) FROM METIER WHERE id=1;',schema),Buffer.from("L'informatique 😀").toString('hex').toUpperCase());assert.equal(call('SELECT COUNT(*) FROM METIER WHERE id=0;',schema),'1');assert.equal(call('SELECT HEX(contenu) FROM METIER WHERE id=0;',schema),'0001FEFF');});
   test('real SQL server resumes sequence and default',()=>{call("INSERT INTO DOMAINE(nom) VALUES('Nouveau');INSERT INTO METIER(nom,domaine_id) VALUES('Ajouté',13);",schema);assert.equal(call("SELECT id FROM DOMAINE WHERE nom='Nouveau';",schema),'13');assert.equal(call("SELECT HEX(description) FROM METIER WHERE nom='Ajouté';",schema),Buffer.from('à compléter').toString('hex').toUpperCase());});
   test('real SQL server enforces FK, unique and CHECK',()=>{for(const sql of ["INSERT INTO METIER(id,nom,domaine_id) VALUES(4,'x',999);","INSERT INTO DOMAINE(nom) VALUES('Numérique');","UPDATE METIER SET niveau=-1 WHERE id=1;"]){assert.throws(()=>call(sql,schema));}});
   call('DROP DATABASE `'+schema+'`;CREATE DATABASE `'+schema+'` CHARACTER SET utf8mb4;',undefined);call(cycleDump.sql,schema);test('real SQL server imports cyclic FK graph',()=>assert.equal(call('SELECT COUNT(*) FROM A JOIN B ON A.b=B.id;',schema),'1'));
  }finally{call('DROP DATABASE IF EXISTS `'+schema+'`;');}
 }
 db.close();cycle.close();console.log(passed+' export scenarios passed');
})().catch(e=>{console.error(e);process.exitCode=1;});

