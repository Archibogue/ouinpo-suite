/* Conservative SQLite -> MySQL 8.0.16+ / MariaDB 10.4+ export. No source mutation. */
(function(scope){'use strict';
const qi=s=>'`'+String(s).replaceAll('`','``')+'`';
const qs=s=>"'"+String(s).replaceAll("'","''")+"'";
const rows=(db,sql)=>db.exec(sql)[0]?.values||[];
function fail(message){throw Error('Export MySQL impossible : '+message);}
function tokens(sql){
 const out=[];let i=0;
 while(i<sql.length){const c=sql[i];if(/\s/.test(c)){i++;continue;}if(sql.slice(i,i+2)==='--'){const end=sql.indexOf('\n',i+2);i=end<0?sql.length:end+1;continue;}if(sql.slice(i,i+2)==='/*'){const end=sql.indexOf('*/',i+2);if(end<0)fail('commentaire SQL incomplet.');i=end+2;continue;}
 if("'\"`[".includes(c)){const end=c==='['?']':c;let value='',closed=false;i++;while(i<sql.length){if(sql[i]===end){if(c!=='['&&sql[i+1]===end){value+=end;i+=2;}else{i++;closed=true;break;}}else value+=sql[i++];}if(!closed)fail('chaîne SQL incomplète.');out.push({kind:c==="'"?'string':'identifier',value});continue;}
 const word=sql.slice(i).match(/^[A-Za-z_][A-Za-z_0-9$]*/);if(word){out.push({kind:'word',value:word[0]});i+=word[0].length;continue;}
 const num=sql.slice(i).match(/^(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?/);if(num){out.push({kind:'number',value:num[0]});i+=num[0].length;continue;}
 const op=sql.slice(i).match(/^(?:>=|<=|<>|!=|==|\|\|)/);out.push({kind:'symbol',value:op?op[0]:c});i+=op?op[0].length:1;
 }return out;
}
function checks(sql,columns,table){
 const ts=tokens(sql),out=[];
 for(const token of ts){if(token.kind==='word'&&['COLLATE','DEFERRABLE','CONFLICT','GENERATED'].includes(token.value.toUpperCase()))fail(table+' : '+token.value+' nécessite une migration manuelle.');}
 for(let i=0;i<ts.length;i++)if(ts[i].kind==='word'&&ts[i].value.toUpperCase()==='CHECK'){
  if(ts[++i]?.value!=='(')fail(table+' : CHECK non reconnu.');let depth=1,expr=[];
  while(depth&&i+1<ts.length){const t=ts[++i];if(t.kind==='symbol'&&t.value==='(')depth++;if(t.kind==='symbol'&&t.value===')')depth--;if(depth)expr.push(t);}
  if(depth)fail(table+' : CHECK incomplet.');
  const names=new Map(columns.map(c=>[c.name.toLowerCase(),c]));
  function render(parts){const compiled=[];for(let index=0;index<parts.length;index++){const t=parts[index];
   // Recognize a call before a column named "length" or "abs".
   const word=t.value.toUpperCase();
   if(['word','identifier'].includes(t.kind)&&['LENGTH','ABS'].includes(word)&&parts[index+1]?.value==='('){
    let end=index+2,nesting=1;for(;end<parts.length;end++){const token=parts[end];if(token.kind==='symbol'&&token.value==='(')nesting++;if(token.kind==='symbol'&&token.value===')'&&!--nesting)break;}
    if(nesting)fail(table+' : fonction CHECK incomplète.');
    const args=parts.slice(index+2,end);
    if(word==='LENGTH'){
     const col=args.length===1&&['word','identifier'].includes(args[0].kind)?names.get(args[0].value.toLowerCase()):null;
     if(!col||!['text','blob'].includes(col.kind))fail(table+' : LENGTH dans CHECK doit porter sur une seule colonne TEXT ou BLOB pour être exporté fidèlement.');
     // SQLite counts TEXT only up to NUL, but counts every byte of a BLOB.
     compiled.push(col.kind==='blob'?'OCTET_LENGTH('+qi(col.name)+')':'CHAR_LENGTH(SUBSTRING_INDEX('+qi(col.name)+', CHAR(0), 1))');
    }else compiled.push('ABS('+render(args)+')');
    index=end;continue;
   }
   if(t.kind==='symbol'&&['/','%'].includes(t.value))fail(table+' : division ou modulo dans CHECK nécessite une adaptation manuelle (règles SQLite/MySQL différentes).');
   compiled.push((()=>{
   if(t.kind==='string'){if(t.value.includes('\\')||t.value.includes('\0'))fail(table+' : littéral CHECK avec antislash ou NUL non pris en charge.');return qs(t.value);}
   if(t.kind==='number')return t.value;
   if(t.kind==='word'&&['AND','OR','NOT','NULL','IS','IN','BETWEEN'].includes(word))return word;
   const col=['word','identifier'].includes(t.kind)?names.get(t.value.toLowerCase()):null;if(col){if(col.auto)fail(table+' : CHECK sur une clé automatique non pris en charge par MySQL.');return qi(col.name);}
   if(t.kind==='symbol'&&['(',')',',','+','-','*','>','<','>=','<=','=','==','!=','<>'].includes(t.value))return t.value==='=='?'=':t.value;
   fail(table+' : expression CHECK non portable ('+t.value+').');
   })());
  }return compiled.join(' ');}
  out.push(render(expr));
 }
 return out;
}
function identifier(name){if(!name||Array.from(name).length>64||/[\u0000-\u001f\ud800-\udfff]/.test(name)||/ $/.test(name))fail('nom non compatible MySQL/MariaDB : '+JSON.stringify(name));return qi(name);}
function textValue(hex,decoder,context){
 const bytes=Uint8Array.from(hex.match(/../g)||[],b=>parseInt(b,16));let value;
 try{value=decoder.decode(bytes);}catch(e){fail(context+' : texte invalide dans l’encodage SQLite ; corrigez les données avant l’export.');}
 const utf8=new TextEncoder().encode(value);
 return {value,hex:Array.from(utf8,b=>b.toString(16).padStart(2,'0')).join('').toUpperCase()};
}
function defaultSQL(db,c,table,decoder,warn){
 if(c.default===null)return '';
 if(c.auto){warn(table+'.'+c.name+' : DEFAULT ignoré, comme dans SQLite pour INTEGER PRIMARY KEY ; AUTO_INCREMENT fournit l’identifiant.');return '';}
 let value=c.default.trim();while(value.startsWith('(')&&value.endsWith(')'))value=value.slice(1,-1).trim();
 if(/^NULL$/i.test(value)){if(c.notNull||c.pk)fail(table+'.'+c.name+' : DEFAULT NULL est incompatible avec NOT NULL ou PRIMARY KEY.');return ' DEFAULT NULL';}
 if(/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/.test(value)){
  if(c.kind==='text'){const hex=textValue(rows(db,'SELECT hex(CAST('+value+' AS TEXT))')[0][0],decoder,table+'.'+c.name).hex;return " DEFAULT (CONVERT(X'"+hex+"' USING utf8mb4))";}
  if(c.kind==='blob')fail(table+'.'+c.name+' : défaut numérique incompatible avec BLOB.');
  const evaluated=rows(db,'SELECT typeof('+value+'), CAST('+value+' AS TEXT), '+value)[0];
  if(c.kind==='integer'){
   if(evaluated[0]!=='integer'&&(!Number.isFinite(evaluated[2])||!Number.isInteger(evaluated[2])))fail(table+'.'+c.name+' : DEFAULT doit être un entier signé sur 64 bits.');
   const n=BigInt(evaluated[0]==='integer'?evaluated[1]:evaluated[2]);
   if(n< -9223372036854775808n||n>9223372036854775807n)fail(table+'.'+c.name+' : DEFAULT hors de la plage BIGINT signé 64 bits.');
   return ' DEFAULT '+n.toString();
  }
  const n=Number(evaluated[0]==='integer'?evaluated[1]:evaluated[2]);if(!Number.isFinite(n))fail(table+'.'+c.name+' : DEFAULT réel non fini.');
  return ' DEFAULT '+String(n);
 }
 if(/^'(?:[^']|'')*'$/.test(value)){
  const hex=textValue(rows(db,'SELECT hex('+value+')')[0][0],decoder,table+'.'+c.name).hex;
  if(c.kind!=='text')fail(table+'.'+c.name+' : défaut texte sur une colonne non textuelle.');
  return " DEFAULT (CONVERT(X'"+hex+"' USING utf8mb4))";
 }
 fail(table+'.'+c.name+' : valeur par défaut non portable ('+c.default+').');
}
function exportDatabase(db,options={}){
 const collation=options.collation===undefined?'utf8mb4_unicode_ci':options.collation;
 if(!['utf8mb4_unicode_ci','utf8mb4_bin'].includes(collation))fail('collation non prise en charge.');
 const warnings=[],warn=message=>{if(!warnings.includes(message))warnings.push(message);};
 const encoding=String(rows(db,'PRAGMA encoding')[0]?.[0]||'UTF-8').toLowerCase();
 if(!['utf-8','utf-16le','utf-16be'].includes(encoding))fail('encodage SQLite non pris en charge : '+encoding);
 const decoder=new TextDecoder(encoding,{fatal:true,ignoreBOM:true});
 if(rows(db,'PRAGMA database_list').some(r=>!['main','temp'].includes(r[1])))fail('les bases attachées doivent être exportées séparément.');
 if(rows(db,"SELECT name FROM sqlite_temp_schema WHERE name NOT GLOB 'sqlite_*'").length)fail('les objets temporaires doivent être déplacés dans la base principale.');
 const objects=rows(db,"SELECT type,name,tbl_name,sql FROM sqlite_schema WHERE name NOT GLOB 'sqlite_*' ORDER BY type,name");
 for(const [type,name,,sql] of objects){identifier(name);if(['view','trigger'].includes(type)||type==='table'&&/^CREATE\s+VIRTUAL/i.test(sql||''))fail(name+' : vues, déclencheurs et tables virtuelles nécessitent une migration manuelle.');}
 if(rows(db,'PRAGMA foreign_key_check').length)fail('la base contient des références étrangères invalides.');
 const tables=objects.filter(o=>o[0]==='table').map(o=>({name:o[1],sql:o[3]}));
 if(!tables.length)fail('la base ne contient aucune table à exporter.');
 const byName=new Map(tables.map(t=>[t.name.toLowerCase(),t]));
 for(const t of tables){
  t.columns=rows(db,'PRAGMA table_xinfo('+qs(t.name)+')').map(c=>({name:c[1],decl:c[2].trim().toUpperCase(),notNull:!!c[3],default:c[4],pk:c[5],hidden:c[6],indexed:false}));
  if(t.columns.some(c=>c.hidden))fail(t.name+' : colonnes générées ou cachées non prises en charge.');
  t.pk=t.columns.filter(c=>c.pk).sort((a,b)=>a.pk-b.pk);
  t.indexes=[];
  for(const ix of rows(db,'PRAGMA index_list('+qs(t.name)+')')){
   if(ix[4])fail(t.name+' : index partiel '+ix[1]+' non pris en charge.');
   const parts=rows(db,'PRAGMA index_xinfo('+qs(ix[1])+')').filter(c=>c[5]);
   if(parts.some(c=>c[1]<0||c[4]!=='BINARY'))fail(t.name+' : index calculé ou collation non pris en charge ('+ix[1]+').');
   if(parts.some(c=>c[3]))fail(t.name+' : index descendant non pris en charge ('+ix[1]+').');
   if(ix[3]!=='pk')t.indexes.push({unique:!!ix[2],columns:parts.map(c=>c[2])});
  }
  t.fks=[];
  for(const r of rows(db,'PRAGMA foreign_key_list('+qs(t.name)+')')){
   let fk=t.fks.find(f=>f.id===r[0]);if(!fk){fk={id:r[0],table:r[2],parts:[],update:r[5],delete:r[6]};t.fks.push(fk);}
   if(r[7]!=='NONE'||r[5]==='SET DEFAULT'||r[6]==='SET DEFAULT')fail(t.name+' : action de clé étrangère non prise en charge.');
   fk.parts.push({seq:r[1],from:r[3],to:r[4]});
  }
  for(const c of t.columns){identifier(c.name);c.auto=t.pk.length===1&&c.pk===1&&c.decl==='INTEGER'&&!/\bWITHOUT\s+ROWID\b/i.test(t.sql);
   if(c.auto&&tokens(t.sql).some(x=>x.kind==='word'&&x.value.toUpperCase()==='DESC'))fail(t.name+' : clé descendante à convertir manuellement.');
  }
 }
 // All referenced text columns need the same indexable representation.
 for(const t of tables){
  for(const c of t.pk)c.indexed=true;
  for(const ix of t.indexes)for(const name of ix.columns)t.columns.find(c=>c.name===name).indexed=true;
  for(const fk of t.fks){const target=byName.get(fk.table.toLowerCase());if(!target)fail(t.name+' : table cible absente.');fk.parts.sort((a,b)=>a.seq-b.seq);
   for(const [i,part] of fk.parts.entries()){part.to=part.to||target.pk[i]?.name;const a=t.columns.find(c=>c.name.toLowerCase()===part.from.toLowerCase()),b=target.columns.find(c=>c.name.toLowerCase()===(part.to||'').toLowerCase());if(!a||!b)fail(t.name+' : clé étrangère non reconnue.');part.from=a.name;part.to=b.name;a.indexed=b.indexed=true;}
   const targetColumns=fk.parts.map(p=>p.to).join('\0');if(![target.pk.map(c=>c.name),...target.indexes.filter(ix=>ix.unique).map(ix=>ix.columns)].some(cols=>cols.join('\0')===targetColumns))fail(t.name+' : la cible de la clé étrangère doit être une clé primaire ou unique.');
  }
 }
 for(const t of tables)for(const c of t.columns){
  if(/^(?:TINYINT|SMALLINT|MEDIUMINT|INT|INTEGER|BIGINT|BOOL|BOOLEAN)$/.test(c.decl)){c.kind='integer';c.type='BIGINT';}
  else if(/^(?:REAL|DOUBLE(?: PRECISION)?|FLOAT)$/.test(c.decl)){c.kind='real';c.type='DOUBLE';}
  else if(/^(?:TEXT|CLOB|VARCHAR(?:\s*\(\d+\))?|CHAR(?:\s*\(\d+\))?)$/.test(c.decl)){c.kind='text';c.type=c.indexed?'VARCHAR(255)':'LONGTEXT';}
  else if(c.decl==='BLOB'){if(c.indexed)fail(t.name+'.'+c.name+' : index BLOB non pris en charge.');c.kind='blob';c.type='LONGBLOB';}
  else fail(t.name+'.'+c.name+' : type '+(c.decl||'non déclaré')+' à convertir manuellement. Utilisez INTEGER, TEXT, REAL ou BLOB.');
 }
 // Validate all schema adaptations before producing a downloadable script.
 for(const t of tables){
  t.checks=checks(t.sql,t.columns,t.name);
  t.defaults=new Map(t.columns.map(c=>[c.name,defaultSQL(db,c,t.name,decoder,warn)]));
  t.uniqueKeys=[...(t.pk.length?[t.pk.map(c=>c.name)]:[]),...t.indexes.filter(ix=>ix.unique).map(ix=>ix.columns)].map(names=>({columns:names.map(name=>t.columns.find(c=>c.name===name)),seen:new Set()})).filter(key=>key.columns.some(c=>c.kind==='text'));
  if(t.uniqueKeys.length)warn(t.name+' : clé primaire/unique textuelle. Précontrôle des espaces finaux'+(collation==='utf8mb4_unicode_ci'?' et de la casse ASCII':'')+' ; les autres équivalences Unicode restent validées par MySQL/MariaDB à l’import.');
  if(t.checks.length&&t.columns.some(c=>c.kind==='text'))warn(t.name+' : vérifier les CHECK textuels avec la collation '+collation+' choisie.');
  for(const fk of t.fks){const target=byName.get(fk.table.toLowerCase());for(const part of fk.parts){const a=t.columns.find(c=>c.name===part.from),b=target.columns.find(c=>c.name===part.to);if(a.type!==b.type)fail(t.name+' : types incompatibles dans une clé étrangère.');if((fk.delete==='SET NULL'||fk.update==='SET NULL')&&(a.notNull||a.pk))fail(t.name+'.'+a.name+' : SET NULL est incompatible avec NOT NULL ou PRIMARY KEY.');}}
 }
 const lines=['-- Export complet SQL Lab : structure, données et relations.', '-- Cible : MySQL 8.0.16+ ou MariaDB 10.4+. Importer dans une base VIDE.', '-- Les tables existantes ne sont jamais supprimées. Ne pas utiliser l’option ignorer les erreurs.', '-- TEXT indexé -> VARCHAR(255), autres textes -> LONGTEXT ; entiers -> BIGINT.', '-- Collation '+collation+(collation==='utf8mb4_unicode_ci'?' : comparaisons insensibles à la casse et aux accents.':' : comparaisons sensibles à la casse et aux accents.'), '-- Les espaces finaux et les règles de comparaison peuvent différer de SQLite.', '-- INTEGER PRIMARY KEY devient AUTO_INCREMENT ; les identifiants présents sont conservés, les règles futures peuvent différer.', ...warnings.map(message=>'-- À vérifier : '+message), 'SET @OSQL_OLD_MODE = @@SESSION.sql_mode;', "SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION';", 'SET NAMES utf8mb4 COLLATE '+collation+';', 'SET SESSION foreign_key_checks = 1;', ''];
 let size=0,count=0;
 function emit(s){size+=s.length;if(size>20000000)fail('export supérieur à 20 millions de caractères.');lines.push(s);}
 for(const t of tables){
  const defs=t.columns.map(c=>identifier(c.name)+' '+c.type+(c.kind==='text'?' CHARACTER SET utf8mb4 COLLATE '+collation:'')+(c.notNull||c.pk?' NOT NULL':' NULL')+(c.auto?' AUTO_INCREMENT':'')+t.defaults.get(c.name));
  if(t.pk.length)defs.push('PRIMARY KEY ('+t.pk.map(c=>qi(c.name)).join(', ')+')');
  for(const [i,ix] of t.indexes.entries()){if(ix.columns.reduce((sum,name)=>sum+(t.columns.find(c=>c.name===name).kind==='text'?1020:8),0)>3072)fail(t.name+' : index composite trop long pour InnoDB.');defs.push((ix.unique?'UNIQUE KEY ':'KEY ')+qi('osql_idx_'+i)+' ('+ix.columns.map(qi).join(', ')+')');}
  if(t.pk.reduce((sum,c)=>sum+(c.kind==='text'?1020:8),0)>3072)fail(t.name+' : clé primaire trop longue pour InnoDB.');
  for(const expr of t.checks)defs.push('CHECK ('+expr+')');
  let next='';const auto=t.columns.find(c=>c.auto);
  if(auto&&rows(db,"SELECT name FROM sqlite_schema WHERE name='sqlite_sequence'").length){const seq=rows(db,'SELECT CAST(seq AS TEXT) FROM sqlite_sequence WHERE name='+qs(t.name))[0]?.[0];if(seq!==undefined){const n=BigInt(seq)+1n;if(n>9223372036854775807n)fail(t.name+' : séquence épuisée.');if(n>0n)next=' AUTO_INCREMENT='+n;}}
  emit('CREATE TABLE '+qi(t.name)+' (\n  '+defs.join(',\n  ')+'\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE='+collation+next+';');
 }
 emit('\nSTART TRANSACTION;');
 for(const t of tables){
  // Numeric values are read as TEXT to preserve signed 64-bit integer precision.
  const projection=t.columns.flatMap(c=>['typeof('+qi(c.name)+')',"CASE typeof("+qi(c.name)+") WHEN 'integer' THEN CAST("+qi(c.name)+" AS TEXT) WHEN 'real' THEN "+qi(c.name)+" ELSE hex("+qi(c.name)+') END']);
  const st=db.prepare('SELECT '+projection.join(', ')+' FROM '+qi(t.name));
  try{while(st.step()){
   const raw=st.get(),canonical=new Map(),values=t.columns.map((c,i)=>{const kind=raw[2*i],v=raw[2*i+1];canonical.set(c.name,kind==='null'?null:v);
    if(kind==='null'){if(c.pk)fail(t.name+'.'+c.name+' : clé primaire NULL non compatible MySQL.');return 'NULL';}
    if(c.kind==='integer'&&kind!=='integer'||c.kind==='real'&&!['integer','real'].includes(kind)||c.kind==='text'&&kind!=='text'||c.kind==='blob'&&kind!=='blob')fail(t.name+'.'+c.name+' : valeur '+kind+' incompatible avec le type déclaré.');
    if(kind==='integer')return v;
    if(kind==='real'){if(!Number.isFinite(v))fail(t.name+'.'+c.name+' : nombre non fini.');return String(v);}
    if(kind==='blob')return "X'"+v+"'";
    const text=textValue(v,decoder,t.name+'.'+c.name);canonical.set(c.name,text.value);
    if(c.indexed&&Array.from(text.value).length>255)fail(t.name+'.'+c.name+' : texte indexé supérieur à 255 caractères.');
    return "CONVERT(X'"+text.hex+"' USING utf8mb4)";
   });
   for(const unique of t.uniqueKeys){
    const parts=unique.columns.map(c=>{const value=canonical.get(c.name);if(value===null||c.kind!=='text')return value;const trimmed=value.replace(/ +$/,'');return collation==='utf8mb4_unicode_ci'?trimmed.replace(/[A-Z]/g,ch=>ch.toLowerCase()):trimmed;});
    if(parts.some(value=>value===null))continue;
    const key=JSON.stringify(parts);if(unique.seen.has(key))fail(t.name+' : collision de valeurs dans la clé UNIQUE/PRIMARY KEY ('+unique.columns.map(c=>c.name).join(', ')+') avec '+collation+' (casse ou espaces finaux). Corrigez les valeurs ou choisissez une comparaison adaptée.');unique.seen.add(key);
   }
   emit('INSERT INTO '+qi(t.name)+' ('+t.columns.map(c=>qi(c.name)).join(', ')+') VALUES ('+values.join(', ')+');');count++;
  }}finally{st.free();}
 }
 emit('COMMIT;\n');
 // Add relations last: cycles work without disabling FK validation on loaded data.
 for(const [ti,t] of tables.entries())for(const fk of t.fks){const target=byName.get(fk.table.toLowerCase());for(const part of fk.parts){const a=t.columns.find(c=>c.name===part.from),b=target.columns.find(c=>c.name===part.to);if(a.type!==b.type)fail(t.name+' : types incompatibles dans une clé étrangère.');}
  emit('ALTER TABLE '+qi(t.name)+' ADD CONSTRAINT '+qi('osql_fk_'+ti+'_'+fk.id)+' FOREIGN KEY ('+fk.parts.map(p=>qi(p.from)).join(', ')+') REFERENCES '+qi(target.name)+' ('+fk.parts.map(p=>qi(p.to)).join(', ')+') ON UPDATE '+fk.update+' ON DELETE '+fk.delete+';');
 }
 emit('SET SESSION sql_mode = @OSQL_OLD_MODE;');
 return {sql:lines.join('\n')+'\n',tables:tables.length,rows:count,collation,warnings};
}
const api={exportDatabase};scope.OuinpoSqlMysql=api;if(typeof module!=='undefined'&&module.exports)module.exports=api;
})(typeof self!=='undefined'?self:globalThis);
