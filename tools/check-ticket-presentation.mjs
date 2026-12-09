import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

class Element {
  constructor(tag) { this.tag=tag;this.children=[];this.dataset={};this.listeners={};this.isConnected=true;this.classList={add(){},remove(){}}; }
  append(...nodes){nodes.forEach(n=>n.parentNode=this);this.children.push(...nodes);}
  prepend(...nodes){this.children.unshift(...nodes);}
  replaceChildren(...nodes){this.children=nodes;}
  setAttribute(){}
  addEventListener(name,fn){this.listeners[name]=fn;}
  querySelectorAll(){return [];}
  remove(){if(this.parentNode)this.parentNode.children=this.parentNode.children.filter(n=>n!==this);this.isConnected=false;}
}
const window={OuinpoTicketing:{name:'PataDesk'}};
const server={state:'submitted',submissions:[{submitted_at:'2026-09-20T14:16:00Z',markdown:'# Copie',markdown_html:'<h1>Copie</h1>',scenario:{tickets:[]},rubric:[{id:'one',title:'Premier critère',max:4,instruction:'Justifier',private:'Réservé'},{id:'two',title:'Second critère',max:6,instruction:'Vérifier',private:'Réservé'}]}],history:[],draft:{criteria:{one:{points:0,comment:'Zéro explicite'},two:{points:null,comment:''}}}};
vm.runInNewContext(fs.readFileSync(new URL('../assets/js/front/ticket-simulator.js',import.meta.url),'utf8'),{window,document:{createElement:tag=>new Element(tag),querySelectorAll:()=>[]},fetch:async()=>({ok:true,json:async()=>server})});
const ui=window.OuinpoTicketUI;
const nodes=n=>[n,...n.children.flatMap(nodes)];
const text=n=>nodes(n).map(v=>v.textContent||'').join('\n');

for (const completed of [false,true]) {
  const root=new Element('div');
  new ui.Desk(root,{id:1,student_id:11,events:[],read_only:true,path_completed:completed,tickets:[]},()=>{});
  assert.equal(nodes(root).find(n=>n.textContent==='Télécharger mon bilan (.md)').disabled,!completed);
}
const incomplete=new Element('div');
ui.Desk.prototype.evidencePanel.call({a:{completion_status:'qualified'},remember:input=>input,root:incomplete},incomplete,{qualification_missing:['nature'],trace_missing:['context']});
assert.match(text(incomplete),/Impossible de terminer cet exercice/);
assert.match(text(incomplete),/Qualification : Nature de la demande/);
assert.match(text(incomplete),/Compte rendu : Contexte/);
assert.equal(incomplete.children[0].open,true);
assert.equal(nodes(incomplete).find(n=>n.textContent==='Terminer cet exercice').disabled,true);
const legacy='Traces déclarées par l’élève (à vérifier) : '+JSON.stringify({information:'À confirmer <img src=x onerror=alert(1)>',proof:'ligne 1\nligne 2'});
const trace=ui.traceContent(legacy);
assert.equal(trace.tag,'dl');assert.match(text(trace),/Informations recherchées/);assert.match(text(trace),/À confirmer <img/);assert.equal(nodes(trace).some(n=>n.innerHTML),false);
assert.equal(ui.traceContent('Traces déclarées par l’élève (à vérifier) : {oops').tag,'pre');
assert.equal(ui.dateLabel('2026-09-20 14:16:00'),ui.dateLabel('2026-09-20T14:16:00Z'));
assert.match(ui.dateLabel('2026-09-20T14:16:00Z'),/20\/09\/2026/);
assert.equal(ui.dateLabel('not a date'),'Date indisponible');
for(const mode of ['practice','graded']) {
  const root=new Element('div');root.dataset.showTitle='0';
  new ui.Desk(root,{id:1,student_id:11,events:[],read_only:true,completion_status:'qualified',path_completed:true,assessment:{mode,state:'working',attempts:1,rubric:[]},tickets:[{id:'T',title:'Qualification',status:'new',exercise_completed:true,fields:{},done:[],resources:[],tests:{},actions:[{id:'take',type:'take',label:'Prendre en charge'}]}]},()=>{});
  assert.match(text(root),/Parcours terminé pour ce ticket/);
  assert.equal(root.dataset.segfaultAttempt,'1');
  assert.equal(root.dataset.segfaultTicket,'T');
  assert.doesNotMatch(text(root),/Objectif pédagogique atteint/);
  assert.doesNotMatch(text(root),/Prochaine étape proposée|Travail en cours|Étape actuelle/);
  assert.equal(nodes(root).some(n=>n.tag==='h2'&&n.textContent==='PataDesk'),false);
  if(mode==='graded')assert.match(text(root),/travail reste à remettre/);
  else assert.match(text(root),/Aucune remise notée attendue/);
}
const grading=new Element('div');
await ui.Desk.prototype.assessmentPanel.call({a:{id:1,teacher_view:true,assessment:{mode:'graded',state:'submitted',rubric:[]}},root:grading},grading);
const inputs=nodes(grading).filter(n=>n.type==='number');
assert.equal(inputs[0].value,0);assert.equal(inputs[1].value,'');
assert.match(text(grading),/1 \/ 2 critères renseignés · 0 \/ 10 points/);
inputs[1].value='3';inputs[1].listeners.input();
assert.match(text(grading),/2 \/ 2 critères renseignés · 3 \/ 10 points/);
assert.equal(nodes(grading).filter(n=>n.innerHTML).length,1);
for(const delayed of ['/scenarios','/attempts']) {
  let complete;
  const pending=new Promise(resolve=>complete=resolve);
  const root=new Element('div');root.dataset.canManage='1';
  vm.runInNewContext(fs.readFileSync(new URL('../assets/js/admin/ticket-simulator-admin.js',import.meta.url),'utf8'),{
    window:{OuinpoTicketUI:{...ui,api:async path=>path===delayed?pending:[]},OuinpoTicketing:{name:'PataDesk'}},
    document:{querySelectorAll:()=>[root]},URLSearchParams,
  });
  await Promise.resolve();await Promise.resolve();
  await nodes(root).find(n=>n.textContent==='Remises, correction et export CSV').listeners.click();
  complete([]);await Promise.resolve();await Promise.resolve();await Promise.resolve();
  assert.match(text(root),/Remises et correction/);
  assert.doesNotMatch(text(root),/Filtrer par étudiant|Tentatives et observation/);
}
for (const missing of [true,false]) {
  const root=new Element('div');
  new ui.Desk(root,{id:30,student_id:11,events:[],read_only:false,completion_status:'qualified',tickets:[{
    id:'UX',title:'Préciser une demande',status:'accepted',fields:{},done:[],resources:[],tests:{},
    trace_required:['information'],trace_missing:missing?['information']:[],qualification_missing:[],
    ai_recipients:[{id:'requester',label:'Demandeur'}],
    actions:[{id:'clarify',type:'question',label:'Clarifier le besoin et les conséquences'},{id:'communicate',type:'communication',label:'Informer du suivi'},{id:'test',type:'test',label:'Vérifier l’impression'}]
  }]},()=>{});
  const content=text(root);
  assert.match(content,/Clarifier le besoin et les conséquences/);
  assert.equal(nodes(root).filter(n=>n.tag==='button'&&n.textContent==='Envoyer le message et recevoir la réponse').length,0);
  assert.equal(nodes(root).find(n=>n.tag==='button'&&n.textContent==='Terminer cet exercice').disabled,missing);
  const report=nodes(root).find(n=>n.tag==='details'&&n.children.some(c=>c.tag==='summary'&&c.textContent.startsWith('Compte rendu de l’exercice')));
  assert.equal(nodes(report).filter(n=>n.tag==='textarea').length,1,'Only the requested report field is shown');
  const panels=nodes(root).filter(n=>n.tag==='section'&&n.className==='ouinpo-ticket-panel');
  assert.equal(panels.filter(n=>!n.hidden).length,1,'Only one work panel is visible');
  const navigation=nodes(root).filter(n=>n.tag==='button').map(n=>n.textContent);
  assert(navigation.indexOf('Conversation')<navigation.indexOf('Échanges et actions'));
  assert(nodes(root).some(n=>n.tag==='button'&&n.textContent==='Vérifier l’impression'));
}
{
  const root=new Element('div');
  const a={id:41,student_id:11,events:[],read_only:false,category_options:{Applicatif:['Portail','Export'],Documentation:['Procédure','Lien documentaire']},tickets:[{
    id:'CLASSIFICATION',title:'Classer le ticket',status:'accepted',fields:{category:'Applicatif',subcategory:'Export',assignee:'Vous',it_service:'DSIIR'},done:[],resources:[],tests:{},actions:[]
  }]};
  const desk=new ui.Desk(root,a,()=>{});
  const control=label=>nodes(root).filter(n=>n.tag==='label'&&n.textContent===label).at(-1)?.children[0];
  assert.equal(control('Catégorie').tag,'select');
  assert.equal(control('Sous-catégorie').tag,'select');
  assert.equal(control('Service informatique'),undefined);
  assert.deepEqual(control('Affectation').children.map(n=>n.textContent),['Non attribué','Vous']);
  assert.equal(control('Sous-catégorie').value,'Export');
  control('Catégorie').value='Documentation';
  control('Catégorie').listeners.input();
  control('Catégorie').listeners.change();
  assert.equal(control('Sous-catégorie').value,'','Category change clears the incompatible subcategory');
  assert.deepEqual(control('Sous-catégorie').children.map(n=>n.value),['','Procédure','Lien documentaire']);
  control('Sous-catégorie').value='Procédure';control('Sous-catégorie').listeners.input();
  desk.render();
  assert.equal(control('Catégorie').value,'Documentation','Category draft survives navigation');
  assert.equal(control('Sous-catégorie').value,'Procédure','Dependent subcategory draft survives navigation');
  assert.equal(control('Affectation').value,'Vous','Category change preserves assignment');
  desk.remember({value:'Ancien service',addEventListener(name,fn){if(name==='input')this.save=fn;}},'qualify:it_service').save();
  desk.render();
  assert.equal(control('Ancien brouillon de service à enregistrer').value,'Ancien service','Old service drafts remain recoverable');
  a.tickets[0].fields.assignee='support';a.tickets[0].assignee_label='Octette';a.tickets[0].assignment_waiting=true;desk.render();
  assert.equal(control('Affectation').disabled,true,'Outstanding scripted assignment is read-only');
  let submitted;desk.mutate=async(path,method,body)=>{submitted=body;};
  await nodes(root).find(n=>n.tag==='button'&&n.textContent==='Enregistrer la qualification').listeners.click();
  assert.equal(submitted.assignee,undefined,'Qualification does not resubmit the disabled specialist assignment');
  assert.equal(submitted.it_service,'Ancien service','Legacy service draft can be consumed normally');
}
console.log('Classification: linked menus, dependent drafts, simplified assignment and legacy draft recovery passed.');
console.log('Student UX: scripted actions, no free AI chat, scoped report and completion prerequisites passed.');
console.log('Presentation: legacy traces as literal text, French UTC conversion, qualified completion, pending submission, hidden title, zero vs unmarked and correction summary passed.');
console.log('Async navigation: late scenario and attempt lists cannot contaminate the results view.');
