/* No student secrets or expected answers are embedded in this client. */
(() => {
  'use strict';
  const labels = {not_acquired: 'Non acquis', in_progress: 'En cours', consolidating: 'À consolider', acquired: 'Acquis'};
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const uuid = () => crypto.randomUUID();
  const date = n => new Date(n * 1000).toLocaleString('fr-FR');
  const question = () => ({id: 'q' + uuid(), prompt: '', type: 'text', points: 1, expected: '', criteria: []});
  document.querySelectorAll('[data-online]').forEach(root => {
    let pending = null, stopped = false, busy = false, dirty = false, state, sessionId = Number(root.dataset.session), timer, autosave;
    let lease = uuid(); // A new page requires teacher resumption in exam mode.
    const api = async (path, body) => {
      const controller = new AbortController(); const timeout = setTimeout(() => controller.abort(), 15000);
      try {
        const r = await fetch(root.dataset.root + path, {method: body ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
          headers: {'X-WP-Nonce': root.dataset.nonce, 'Content-Type': 'application/json'}, ...(body ? {body: JSON.stringify(body)} : {})});
        const data = await r.json();
        if (!r.ok) { const e = new Error(data.message || 'Échec de la requête'); e.status = r.status; throw e; } return data;
      } finally { clearTimeout(timeout); }
    };
    const message = (text, error = false) => { const e = root.querySelector('[data-message]'); if (e) { e.textContent = text; e.classList.toggle('error', error); } };
    const base = title => { root.innerHTML = `<h1>${esc(title)}</h1><p data-message role="status" aria-live="polite"></p><div data-body></div>`; return root.querySelector('[data-body]'); };
    const run = fn => async e => { e?.preventDefault(); try { await fn(e); } catch (error) { if (!error.handled) message(error.message, true); } };
    const summary = grade => `<p><strong>${esc(grade.total)} / ${esc(grade.max)}</strong>${grade.complete === false ? ' — correction partielle' : ''}</p><ul>${Object.entries(grade.competencies).map(([id, values]) => `<li>${esc(grade.labels?.[id] || ('BO ' + id))} : ${values.map(v => esc(labels[v])).join(' · ')}</li>`).join('')}</ul>`;

    async function listStudent() {
      const body = base('Mes devoirs en ligne'); const rows = await api('sessions');
      body.innerHTML = rows.length ? rows.map(s => `<article><h2>${esc(s.title)}</h2><p>${s.mode === 'exam' ? 'Examen en salle — SEB requis' : 'Devoir à domicile'} · Remise avant ${date(s.closes)}</p><a class="button" href="${esc(root.dataset.home)}?ouinpo_online_session=${s.id}">Consulter les conditions</a>${s.published ? ` <a class="button" href="${esc(root.dataset.home)}?ouinpo_online_review=${s.id}">Consulter ma copie et mon bilan publié</a>` : ''}</article>`).join('') : '<p>Aucun devoir affecté.</p>';
    }
    async function student() {
      state = await api(`sessions/${sessionId}${root.dataset.review === '1' ? '?review=1' : ''}`); drawStudent();
    }
    function drawStudent() {
      clearInterval(timer); clearInterval(autosave);
      const body = base(state.title);
      body.innerHTML = `<p>${state.mode === 'exam' ? 'Examen en salle — Safe Exam Browser' : 'Devoir à domicile'}</p><p>Du ${date(state.opens)} au ${date(state.closes)}</p><p>${state.duration ? `Durée : ${state.duration} min (+ ${state.extra} min), dans la limite du créneau.` : 'Sans durée individuelle, jusqu’à la date de remise.'}</p><h2>Consignes</h2><pre>${esc(state.instructions)}</pre><h2>Ressources et outils autorisés</h2><pre>${esc(state.tools)}</pre>`;
      if (!state.copy) {
        body.insertAdjacentHTML('beforeend', '<button data-start>Commencer ma copie</button>');
        body.querySelector('[data-start]').onclick = run(async () => { state = await api(`sessions/${sessionId}`, {action: 'start', lease}); drawStudent(); }); return;
      }
      const locked = state.copy.status !== 'working';
      body.insertAdjacentHTML('beforeend', `<p data-time></p>${locked ? '<h2>Copie remise et verrouillée</h2>' : `<p>En cas de reprise encadrée, communiquer ce code au professeur : <code>${esc(lease)}</code></p>`}<ul>${(state.resources || []).map(f => `<li><a href="${esc(f.url)}">${esc(f.name)}</a></li>`).join('')}</ul><div data-answers>${state.questions.map(q => `<section><h2>Question ${esc(q.id)} — ${q.points} points</h2><pre>${esc(q.prompt)}</pre><label>Réponse ${q.type === 'code' ? '(code)' : '(texte)'}<textarea ${locked ? 'readonly' : ''} data-answer="${esc(q.id)}" class="${q.type}" spellcheck="${q.type !== 'code'}">${esc(state.copy.answers[q.id] || '')}</textarea></label>${state.correction ? `<p>${state.correction.questions[q.id].points} / ${q.points}</p><pre>${esc(state.correction.questions[q.id].comment)}</pre>` : ''}</section>`).join('')}</div>${!locked ? '<button data-save>Sauvegarder maintenant</button> <button data-submit>Rendre ma copie</button> <button data-retry hidden>Réessayer la requête</button>' : ''}`);
      if (state.correction) body.insertAdjacentHTML('beforeend', `<h2>Bilan publié</h2>${summary(state.correction)}`);
      if (locked) { message('Dernière sauvegarde acceptée conservée.'); return; }
      message('Copie chargée depuis le serveur.');
      body.querySelectorAll('[data-answer]').forEach(el => el.addEventListener('input', () => { dirty = true; message('Modifications non sauvegardées.'); }));
      body.querySelector('[data-save]').onclick = run(() => save('save'));
      body.querySelector('[data-submit]').onclick = run(async () => {
        if (pending || busy) throw new Error('Attendez la confirmation de la sauvegarde en cours.');
        if (confirm('Rendre définitivement cette copie ? Vous ne pourrez plus modifier vos réponses.')) await save('submit');
      });
      body.querySelector('[data-retry]').onclick = run(() => { stopped = false; return save(pending?.action || 'save'); });
      let offset = state.now * 1000 - Date.now();
      const tick = () => {
        const seconds = Math.max(0, Math.floor((state.copy.deadline * 1000 - Date.now() - offset) / 1000));
        body.querySelector('[data-time]').textContent = `Temps restant : ${Math.floor(seconds / 60)} min ${seconds % 60} s`;
        if (!seconds) {
          stopped = true; clearInterval(timer); clearInterval(autosave);
          body.querySelectorAll('[data-answer], [data-save], [data-submit]').forEach(el => el.disabled = true);
          message('Temps écoulé : le serveur conserve la dernière sauvegarde acceptée. Vérification…');
          api(`sessions/${sessionId}`).then(v => { state = v; if (v.copy.status !== 'working') drawStudent(); }).catch(e => message('Temps écoulé. Confirmation indisponible : ' + e.message, true));
        }
      }; tick(); timer = setInterval(tick, 1000);
      autosave = setInterval(() => { if (!stopped && !busy && (dirty || state.mode === 'exam')) save('save').catch(() => {}); }, 10000);
    }
    async function save(action) {
      if (busy || stopped) return;
      if (!pending) pending = {action, lease, revision: state.copy.revision, request_id: uuid(), answers: Object.fromEntries([...root.querySelectorAll('[data-answer]')].map(el => [el.dataset.answer, el.value]))};
      busy = true; message('Sauvegarde en cours…');
      if (pending.action === 'submit') root.querySelectorAll('[data-answer], [data-submit]').forEach(el => el.disabled = true);
      try {
        const sent = pending; const v = await api(`sessions/${sessionId}`, sent);
        state = v; pending = null;
        dirty = [...root.querySelectorAll('[data-answer]')].some(el => el.value !== (sent.answers[el.dataset.answer] || ''));
        message(dirty ? 'Sauvegarde confirmée ; nouvelles modifications en attente.' : 'Sauvegarde confirmée par le serveur à ' + new Date().toLocaleTimeString('fr-FR'));
        root.querySelector('[data-retry]')?.setAttribute('hidden', '');
        if (v.copy.status !== 'working') drawStudent();
      } catch (e) {
        if ([400, 403, 409, 423].includes(e.status)) stopped = true;
        message(e.message + ' — Texte conservé dans cette page, sauvegarde non confirmée.' + (e.status === 409 ? ' Copiez votre texte avant de recharger.' : ''), true);
        root.querySelector('[data-retry]')?.removeAttribute('hidden'); e.handled = true; throw e;
      } finally {
        busy = false;
        if (state.copy.status === 'working' && !stopped) root.querySelectorAll('[data-answer], [data-submit]').forEach(el => el.disabled = false);
      }
    }
    window.addEventListener('beforeunload', e => { if (dirty || pending || (state?.mode === 'exam' && state.copy?.status === 'working')) { e.preventDefault(); e.returnValue = ''; } });
    const incident = event => { if (state?.mode === 'exam' && state.copy?.status === 'working') api(`sessions/${sessionId}`, {action: 'event', event}).catch(() => {}); };
    document.addEventListener('visibilitychange', () => { if (document.hidden) incident('visibility'); });
    window.addEventListener('offline', () => { if (state?.copy?.status === 'working') message('Connexion interrompue. Les modifications restent dans cette page.', true); incident('offline'); });
    window.addEventListener('online', () => { incident('online'); if (!stopped && pending) save(pending.action).catch(() => {}); });

    let catalog, models, sessions;
    async function teacher() {
      [catalog, models, sessions] = await Promise.all([api('catalog'), api('models'), api('sessions?teacher=1')]);
      const body = base('Devoirs en ligne');
      body.innerHTML = '<p>1. Préparer un modèle · 2. Affecter une version figée · 3. Corriger et publier</p><button data-new>Nouveau modèle</button><div data-models></div><h2>Sessions et corrections</h2><div data-sessions></div>';
      body.querySelector('[data-models]').innerHTML = models.map(m => `<article><strong>${esc(m.subject.title)}</strong> <button data-edit="${m.id}">Modifier</button> <button data-assign="${m.id}">Affecter à une classe</button></article>`).join('');
      body.querySelector('[data-sessions]').innerHTML = sessions.map(s => `<p><button data-session-id="${s.id}">${esc(s.title)} — ${s.mode === 'exam' ? 'Salle' : 'Domicile'}</button></p>`).join('');
      body.querySelector('[data-new]').onclick = () => editModel({subject: {title: '', instructions: '', questions: [question()], resources: []}});
      body.querySelectorAll('[data-edit]').forEach(b => b.onclick = () => editModel(models.find(m => m.id === +b.dataset.edit)));
      body.querySelectorAll('[data-assign]').forEach(b => b.onclick = () => assign(models.find(m => m.id === +b.dataset.assign)));
      body.querySelectorAll('[data-session-id]').forEach(b => b.onclick = run(() => correction(+b.dataset.sessionId)));
    }
    function editModel(model) {
      const draft = structuredClone(model.subject); const body = base(model.id ? 'Modifier le modèle' : 'Nouveau modèle');
      body.innerHTML = `<form data-form><label>Titre<input name="title" required value="${esc(draft.title)}"></label><label>Consignes<textarea name="instructions">${esc(draft.instructions)}</textarea></label><label>Identifiants des fichiers de ressources privées, séparés par des virgules<input name="resources" value="${esc(draft.resources.join(','))}"></label><div data-questions></div><button type="button" data-add>Ajouter une question</button><label>Reprendre un exercice<select data-exercise><option value="">Choisir…</option>${catalog.exercises.map(e => `<option value="${e.id}">${esc(e.title)}</option>`).join('')}</select></label><button type="button" data-import>Importer l’énoncé</button><p><button>Enregistrer le modèle</button> <button type="button" data-back>Retour</button></p></form>`;
      const form = body.querySelector('form');
      const resourceLabel = form.elements.resources.parentElement;
      resourceLabel.innerHTML = `Ressources privées (sélection multiple)<select name="resources" multiple>${(catalog.resources || []).map(f => `<option value="${f.id}" ${draft.resources.includes(+f.id) ? 'selected' : ''}>${esc(f.title)}</option>`).join('')}</select>`;
      const capture = () => {
        draft.title = form.elements.title.value; draft.instructions = form.elements.instructions.value;
        draft.resources = [...form.elements.resources.selectedOptions].map(o => +o.value);
        body.querySelectorAll('[data-q]').forEach((box, i) => {
          const q = draft.questions[i]; ['prompt','type','expected','points'].forEach(k => q[k] = box.querySelector(`[data-field="${k}"]`).value);
          q.criteria = [...box.querySelectorAll('[data-criterion]')].map(c => ({id: +c.querySelector('select').value, criterion: c.querySelector('textarea').value}));
        });
      };
      const draw = () => {
        body.querySelector('[data-questions]').innerHTML = draft.questions.map((q, i) => `<fieldset data-q><legend>Question ${i + 1}</legend><label>Énoncé<textarea data-field="prompt" required>${esc(q.prompt)}</textarea></label><label>Réponse<select data-field="type"><option value="text" ${q.type === 'text' ? 'selected' : ''}>Texte</option><option value="code" ${q.type === 'code' ? 'selected' : ''}>Code</option></select></label><label>Points (une seule fois par question)<input data-field="points" type="number" min="0" max="1000" step="0.25" value="${q.points}" required></label><label>Attendu — réservé au professeur<textarea data-field="expected">${esc(q.expected)}</textarea></label>${q.criteria.map((c, j) => `<div data-criterion><label>Compétence BO<select>${catalog.competencies.map(k => `<option value="${k.id}" ${+k.id === +c.id ? 'selected' : ''}>${esc(k.domain)} — ${esc(k.competency)}</option>`).join('')}</select></label><label>Critère spécifique<textarea>${esc(c.criterion)}</textarea></label><button type="button" data-remove-criterion="${i}:${j}">Retirer le critère</button></div>`).join('')}<button type="button" data-criterion-add="${i}">Ajouter une compétence et son critère</button> <button type="button" data-up="${i}">↑ Monter</button> <button type="button" data-down="${i}">↓ Descendre</button> <button type="button" data-remove="${i}">Supprimer la question</button></fieldset>`).join('');
        body.querySelectorAll('[data-up], [data-down], [data-remove], [data-criterion-add], [data-remove-criterion]').forEach(b => b.onclick = () => {
          capture();
          if (b.dataset.up !== undefined) { const i = +b.dataset.up; if (i) [draft.questions[i-1], draft.questions[i]] = [draft.questions[i], draft.questions[i-1]]; }
          if (b.dataset.down !== undefined) { const i = +b.dataset.down; if (i < draft.questions.length-1) [draft.questions[i+1], draft.questions[i]] = [draft.questions[i], draft.questions[i+1]]; }
          if (b.dataset.remove !== undefined) draft.questions.splice(+b.dataset.remove, 1);
          if (b.dataset.criterionAdd !== undefined && catalog.competencies.length) draft.questions[+b.dataset.criterionAdd].criteria.push({id: +catalog.competencies[0].id, criterion: ''});
          if (b.dataset.removeCriterion) { const [i,j] = b.dataset.removeCriterion.split(':').map(Number); draft.questions[i].criteria.splice(j,1); } draw();
        });
      }; draw();
      body.querySelector('[data-add]').onclick = () => { capture(); draft.questions.push(question()); draw(); };
      body.querySelector('[data-import]').onclick = () => { const e = catalog.exercises.find(e => +e.id === +body.querySelector('[data-exercise]').value); if (e) { capture(); draft.questions.push({...question(), prompt: e.title + '\n' + e.statement}); draw(); } };
      form.onsubmit = run(async () => { capture(); await api('models', {...draft, id: model.id || 0, revision: model.revision}); await teacher(); message('Modèle enregistré. Les sessions existantes conservent leur sujet.'); });
      body.querySelector('[data-back]').onclick = run(teacher);
    }
    function assign(model) {
      const body = base('Affecter : ' + model.subject.title);
      body.innerHTML = `<form><label>Classe<select name="group">${catalog.groups.map(g => `<option value="${g.id}">${esc(g.label)}</option>`).join('')}</select></label><label>Destinataires : IDs élèves facultatifs (vide = toute la classe)<input name="recipients"></label><label>Mode<select name="mode"><option value="home">Devoir à domicile</option><option value="exam">Examen en salle — SEB obligatoire</option></select></label><label>Ouverture (heure locale de cet ordinateur)<input name="opens" type="datetime-local" required></label><label>Remise / fin du créneau<input name="closes" type="datetime-local" required></label><label>Durée en minutes (0 = sans limite individuelle à domicile)<input name="duration" type="number" min="0" value="0"></label><label>Ressources et outils autorisés<textarea name="tools" required></textarea></label><label>Browser Exam Keys SEB (une par ligne, obligatoires en salle)<textarea name="seb_keys" autocomplete="off"></textarea></label><p>Le sujet, les compétences et le barème seront figés immédiatement. Prévoyez un créneau assez long pour les temps supplémentaires.</p><button>Créer la session</button> <button type="button" data-back>Retour</button></form>`;
      const form = body.querySelector('form');
      const recipientsLabel = form.elements.recipients.parentElement;
      const recipients = () => { recipientsLabel.innerHTML = `Destinataires (aucune sélection = toute la classe)<select name="recipients" multiple>${(catalog.members || []).filter(m => +m.group_id === +form.elements.group.value).map(m => `<option value="${m.user_id}">${esc(m.display_name)}</option>`).join('')}</select>`; };
      form.elements.group.onchange = recipients; recipients();
      form.onsubmit = run(async e => { const data = new FormData(e.target); const p = Object.fromEntries(data); p.model = model.id; p.opens = new Date(p.opens).getTime()/1000; p.closes = new Date(p.closes).getTime()/1000; p.recipients = data.getAll('recipients').map(Number).filter(Boolean); const s = await api('sessions', p); await correction(s.id); });
      body.querySelector('[data-back]').onclick = run(teacher);
    }
    async function correction(id, selectedUser = null, selectedQuestion = '') {
      const bundle = await api(`sessions/${id}?teacher=1`), s = bundle.session;
      const body = base('Session : ' + s.subject.title);
      const act = async p => { await api(`sessions/${id}?teacher=1`, {...p, revision: bundle.revision}); await correction(id, selectedUser, selectedQuestion); };
      body.innerHTML = `<p>${s.mode === 'exam' ? 'Examen en salle' : 'Devoir à domicile'} · ${date(s.opens)} → ${date(s.closes)}</p><p>Lien élève : <code>${esc(root.dataset.home)}?ouinpo_online_session=${id}</code></p><button data-back>Retour aux modèles</button> ${!s.opened ? '<button data-open>Ouvrir la session</button>' : '<strong>Session ouverte</strong>'}<h2>Suivi et bilan de classe</h2><table><thead><tr><th>Élève</th><th>État</th><th>Note / compétences</th><th>Actions</th></tr></thead><tbody>${s.recipients.map(uid => `<tr><td>${esc(bundle.students[uid])}</td><td>${esc(s.copies[uid]?.status === 'submitted' ? 'Remis' : s.copies[uid] ? 'En cours' : 'Non commencé')}</td><td>${s.grades[uid] ? summary(s.grades[uid]) : 'Non corrigé'} ${s.published[uid] ? 'Publié' : 'Privé'}</td><td><button data-user="${uid}">Voir / corriger</button> ${!s.copies[uid] ? `<button data-extra="${uid}">Temps supplémentaire (${s.extra[uid] || 0} min)</button>` : s.copies[uid].status === 'working' && s.mode === 'exam' ? `<button data-resume="${uid}">Autoriser une reprise</button>` : ''}</td></tr>`).join('')}</tbody></table><h2>Correction</h2><label>Élève<select data-user-select>${s.recipients.map(uid => `<option value="${uid}" ${uid === selectedUser ? 'selected' : ''}>${esc(bundle.students[uid])}</option>`).join('')}</select></label><label>Question (choisir une question pour corriger toute la classe)<select data-question-select><option value="">Toutes les questions de l’élève</option>${s.subject.questions.map(q => `<option value="${esc(q.id)}" ${q.id === selectedQuestion ? 'selected' : ''}>${esc(q.prompt.slice(0,90))}</option>`).join('')}</select></label><div data-correction></div>`;
      body.querySelector('[data-back]').onclick = run(teacher);
      if (!s.opened) body.querySelector('[data-open]').onclick = run(() => act({action: 'open'}));
      body.querySelectorAll('[data-extra]').forEach(b => b.onclick = run(async () => { const n = prompt('Minutes supplémentaires, dans la limite du créneau :', '0'); if (n !== null) await act({action: 'extra', user: +b.dataset.extra, minutes: +n}); }));
      body.querySelectorAll('[data-resume]').forEach(b => b.onclick = run(async () => { const code = prompt('Code de reprise affiché sur la page de l’élève :'); if (code) await act({action: 'resume', user: +b.dataset.resume, lease: code.trim()}); }));
      body.querySelectorAll('[data-user]').forEach(b => b.onclick = run(() => correction(id, +b.dataset.user)));
      body.querySelector('[data-user-select]').onchange = run(e => correction(id, +e.target.value, ''));
      body.querySelector('[data-question-select]').onchange = run(e => correction(id, +body.querySelector('[data-user-select]').value, e.target.value));
      const users = selectedQuestion ? s.recipients : [selectedUser || s.recipients[0]];
      body.querySelector('[data-correction]').innerHTML = users.map(uid => {
        const c = s.copies[uid]; if (!c) return `<p>${esc(bundle.students[uid])} : non commencé.</p>`;
        const grade = s.grades[uid]?.questions || {};
        return `<form data-grade-user="${uid}"><h3>${esc(bundle.students[uid])}</h3>${s.subject.questions.filter(q => !selectedQuestion || q.id === selectedQuestion).map(q => `<fieldset data-grade-q="${esc(q.id)}"><legend>${esc(q.prompt)}</legend><h4>Réponse</h4><pre>${esc(c.answers[q.id] || '')}</pre><h4>Attendu professeur</h4><pre>${esc(q.expected)}</pre><label>Points / ${q.points}<input data-points type="number" min="0" max="${q.points}" step="0.25" required value="${esc(grade[q.id]?.points ?? '')}"></label><label>Commentaire<textarea data-comment>${esc(grade[q.id]?.comment || '')}</textarea></label>${q.criteria.map(k => `<label>${esc(k.label)} — ${esc(k.criterion)}<select data-level="${k.id}" required><option value="">Non évalué</option>${Object.entries(labels).map(([v,l]) => `<option value="${v}" ${grade[q.id]?.levels[k.id] === v ? 'selected' : ''}>${l}</option>`).join('')}</select></label>`).join('')}</fieldset>`).join('')}<button ${c.status !== 'submitted' ? 'disabled' : ''}>Enregistrer la correction privée</button> <button type="button" data-publish="${uid}" ${!s.grades[uid] ? 'disabled' : ''}>Publier la correction enregistrée</button><details><summary>Journal utile</summary><ul>${c.events.map(e => `<li>${date(e.at)} — ${esc(e.type)}</li>`).join('')}</ul></details></form>`;
      }).join('');
      body.querySelectorAll('[data-grade-user]').forEach(form => form.onsubmit = run(async () => {
        const uid = +form.dataset.gradeUser, grade = structuredClone(s.grades[uid]?.questions || {});
        form.querySelectorAll('[data-grade-q]').forEach(q => grade[q.dataset.gradeQ] = {points: q.querySelector('[data-points]').value, comment: q.querySelector('[data-comment]').value, levels: Object.fromEntries([...q.querySelectorAll('[data-level]')].map(el => [el.dataset.level, el.value]))});
        await act({action: 'grade', user: uid, grade}); message('Correction privée enregistrée.');
      }));
      body.querySelectorAll('[data-publish]').forEach(b => b.onclick = run(async () => { if (confirm('Publier la dernière correction enregistrée pour cet élève ?')) await act({action: 'publish', user: +b.dataset.publish}); }));
      body.querySelectorAll('[data-grade-user]').forEach(form => {
        const uid = +form.dataset.gradeUser;
        if (!s.published[uid]) return;
        const competencies = [...new Map(s.subject.questions.flatMap(q => q.criteria).map(c => [c.id, c])).values()];
        if (!competencies.length) return;
        form.insertAdjacentHTML('beforeend', `<fieldset><legend>Synthèse vers le suivi BO existant</legend><p>Choisissez explicitement le niveau final pour chaque compétence. Ce transfert met à jour la progression BO.</p>${competencies.map(c => `<label>${esc(c.label)}<select data-bo="${c.id}"><option value="">Choisir un niveau de synthèse…</option>${Object.entries(labels).map(([v,l]) => `<option value="${v}">${l}</option>`).join('')}</select></label>`).join('')}<button type="button" data-sync>Transférer la synthèse au suivi BO</button>${s.bo_synced?.[uid] ? `<p>Dernier transfert : ${date(s.bo_synced[uid].at)}</p>` : ''}</fieldset>`);
        form.querySelector('[data-sync]').onclick = run(async () => {
          const levels = Object.fromEntries([...form.querySelectorAll('[data-bo]')].map(e => [e.dataset.bo, e.value]));
          if (confirm('Mettre à jour le suivi BO avec ces niveaux de synthèse ?')) await act({action: 'sync_bo', user: uid, levels});
        });
      });
      const complete = Object.values(s.grades).filter(g => g.complete);
      const counts = {}, competencyLabels = {};
      complete.forEach(g => Object.entries(g.competencies).forEach(([cid, values]) => {
        competencyLabels[cid] = g.labels?.[cid] || ('BO ' + cid); counts[cid] ||= {};
        values.forEach(v => counts[cid][v] = (counts[cid][v] || 0) + 1);
      }));
      body.insertAdjacentHTML('beforeend', `<h2>Synthèse de classe</h2><p>${complete.length} / ${s.recipients.length} copies entièrement corrigées${complete.length ? ` · Moyenne : ${(complete.reduce((sum,g) => sum + g.total, 0) / complete.length).toFixed(2)} points` : ''}</p><p>Occurrences observées par compétence (une observation par question évaluée, sans niveau final automatique) :</p><ul>${Object.entries(counts).map(([cid,values]) => `<li>${esc(competencyLabels[cid])} : ${Object.entries(values).map(([level,n]) => `${esc(labels[level])} ${n}`).join(' · ')}</li>`).join('')}</ul>`);
    }
    run(async () => { if (root.dataset.teacher === '1') await teacher(); else if (sessionId) await student(); else await listStudent(); })();
  });
})();
