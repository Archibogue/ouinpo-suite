/* Shared by the editor, SQLite worker and tests. Never rewrites SQL. */
(function(root,factory){const api=factory();if(typeof module==='object'&&module.exports)module.exports=api;else root.OuinpoSqlAssist=api;})(typeof self!=='undefined'?self:globalThis,function(){
'use strict';
const quote=name=>'"'+String(name).replaceAll('"','""')+'"';
// SQLite keyword list: https://www.sqlite.org/lang_keywords.html
const keywords=new Set(('ABORT ACTION ADD AFTER ALL ALTER ALWAYS ANALYZE AND AS ASC ATTACH AUTOINCREMENT BEFORE BEGIN BETWEEN BY CASCADE CASE CAST CHECK COLLATE COLUMN COMMIT CONFLICT CONSTRAINT CREATE CROSS CURRENT CURRENT_DATE CURRENT_TIME CURRENT_TIMESTAMP DATABASE DEFAULT DEFERRABLE DEFERRED DELETE DESC DETACH DISTINCT DO DROP EACH ELSE END ESCAPE EXCEPT EXCLUDE EXCLUSIVE EXISTS EXPLAIN FAIL FILTER FIRST FOLLOWING FOR FOREIGN FROM FULL GENERATED GLOB GROUP GROUPS HAVING IF IGNORE IMMEDIATE IN INDEX INDEXED INITIALLY INNER INSERT INSTEAD INTERSECT INTO IS ISNULL JOIN KEY LAST LEFT LIKE LIMIT MATCH MATERIALIZED NATURAL NO NOT NOTHING NOTNULL NULL NULLS OF OFFSET ON OR ORDER OTHERS OUTER OVER PARTITION PLAN PRAGMA PRECEDING PRIMARY QUERY RAISE RANGE RECURSIVE REFERENCES REGEXP REINDEX RELEASE RENAME REPLACE RESTRICT RETURNING RIGHT ROLLBACK ROW ROWS SAVEPOINT SELECT SET TABLE TEMP TEMPORARY THEN TIES TO TRANSACTION TRIGGER UNBOUNDED UNION UNIQUE UPDATE USING VACUUM VALUES VIEW VIRTUAL WHEN WHERE WINDOW WITH WITHOUT').split(' '));
const identifier=name=>/^[A-Za-z_][A-Za-z0-9_]*$/.test(name)&&!keywords.has(name.toUpperCase())?name:quote(name);
function nameIssue(name,kind){
 const expected=kind==='table'?name.toUpperCase():name.toLowerCase();
 const plain=name.normalize('NFD').replace(/\p{M}/gu,'');
 if(name!==plain||name!==expected){const example=(kind==='table'?plain.toUpperCase():plain.toLowerCase());return (kind==='table'?'La table':'Le champ')+' « '+name+' » doit être sans accent et en '+(kind==='table'?'MAJUSCULES':'minuscules')+'. Exemple : '+example+'.';}
 return null;
}
function problems(catalog){const out=[];for(const table of catalog){if(table.type==='view')continue;const problem=nameIssue(table.name,'table');if(problem)out.push(problem);for(const col of table.columns){const p=nameIssue(col,'field');if(p)out.push(p+' Table : '+table.name+'.');}}return out;}
function changes(before,after){const known=new Map(before.map(t=>[t.schema+'\0'+t.name,t]));for(const table of after){if(table.type==='view')continue;const old=known.get(table.schema+'\0'+table.name);if(!old){const p=nameIssue(table.name,'table');if(p)return p;}for(const col of table.columns){if(!old||!old.columns.includes(col)){const p=nameIssue(col,'field');if(p)return p+' Table : '+table.name+'.';}}}return null;}
function tokens(sql){const out=[];let i=0;while(i<sql.length){const start=i,c=sql[i];if(/\s/.test(c)){i++;continue;}
 if(sql.slice(i,i+2)==='--'){const end=sql.indexOf('\n',i+2);i=end<0?sql.length:end;out.push({kind:'comment',start,end:i,closed:end>=0,text:sql.slice(start,i)});continue;}
 if(sql.slice(i,i+2)==='/*'){const end=sql.indexOf('*/',i+2);i=end<0?sql.length:end+2;out.push({kind:'comment',start,end:i,closed:end>=0,text:sql.slice(start,i)});continue;}
 if(c==="'"||c==='"'||c==='`'||c==='['){const close=c==='['?']':c;let text='',closed=false;i++;while(i<sql.length){if(sql[i]===close){if(close!==']'&&sql[i+1]===close){text+=close;i+=2;continue;}i++;closed=true;break;}text+=sql[i++];}out.push({kind:c==="'"?'string':'quoted',start,end:i,closed,text});continue;}
 if(/[\p{L}\p{N}\p{M}_$]/u.test(c)){i++;while(i<sql.length&&/[\p{L}\p{N}\p{M}_$]/u.test(sql[i]))i++;out.push({kind:'word',start,end:i,text:sql.slice(start,i)});continue;}
 i++;out.push({kind:'symbol',start,end:i,text:c});
 }return out;}
function suggest(sql,caret,catalog){const before=sql.slice(0,caret),list=tokens(before);let last=list[list.length-1],prefix='',from=caret,closing=null;
 if(last&&last.end===caret){if(last.kind==='comment'&&!last.closed||last.kind==='string'&&!last.closed)return null;if(last.kind==='quoted'&&last.closed||last.kind==='string'&&last.closed)return null;if(last.kind==='word'||last.kind==='quoted'&&!last.closed){prefix=last.text;from=last.start;if(last.kind==='quoted')closing=sql[last.start]==='['?']':sql[last.start];list.pop();}}
 const significant=list.filter(t=>t.kind!=='comment');const dot=significant[significant.length-1],owner=significant[significant.length-2];let choices=[];
 if(dot?.text==='.'&&owner&&['word','quoted'].includes(owner.kind)){const table=catalog.find(t=>t.name.toLowerCase()===owner.text.toLowerCase());if(!table)return null;choices=table.columns.map(name=>({name,type:'champ',detail:table.name}));}
 else{if([...prefix].length<2)return null;const fields=new Map();for(const table of catalog){choices.push({name:table.name,type:table.type==='view'?'vue':'table',detail:table.schema});for(const col of table.columns){const entry=fields.get(col)||{name:col,type:'champ',detail:''};entry.detail+=(entry.detail?', ':'')+table.name;fields.set(col,entry);}}choices.push(...fields.values());}
 const lower=prefix.toLowerCase();choices=choices.filter(c=>c.name.toLowerCase().startsWith(lower)).sort((a,b)=>a.name.localeCompare(b.name,'fr')).slice(0,50);
 let to=caret;while(to<sql.length&&/[\p{L}\p{N}\p{M}_$]/u.test(sql[to]))to++;
 if(closing&&sql[to]===closing)to++;
 return choices.length?{from,to,items:choices.map(c=>({...c,insert:closing?quote(c.name):identifier(c.name)}))}:null;
}
return {quote,identifier,nameIssue,problems,changes,tokens,suggest};
});
