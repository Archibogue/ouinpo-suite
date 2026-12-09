if (!process.env.WP_TEST_PASSWORD) throw new Error('Définissez WP_TEST_PASSWORD pour le compte WordPress de test.');
const {chromium}=require('playwright-core'),assert=require('assert');
(async()=>{
const browser=await chromium.launch({headless:true,executablePath:process.env.CHROME_PATH||'C:/Program Files/Google/Chrome/Application/chrome.exe'});
const base=process.env.WP_URL||'http://127.0.0.1:8797',pass=process.env.WP_TEST_PASSWORD;
let n=0;const ok=(v,label)=>{assert(v,label);console.log('PASS '+label);n++;};
async function login(user){const ctx=await browser.newContext();const p=await ctx.newPage();await p.goto(base+'/wp-login.php?redirect_to='+encodeURIComponent(base+'/?page_id=5'));await p.locator('#user_login').fill(user);await p.locator('#user_pass').fill(pass);await Promise.all([p.waitForURL(u=>!u.href.includes('wp-login.php')),p.locator('#wp-submit').click()]);await p.goto(base+'/?page_id=5');await p.locator('#ol-new').waitFor();await p.waitForFunction(()=>document.querySelector('#ol-status').textContent.includes('Choisissez'));return {ctx,p};}
const {ctx,p}=await login('alice');p.on('pageerror',e=>console.error('PAGE ERROR',e));
p.once('dialog',d=>d.accept('Navigateur test'));await p.locator('#ol-new').click();await p.waitForFunction(()=>document.querySelector('#ol-status').textContent.includes('Base ouverte'));
ok(await p.locator('#ol-status').textContent(),'create blank database in browser');
await p.locator('#ol-editor').fill("CREATE TABLE METIER(id INTEGER PRIMARY KEY, nom TEXT NOT NULL);INSERT INTO METIER VALUES(1,'Développeur');SELECT * FROM METIER;");await p.locator('#ol-run').click();await p.locator('#ol-results td').filter({hasText:'Développeur'}).waitFor();ok(true,'WASM query renders results');
await p.locator('#ol-save').click();await p.waitForFunction(()=>document.querySelector('#ol-status').textContent.includes('Enregistré'));
const id=await p.evaluate(async()=>{const r=await fetch(OSQL.api,{headers:{'X-WP-Nonce':OSQL.nonce}});return (await r.json()).find(x=>x.title==='Navigateur test').id;});
const {ctx:ctx2,p:p2}=await login('alice');await p2.locator('#ol-list').selectOption(String(id));await p2.locator('#ol-open').click();await p2.waitForFunction(()=>document.querySelector('#ol-status').textContent.includes('Base ouverte'));ok((await p2.locator('#ol-editor').inputValue()).includes('CREATE TABLE'),'script restored in second browser context');
await p2.locator('#ol-editor').fill('SELECT * FROM METIER;');await p2.locator('#ol-run').click();await p2.locator('#ol-results td').filter({hasText:'Développeur'}).waitFor();ok(true,'database restored in second browser context');
await p2.locator('#ol-save').click();await p2.waitForFunction(()=>document.querySelector('#ol-status').textContent.includes('Enregistré'));
await p.locator('#ol-editor').fill('SELECT 42;');await p.locator('#ol-save').click();await p.waitForFunction(()=>document.querySelector('#ol-status').textContent.includes('Conflit'));ok(true,'stale browser receives conflict');
const {ctx:tc,p:tp}=await login('prof');await tp.goto(base+'/wp-admin/admin.php?page=ouinpo-suite-sql-lab');await tp.locator('#ol-list').selectOption(String(id));await tp.locator('#ol-open').click();await tp.waitForFunction(()=>document.querySelector('#ol-status').textContent.includes('Base ouverte'));ok(true,'teacher opens individual work');
const revision=await tp.evaluate(async id=>(await(await fetch(OSQL.api+'/'+id,{headers:{'X-WP-Nonce':OSQL.nonce}})).json()).rev,id);
await tp.locator('#ol-editor').fill("INSERT INTO METIER VALUES(99,'Consultation locale');SELECT * FROM METIER;");await tp.locator('#ol-run').click();await tp.locator('#ol-results td').filter({hasText:'Consultation locale'}).waitFor();
const after=await tp.evaluate(async id=>(await(await fetch(OSQL.api+'/'+id,{headers:{'X-WP-Nonce':OSQL.nonce}})).json()).rev,id);ok(revision===after,'teacher inspection does not save student changes');
await tp.locator('#ol-history').selectOption({index:1});tp.once('dialog',d=>d.accept());await tp.locator('#ol-restore').click();await tp.waitForFunction(()=>document.querySelector('#ol-status').textContent.includes('Enregistré'));ok(true,'teacher restores historical version in browser');
await tp.locator('#ol-title').fill('S09 métiers navigateur');await tp.locator('#ol-students option[value="2"]').waitFor({state:'attached'});await tp.locator('#ol-students').selectOption(['2','3']);await tp.locator('#ol-distribute').click();await tp.waitForFunction(()=>document.querySelector('#ol-status').textContent.includes('Séance créée'));ok(true,'teacher distributes session');
await tp.screenshot({path:process.env.SCREENSHOT_PATH||'tmp/sql-lab-preview.png',fullPage:true});
// Delete only records made by this browser test.
await tp.evaluate(async()=>{const h={'X-WP-Nonce':OSQL.nonce,'Content-Type':'application/json'};const rows=await(await fetch(OSQL.api,{headers:h})).json();for(const row of rows.filter(x=>['Navigateur test','S09 métiers navigateur'].includes(x.title)))await fetch(OSQL.api+'/'+row.id,{method:'DELETE',headers:h,body:'{}'});});
await browser.close();console.log(`${n} browser scenarios passed`);
})().catch(e=>{console.error(e);process.exit(1);});


