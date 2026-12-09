if (!process.env.WP_TEST_PASSWORD) throw new Error('Définissez WP_TEST_PASSWORD pour le compte WordPress de test.');
const {chromium}=require('playwright-core'),assert=require('assert'),fs=require('fs');
(async()=>{
const browser=await chromium.launch({headless:true,executablePath:process.env.CHROME_PATH||'C:/Program Files/Google/Chrome/Application/chrome.exe'});let n=0;const prefix='Actions '+Date.now(),made=[];let teacher;
const check=(v,label)=>{assert(v,label);console.log('PASS '+label);n++;};
const wait=async(p,part)=>p.waitForFunction(text=>document.querySelector('#ol-status').textContent.includes(text),part);
const click=async(p,id,part)=>{await p.locator('#ol-'+id).click();if(part)await wait(p,part)};
async function login(user){const context=await browser.newContext();const p=await context.newPage();p.on('pageerror',e=>console.error('PAGE ERROR',e.stack));await p.goto('http://127.0.0.1:8797/wp-login.php?redirect_to='+encodeURIComponent('http://127.0.0.1:8797/?page_id=5'));await p.locator('#user_login').fill(user);await p.locator('#user_pass').fill(process.env.WP_TEST_PASSWORD);await Promise.all([p.waitForURL(u=>!u.href.includes('wp-login.php')),p.locator('#wp-submit').click()]);await p.goto(user==='prof'?'http://127.0.0.1:8797/wp-admin/admin.php?page=ouinpo-suite-sql-lab':'http://127.0.0.1:8797/?page_id=5');await p.locator('#ol-new').waitFor();await wait(p,'Choisissez');return p;}
async function idOf(p,title,kind='work'){return p.evaluate(async({title,kind})=>{const rows=await(await fetch(OSQL.api,{headers:{'X-WP-Nonce':OSQL.nonce}})).json();return rows.find(r=>r.title===title&&r.kind===kind)?.id},{title,kind});}
async function save(p){await click(p,'save');await p.waitForFunction(()=>/Enregistré|Aucune modification/.test(document.querySelector('#ol-status').textContent));}
async function run(p,sql){await p.locator('#ol-editor').fill(sql);await click(p,'run','Exécution réussie');}
try{
 teacher=await login('prof');await teacher.locator('#ol-students option[value="2"]').waitFor({state:'attached'});
 await click(teacher,'distribute','Choisissez au moins');check((await teacher.locator('#ol-teacher-status').textContent()).includes('Choisissez au moins'),'creation error is visible beside teacher button');
 await teacher.locator('#ol-title').fill(prefix+' séance vide');await teacher.locator('#ol-students').selectOption(['2','3']);await click(teacher,'distribute','Séance créée');const session=await idOf(teacher,prefix+' séance vide','space');check(session>0,'create session with no open database');
 await teacher.locator('#ol-audience-refresh').click();await teacher.waitForFunction(()=>document.querySelector('#ol-students').selectedOptions.length===0&&!document.querySelector('#ol-distribute').disabled);check(await teacher.locator('#ol-students').evaluate(e=>e.selectedOptions.length)===0,'refresh recipient lists');
 const p=await login('alice');await p.locator('#ol-list').selectOption(String(session));await wait(p,'Base ouverte');check((await p.locator('#ol-list').inputValue())!==String(session),'selection automatically joins session and opens personal copy');
 p.once('dialog',d=>d.dismiss());const before=await p.locator('#ol-list').inputValue();await click(p,'new');check(await p.locator('#ol-list').inputValue()===before,'cancel new database preserves current work');
 p.once('dialog',d=>d.accept(prefix+' travail'));await click(p,'new','Base ouverte');const id=await idOf(p,prefix+' travail');check(id>0&&await p.locator('#ol-list').inputValue()===String(id),'new database selected and opened');
 await click(p,'open','Base ouverte');check(true,'explicit open button');
 await click(p,'run','Écrivez ou sélectionnez');check(true,'empty SQL error');
 await run(p,"CREATE TABLE METIER(id INTEGER PRIMARY KEY, nom TEXT NOT NULL);INSERT INTO METIER VALUES(1,'Premier');SELECT * FROM METIER;");check((await p.locator('#ol-results').textContent()).includes('Premier'),'multiple SQL statements and result display');await save(p);
 await click(p,'save','Aucune modification');check(true,'manual save without edits gives feedback');
 await p.locator('#ol-editor').fill("SELECT * FROM METIER; SELECT 'sélection';");await p.locator('#ol-editor').evaluate(e=>{const start=e.value.indexOf("SELECT 'sélection'");e.setSelectionRange(start,e.value.length)});await click(p,'run','Exécution réussie');check((await p.locator('#ol-results').textContent()).includes('sélection'),'execute selected SQL only');await save(p);
 await p.locator('#ol-schema button').first().click();await wait(p,'Exécution réussie');check((await p.locator('#ol-results').textContent()).includes('Premier'),'browse table from structure');
 await p.locator('#ol-editor').fill('SELECT * FROM METIER; -- sauvegarde automatique');await wait(p,'Enregistré');check(true,'automatic script saving');
 async function download(id){const event=p.waitForEvent('download');await click(p,id);const d=await event;return fs.readFileSync(await d.path());}
 const database=await download('db'),script=await download('sql');check(database.subarray(0,16).toString()==='SQLite format 3\0','export real SQLite');check(script.toString().includes('sauvegarde automatique'),'export current SQL script');
 await p.reload();await wait(p,'Choisissez');await p.locator('#ol-list').selectOption(String(id));await wait(p,'Base ouverte');check((await p.locator('#ol-editor').inputValue()).includes('sauvegarde automatique'),'reopen restores database and script');
 await p.locator('#ol-script').setInputFiles({name:'import.sql',mimeType:'text/plain',buffer:Buffer.from("INSERT INTO METIER VALUES(2,'Second');SELECT * FROM METIER;")});await wait(p,'Modifications locales');await click(p,'run','Exécution réussie');check((await p.locator('#ol-results').textContent()).includes('Second'),'import and execute SQL script');await save(p);
 p.once('dialog',d=>d.accept());await p.locator('#ol-file').setInputFiles({name:'copie.sqlite',mimeType:'application/vnd.sqlite3',buffer:database});await wait(p,'Modifications locales');await run(p,'SELECT * FROM METIER;');check(!(await p.locator('#ol-results').textContent()).includes('Second'),'import SQLite replaces active data');await save(p);
 p.once('dialog',d=>d.accept());await p.locator('#ol-file').setInputFiles({name:'invalid.sqlite',mimeType:'application/octet-stream',buffer:Buffer.from('not a database')});await wait(p,'file is not a database');await run(p,'SELECT * FROM METIER;');check((await p.locator('#ol-results').textContent()).includes('Premier'),'invalid SQLite preserves last valid database');await save(p);
 await p.locator('#ol-file').setInputFiles({name:'big.sqlite',mimeType:'application/octet-stream',buffer:Buffer.alloc(2097153)});await wait(p,'2 Mio maximum');await p.locator('#ol-script').setInputFiles({name:'big.sql',mimeType:'text/plain',buffer:Buffer.alloc(100001)});await wait(p,'100 Ko maximum');check(true,'import size limits');
 await p.locator('#ol-script').setInputFiles([]);check(true,'cancel script file selection');
 await p.locator('#ol-editor').fill('CREATE TABLE SHOULD_ROLLBACK(x); INSERT INTO absent VALUES(1);');await click(p,'run','no such table');check(!(await p.locator('#ol-schema').textContent()).includes('SHOULD_ROLLBACK'),'SQL errors roll back whole launch');
 await run(p,"WITH RECURSIVE n(x) AS (VALUES(1) UNION ALL SELECT x+1 FROM n WHERE x<2000) SELECT x FROM n;");check((await p.locator('#ol-results').textContent()).includes('limité'),'truncated results are explained');
 await p.locator('#ol-editor').fill('WITH RECURSIVE n(x) AS (VALUES(1) UNION ALL SELECT x+1 FROM n) SELECT sum(x) FROM n;');await click(p,'run');await p.waitForTimeout(150);await click(p,'stop','Calcul arrêté');await run(p,'SELECT * FROM METIER;');check((await p.locator('#ol-results').textContent()).includes('Premier'),'stop running query and recover');
 await click(p,'stop','Aucun calcul');check(true,'stop while idle gives feedback');
 await p.locator('#ol-editor').fill('WITH RECURSIVE n(x) AS (VALUES(1) UNION ALL SELECT x+1 FROM n) SELECT sum(x) FROM n;');await click(p,'run','Délai de 5 secondes');await run(p,'SELECT * FROM METIER;');check((await p.locator('#ol-results').textContent()).includes('Premier'),'query timeout preserves state and recovers');await save(p);
 await click(p,'restore','Choisissez une version');await p.locator('#ol-history').selectOption({index:1});p.once('dialog',d=>d.accept());await click(p,'restore','Enregistré');check(true,'history selection and restoration');
 await p.evaluate(()=>{OSQL.api=location.origin+'/index.php?rest_route=/ouinpo-sql/v1/items&_locale=user'});await click(p,'open','Base ouverte');await p.locator('#ol-editor').fill('SELECT * FROM METIER; -- URL avec paramètre');await save(p);check(true,'query-string REST URLs preserve route and parameters');
 const badURL='**/index.php?*';await p.route(badURL,route=>route.fulfill({status:502,contentType:'text/html',body:'Bad gateway'}));await click(p,'open','Réponse du site illisible');await p.unroute(badURL);await click(p,'open','Base ouverte');check(true,'non-JSON server error is visible and recoverable');
 await p.evaluate(()=>{const root=document.getElementById('osql'),form=document.createElement('form');root.before(form);form.append(root);window.hostSubmits=0;form.addEventListener('submit',e=>{window.hostSubmits++;e.preventDefault()})});await click(p,'save','Aucune modification');check(await p.evaluate(()=>hostSubmits)===0,'buttons do not submit an enclosing form');
 await p.locator('#ol-editor').fill('SELECT 99;');p.once('dialog',d=>d.dismiss());await p.locator('#ol-list').selectOption(before);await p.waitForTimeout(100);check(await p.locator('#ol-list').inputValue()===String(id)&&(await p.locator('#ol-editor').inputValue())==='SELECT 99;','cancel base switch preserves editor and selection');await save(p);
 p.once('dialog',d=>d.dismiss());await click(p,'delete');check(await p.locator('#ol-list').inputValue()===String(id),'cancel deletion');p.once('dialog',d=>d.accept());await click(p,'delete','Base supprimée');check((await p.locator('#ol-editor').inputValue())===''&&await p.locator('#ol-history option').count()===1,'delete clears editor and history');
 await click(p,'save','Ouvrez une base');await click(p,'db','Ouvrez une base');check(true,'actions without current base give explicit errors');
 console.log(n+' action scenarios passed');
}finally{
 if(teacher)try{await teacher.evaluate(async prefix=>{const headers={'X-WP-Nonce':OSQL.nonce,'Content-Type':'application/json'};const rows=await(await fetch(OSQL.api,{headers})).json();for(const row of rows.filter(x=>x.title.startsWith(prefix)))await fetch(OSQL.api+'/'+row.id,{method:'DELETE',headers,body:'{}'});},prefix)}catch(e){console.error('Cleanup',e.message)}
 await browser.close();
}
})().catch(e=>{console.error(e);process.exit(1)});


