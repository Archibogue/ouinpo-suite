const path=require('node:path'),fs=require('node:fs'),assert=require('node:assert/strict');
const {chromium}=require(process.env.PLAYWRIGHT_MODULE||'playwright-core');
const base=path.join(__dirname,'../src/Modules/SqlLab/assets');
(async()=>{
 const SQL=await require(path.join(base,'runtime/sql-wasm.js'))({locateFile:f=>path.join(base,'runtime',f)});const db=new SQL.Database();db.run("CREATE TABLE METIER(id INTEGER PRIMARY KEY,nom TEXT NOT NULL);INSERT INTO METIER VALUES(1,'Développeur');");const payload={db:Buffer.from(db.export()).toString('base64'),sql:'SELECT * FROM METIER; -- texte de l’éditeur uniquement'};db.close();
 const item={id:1,kind:'work',owner:1,rev:1,title:'Migration test',payload,versions:[]};let n=0;const check=(v,l)=>{assert(v,l);console.log('PASS '+l);n++;};
 const browser=await chromium.launch({headless:true,executablePath:process.env.CHROME_PATH||'C:/Program Files/Google/Chrome/Application/chrome.exe'});
 try{
 const context=await browser.newContext({acceptDownloads:true});const errors=[];context.on('page',p=>p.on('pageerror',e=>errors.push(e.message)));
 await context.route('http://osql.test/**',async route=>{const u=new URL(route.request().url());if(u.pathname.startsWith('/api/items'))return route.fulfill({json:u.pathname==='/api/items'?[item]:item});if(u.pathname==='/')return route.fulfill({contentType:'text/html',body:'<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/assets/lab.css"><body><div id="osql"></div><script>window.OSQL={api:"http://osql.test/api/items",worker:"http://osql.test/assets/worker.js?ver=test",nonce:"test",uid:1,teacher:false};</script><script src="/assets/sql-assist.js"></script><script src="/assets/lab.js"></script></body></html>'});const rel=u.pathname.replace(/^\/assets\//,'');if(rel.includes('..'))throw Error('path');const file=path.join(base,rel);return route.fulfill({body:fs.readFileSync(file),contentType:file.endsWith('.wasm')?'application/wasm':file.endsWith('.css')?'text/css':'application/javascript'});});
 const p=await context.newPage();await p.goto('http://osql.test/');const wait=text=>p.waitForFunction(t=>document.querySelector('#ol-status').textContent.includes(t),text);await wait('Choisissez');
 await p.locator('#ol-mysql').click();await wait('Ouvrez une base');check(true,'export requires an open database');
 await p.locator('#ol-list').selectOption('1');await wait('Base ouverte');
 async function run(sql){await p.locator('#ol-editor').fill(sql);await p.locator('#ol-run').click();await wait('Exécution réussie');}
 await run("CREATE TABLE TEST(id INTEGER PRIMARY KEY,nom TEXT);INSERT INTO TEST VALUES(1,'a'),(2,'b'),(3,'c');SELECT * FROM TEST;");
 check(await p.locator('.ol-statement-success').count()===3,'three ordered confirmations for mixed batch');
 check((await p.locator('.ol-statement-success').nth(1).textContent()).includes('3 lignes insérées dans la table « TEST »'),'insert count and target table visible');
 check(await p.locator('#ol-results tbody tr').count()===3,'SELECT result displayed with its confirmation');
 for(const width of [1280,390]){await p.setViewportSize({width,height:950});await p.screenshot({path:path.join(__dirname,'../tmp/sql-feedback-'+width+'.png'),fullPage:true});check(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'feedback fits viewport '+width);}
 await run("UPDATE TEST SET nom='z' WHERE id=1;DELETE FROM TEST WHERE id>1;UPDATE TEST SET nom='x' WHERE id=999;");
 const text=await p.locator('#ol-results').textContent();check(text.includes('1 ligne modifiée')&&text.includes('2 lignes supprimées')&&text.includes('0 lignes modifiées'),'update delete and zero counts visible');
 await run('CREATE TABLE VIDE(id INTEGER);');check((await p.locator('#ol-results').textContent()).includes('CREATE : exécution réussie'),'DDL confirmation with no result table');
 await run('SELECT * FROM VIDE;');check((await p.locator('#ol-results').textContent()).includes('0 lignes retournées'),'empty result confirmation');
 await p.locator('#ol-editor').fill("INSERT INTO TEST VALUES(8,'rollback');INSERT INTO ABSENTE VALUES(1);");await p.locator('#ol-run').click();await wait('Erreur SQL');check(await p.locator('.ol-statement-success').count()===0,'failed batch clears earlier success confirmations');
 await run('SELECT COUNT(*) FROM TEST WHERE id=8;');check((await p.locator('#ol-results tbody td').textContent())==='0','failed batch preserves previous data');check(!errors.length,'no browser errors');console.log(n+' browser feedback scenarios passed');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
