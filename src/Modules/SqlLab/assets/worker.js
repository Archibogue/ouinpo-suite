/* SQLite is isolated in a worker. The UI terminates it after 5 seconds. */
const assistURL=new URL('sql-assist.js',self.location.href);assistURL.search=self.location.search;importScripts(assistURL.href,'runtime/sql-wasm.js');
const mysqlURL=new URL('mysql-export.js',self.location.href);mysqlURL.search=self.location.search;importScripts(mysqlURL.href);
const Assist=self.OuinpoSqlAssist;
let SQL, db;
const ready=initSqlJs({locateFile:f=>new URL('runtime/'+f,self.location.href).href}).then(s=>SQL=s);
function open(bytes){const d=new SQL.Database(bytes);if(!bytes)d.run('PRAGMA user_version=0');d.run('PRAGMA foreign_keys=ON');d.run('PRAGMA max_page_count=512');if(d.exec('PRAGMA quick_check')[0].values[0][0]!=='ok'){d.close();throw Error('Base SQLite endommagée');}return d;}
function persistable(d){
 // sql.js export() reopens the connection: only the main database survives.
 // Refuse a successful-looking snapshot that would silently discard work.
 if((d.exec('PRAGMA database_list')[0]?.values||[]).some(r=>!['main','temp'].includes(r[1])))throw Error('Base attachée encore ouverte : terminez le script par DETACH. Le laboratoire ne sauvegarde que la base principale.');
 if((d.exec("SELECT name FROM sqlite_temp_schema WHERE name NOT GLOB 'sqlite_*'")[0]?.values||[]).length)throw Error('Objet temporaire encore présent : supprimez-le avant la fin du script ou créez-le dans la base principale. Les objets TEMP ne sont pas sauvegardés.');
}
function snapshot(d){persistable(d);const b=d.export();d.run('PRAGMA foreign_keys=ON');return b;}
function firstToken(sql,offset){
 let i=offset;
 while(i<sql.length){if(/\s|;/.test(sql[i])){i++;continue;}if(sql.slice(i,i+2)==='--'){const end=sql.indexOf('\n',i+2);i=end<0?sql.length:end+1;continue;}if(sql.slice(i,i+2)==='/*'){const end=sql.indexOf('*/',i+2);if(end<0)return i;i=end+2;continue;}break;}
 return i;
}
function catalog(d){const rows=d.exec('PRAGMA table_list')[0]?.values||[];return rows.filter(r=>r[2]!=='shadow'&&!/^sqlite_/i.test(r[1])).map(r=>({schema:r[0],name:r[1],type:r[2],columns:(d.exec('PRAGMA '+Assist.quote(r[0])+'.table_xinfo('+Assist.quote(r[1])+')')[0]?.values||[]).filter(c=>c[6]!==1).map(c=>c[1])}));}
function instruction(sql){
 const tokens=Assist.tokens(sql).filter(t=>t.kind!=='comment'&&t.text!==';');
 let at=0;
 if(tokens[0]?.text.toUpperCase()==='WITH'){
  let depth=0;
  for(let i=1;i<tokens.length;i++){const t=tokens[i];if(t.text==='(')depth++;else if(t.text===')')depth--;else if(!depth&&t.kind==='word'&&['SELECT','INSERT','UPDATE','DELETE','REPLACE'].includes(t.text.toUpperCase())){at=i;break;}}
 }
 const operation=tokens[at]?.text.toUpperCase()||'SQL',mutation=['INSERT','UPDATE','DELETE','REPLACE'].includes(operation);
 let index=at+1,table=null;
 if(operation==='INSERT'||operation==='REPLACE'){while(index<tokens.length&&tokens[index].text.toUpperCase()!=='INTO')index++;index++;}
 else if(operation==='UPDATE'){if(tokens[index]?.text.toUpperCase()==='OR')index+=2;}
 else if(operation==='DELETE'){index++;}
 if(mutation&&tokens[index]){table=tokens[index].text;if(tokens[index+1]?.text==='.'&&tokens[index+2])table+='.'+tokens[index+2].text;}
 const upsert=operation==='INSERT'&&tokens.some((t,i)=>t.kind==='word'&&t.text.toUpperCase()==='ON'&&tokens[i+1]?.text.toUpperCase()==='CONFLICT');
 return {operation,mutation,table,upsert,rollbackTo:operation==='ROLLBACK'&&tokens.some(t=>t.kind==='word'&&t.text.toUpperCase()==='TO')};
}
function feedback(info,number,affected,values,truncated){
 const prefix='Instruction '+number+' — '+info.operation+' : ',plural=affected!==1;
 if(info.mutation){const action=info.upsert?'affectée':info.operation==='UPDATE'?'modifiée':info.operation==='DELETE'?'supprimée':info.operation==='REPLACE'?'insérée ou remplacée':'insérée';return prefix+affected+' ligne'+(plural?'s':'')+' '+(plural?action.split(' ').map(w=>['ou'].includes(w)?w:w+'s').join(' '):action)+(info.table?' dans la table « '+info.table+' »':'')+'.';}
 if(info.operation==='ROLLBACK')return prefix+(info.rollbackTo?'retour au point de sauvegarde effectué.':'transaction annulée ; ses modifications ne sont pas conservées.');
 if(info.operation==='COMMIT'||info.operation==='END')return prefix+'transaction validée.';
 if(info.operation==='SELECT'||info.operation==='VALUES')return prefix+(truncated?'exécution réussie ; affichage limité à '+values.length+' ligne(s).':values.length+' ligne'+(values.length===1?'':'s')+' retournée'+(values.length===1?'':'s')+'.');
 return prefix+'exécution réussie.';
}
function execute(d,sql){
 let previous=catalog(d);
 const handle=d.handleError;d.handleError=function(code){try{return handle.call(this,code);}catch(e){e.sqliteCode=code;throw e;}};
 let offset=0,number=0,preparing=true,finished=false;
 const iterator=d.iterateStatements(sql);
 try {
 let out=[],messages=[],total=0,chars=0,statements=0;
 for(const st of iterator){
 preparing=false;number++;
 if(++statements>200)throw Error('200 instructions maximum par exécution');
 // Enforce the foreign-key setting before and after each statement.
 d.run('PRAGMA foreign_keys=ON');
 const info=instruction(st.getSQL());
 const columns=st.getColumnNames(),values=[];let truncated=false;
 while(st.step()){
 if(total++>=1000){truncated=true;if(info.mutation)continue;break;}
 const v=st.get().map(x=>x instanceof Uint8Array?'[BLOB '+x.length+' octets]':x);
 chars+=JSON.stringify(v).length;if(chars>200000) {truncated=true;if(info.mutation)continue;break;}values.push(v);
 }
 const affected=info.mutation?d.getRowsModified():null;
 const next=catalog(d),violation=Assist.changes(previous,next);if(violation)throw Error('Convention pédagogique : '+violation);previous=next;
 if(d.exec('PRAGMA foreign_keys')[0].values[0][0]!==1)throw Error('Les clés étrangères doivent rester activées.');
 const resultIndex=columns.length?out.length:null;
 if(columns.length)out.push({columns,values,truncated});
 messages.push({statement:number,operation:info.operation,table:info.table,affected,resultIndex,message:feedback(info,number,affected,values,truncated)});
 offset=sql.length-iterator.getRemainingSQL().length;preparing=true;
 }
 finished=true;
 // Unfinished transactions cannot be reliably exported by sql.js.
 try{d.run('BEGIN');}catch(e){throw Error('Transaction ouverte : terminez le script par COMMIT ou ROLLBACK.');}d.run('ROLLBACK');
 return {results:out,messages};
 }catch(e){if(!finished){e.sqlLine=sql.slice(0,firstToken(sql,offset)).split('\n').length;e.statement=number+(preparing?1:0);}throw e;}
 finally{d.handleError=handle;}
}
self.onmessage=async({data:m})=>{let candidate;try{
 await ready;
 if(m.action==='exportMysql'){
  if(!m.bytes||m.bytes.length>2097152)throw Error('Ouvrez une base de 2 Mio maximum');
  candidate=open(m.bytes);const exported=self.OuinpoSqlMysql.exportDatabase(candidate,{collation:m.collation});candidate.close();candidate=null;
  self.postMessage({id:m.id,...exported});return;
 }
 if(m.action==='open'){candidate=open(m.bytes);if(m.strictNames){const issues=Assist.problems(catalog(candidate));if(issues.length)throw Error((m.purpose==='distribution'?'Distribution refusée':'Import refusé')+' — convention pédagogique : '+issues.slice(0,5).join(' '));}if(db)db.close();db=candidate;candidate=null;}
 let results=[],messages=[];
 if(m.action==='run'){
 if(new TextEncoder().encode(m.sql).length>100000)throw Error('Script limité à 100 Ko (octets UTF-8)');
 candidate=open(snapshot(db));({results,messages}=execute(candidate,m.sql));
 const bytes=snapshot(candidate);if(bytes.length>2097152)throw Error('Base limitée à 2 Mio');
 db.close();db=candidate;candidate=null;
 }
 const schema=db.exec("SELECT name,type,sql FROM sqlite_schema WHERE name NOT GLOB 'sqlite_*' ORDER BY type,name");
 const dictionary=catalog(db);self.postMessage({id:m.id,bytes:snapshot(db),schema,results,messages,catalog:dictionary,namingWarnings:Assist.problems(dictionary)});
 }catch(e){if(candidate)candidate.close();self.postMessage({id:m.id,error:e.message,sqliteCode:e.sqliteCode||null,sqlLine:e.sqlLine||null,statement:e.statement||null});}};


