// Scripted SPOPI curriculum. Repository artifacts only; no WordPress mutation.
import fs from 'node:fs';
const dir = new URL('./templates/patadesk/', import.meta.url);
const clone = x => structuredClone(x);
const policy = 'Matrice pédagogique SPOPI S1-03 v3. Colonnes urgence Faible / Moyenne / Forte. Impact Fort : P2 / P2 / P1 ; Moyen : P3 / P3 / P2 ; Faible : P3 / P3 / P2. P1 : traitement prioritaire et alerte du responsable ; P2 : traitement accéléré ; P3 : traitement planifié. Aucun délai contractuel ne découle de cette matrice.';
const transitions = {new:['accepted'],accepted:['diagnosing','waiting_user','waiting_specialist','escalated','resolved'],diagnosing:['waiting_user','waiting_specialist','escalated','resolved'],waiting_user:['diagnosing'],waiting_specialist:['diagnosing'],escalated:['diagnosing'],resolved:['reopened','closed'],reopened:['diagnosing','waiting_user','waiting_specialist','resolved'],closed:[]};
const users = [{id:'user',label:'Demandeur SPOPI',service:'SPOPI'}];
const specialists = [{id:'support',label:'Octette — support applicatif DSIIR',service:'Applicatif'},{id:'manager',label:'Gérard Ticket — responsable du support',service:'DSIIR'},{id:'access',label:'Référent habilitations',service:'Accès'}];
function question(id, label, result, requires=['take']) {
  return {id,type:'question',label,result,requires,states:['accepted','diagnosing','reopened'],requires_message:true,return_status:'diagnosing'};
}
function transfer(id, label, result, specialist_id='support', requires=['take']) {
  return {...question(id,label,result,requires),type:'transfer',specialist_id};
}
function test(id,label,result,requires=['take'],outcome='info') {
  return {id,type:'test',label,requires,states:['accepted','diagnosing','reopened'],repeatable:true,variants:[{requires:[],result,outcome}]};
}
function ticket(id,title,description,questions=[],expected={nature:'incident'}) {
  return {id,title,description,requester_id:'user',fields:{nature:'',category:'',impact:'',urgency:'',priority:'',priority_justification:'',assignee:''},expected,
    reference_facts:questions.map(a=>a.result).filter(Boolean).join('\n'),expected_solution:'Justifier avec les faits accessibles et identifier les inconnues. Aucune égalité de formulation exigée.',
    qualification_required:['nature','impact','urgency','priority','priority_justification'],trace_required:['context','information','initial_response'],resources:[],visible_resources:[],guided:true,transitions:clone(transitions),resolution_requires:[],resolution_tests:[],
    actions:[{id:'take',type:'take',label:'Prendre en charge',states:['new']},...questions,
      {id:'communicate',type:'communication',label:'Informer le demandeur',states:['accepted','diagnosing','reopened','resolved'],requires:['take'],requires_message:true,repeatable:true,result:'Votre message est reçu. Je reste disponible pour le prochain point de suivi.'},
      {id:'note',type:'technical_note',label:'Ajouter une note interne',requires_message:true,repeatable:true}]};
}
function documentary(t,traces) {t.qualification_required=[];t.trace_required=traces;return t;}
function resource(t,id,label,content,type='documentation') {t.resources.push(id);t.visible_resources.push(id);return {id,label,type,content};}
const criteria = expected => [
  {id:'method',title:'Démarche et exactitude',applicable:true,expected},
  {id:'evidence',title:'Traces et limites des preuves',applicable:true,expected:'Distinguer observations fournies, manipulations déclarées et preuves effectivement disponibles. Ne pas transformer un clic en réalisation. Respecter la chronologie des informations révélées.'},
  {id:'communication',title:'Communication et suivi',applicable:true,expected:'Messages utiles, exacts, adaptés au destinataire ; prochaine étape et suivi, sans cause ni délai inventés.'}
];
const catalog=[];
function save(key,week,title,scope,description,tickets,expected,resources=[],source='progression_bloc1_bts_sio1_tronc_commun_2026-2027.md',contract='Aucun délai contractuel chiffré fourni. Annoncer une prochaine étape et un point de suivi sans garantir une heure de résolution.') {
  const s={format_version:1,training_version:4,title:`SPOPI — ${week} — ${title}`,description,completion_status:scope,priority_policy:policy,service_agreement:contract,users:clone(users),specialists:clone(specialists),resources,tickets:clone(tickets),correction_criteria:criteria(expected)};
  const file=`SPOPI-${key}-v4.json`;
  fs.writeFileSync(new URL(file,dir),JSON.stringify(s,null,2)+'\n');
  catalog.push({week,title,file,source,scope}); return s;
}
const sybille=ticket('Q01','Réservation de la salle 204','Bonjour, Sybille Post-it, assistante de direction. Je ne peux pas réserver la salle 204.',[
  question('symptom','Préciser le symptôme et les étapes','Après sélection de la salle 204 dans le calendrier SPOPI, la page devient blanche. Le support a reproduit ce comportement.'),
  question('scope','Préciser le périmètre et les inconnues','Je n’ai pas encore essayé les autres salles ni un autre navigateur. La cause n’est pas connue. Je peux vous aider à préciser les conditions.')
]);
sybille.intake_mode='from_request';sybille.raw_request=sybille.description;
save('qualification','S1-02','Construire un ticket exploitable','qualified','Recueillir les faits, reformuler, qualifier et identifier les informations manquantes. Aucune résolution attendue.',[sybille],'Distinguer symptôme et cause supposée ; questions ciblées sans redemander les faits connus. Justifier une priorité provisoire, sans inventer une échéance.',[],'support_02_bloc1_s1-02_ce_centre_services_v4.md');
const boulier=ticket('A','Export du tableau de clôture','Madame Boulier : deux personnes du service comptable ne peuvent plus exporter le tableau de clôture. Envoi attendu aujourd’hui à 16 h.',[question('details','Vérifier le besoin et le contournement','Deux comptables sont concernées. Aucun autre export n’est actuellement confirmé ; il reste à rechercher un contournement.')],{nature:'incident',impact:'Moyen',urgency:'Forte',priority:'P2'});
const kevin=ticket('B','Déconnexions avec plusieurs onglets','Kévin Multitabs signale des déconnexions avec de nombreux onglets. Il peut continuer avec un seul onglet, mais plus lentement.',[question('details','Préciser la gêne et l’échéance','Je peux poursuivre avec un seul onglet. Je n’ai pas d’échéance métier particulière à vous annoncer. Je ne connais pas la cause des déconnexions.')],{nature:'incident',impact:'Faible',urgency:'Faible',priority:'P3'});
const octave=ticket('C','Bouton de validation rapide','Octave Décision souhaite un bouton de validation rapide pour demain. Le service actuel fonctionne.',[
  question('need','Clarifier le besoin métier','Je souhaite valider plusieurs demandes en une fois sur la page de suivi. Actuellement, je les valide séparément.'),
  question('deadline','Distinguer souhait et échéance métier','Demain est ma préférence. Je n’ai pas identifié de conséquence métier justifiant cette échéance. Le responsable métier doit encore étudier et autoriser la demande.')
],{nature:'evolution',impact:'Faible',urgency:'Faible',priority:'P3'});
const assistance=ticket('D','Trouver la procédure de réservation','Une collègue demande comment réserver une salle ; aucun dysfonctionnement n’est signalé.',[question('need','Préciser l’aide attendue','Je souhaite connaître les étapes de réservation et où trouver la procédure. Je n’ai pas encore essayé de réserver.')],{nature:'service'});
save('natures','S1-02','Distinguer incident, assistance et évolution','qualified','Qualifier trois demandes et justifier leur orientation possible. Aucun développement ni résolution.',[boulier,assistance,octave],'Incident : dégradation ; assistance : aide standard ; évolution : amélioration à étudier et autoriser. Ne pas confondre symptôme et problème au sens ITIL.');
save('priorisation','S1-03','Organiser les demandes concurrentes','qualified','Qualifier les trois demandes et justifier dans le bilan leur ordre de traitement.',[boulier,kevin,octave],'A : Moyen/Forte/P2 ; B : Faible/Faible ou Moyenne/P3 ; C : Faible/Faible/P3. Accepter les alternatives argumentées. Ne pas déduire une priorité du statut hiérarchique.',[],'support_03_bloc1_s1-03_ce_priorisation_v3.md');
const g=ticket('G','Tableau partagé lent','Le tableau partagé d’une équipe se charge lentement. Une extraction fiable permet de travailler jusqu’à la réunion de demain après-midi.',[
  question('baseline','Vérifier le contournement et ses limites','L’extraction est fiable pour le travail prévu jusqu’à la réunion de demain après-midi.'),
  question('update','Faire le point de suivi à 9 h 15','9 h 15 : l’extraction de secours échoue. Trois services ne peuvent plus transmettre une déclaration exigée à 10 h. Le responsable confirme une conséquence majeure pour leur activité.',['baseline']),
  transfer('alert','Prévenir Gérard Ticket et demander un arbitrage','J’ai reçu votre alerte. Je coordonne les ressources selon les conséquences métier, les échéances et les autres tickets P1.','manager',['update'])
],{nature:'incident',impact:'Fort',urgency:'Forte',priority:'P1'});
g.trace_required.push('reflection');
save('revision-priorite','S1-03','Réviser une priorité','qualified','Noter la qualification initiale avant le point de suivi, puis tracer heure, faits nouveaux, ancienne et nouvelle priorité et alerte.',[g],'Initialement Moyen/Moyenne/P3 (impact faible recevable si justifié), puis Fort/Forte/P1 à 9 h 15. Les anciennes décisions ne sont pas jugées avec les faits révélés plus tard.',[],'support_03_bloc1_s1-03_ce_priorisation_v3.md');
const nora=ticket('N','Feuilles d’émargement','Nora, formation : depuis 8 h, trois formateurs ne téléchargent plus les feuilles d’émargement. Message « téléchargement interrompu ». Un collègue peut les imprimer ; la session commence à 14 h.',[
  question('details','Demander les précisions utiles','Je dois encore relever le nom exact de l’application, le navigateur et les étapes suivies. L’impression reste possible depuis le poste du collègue. Je ne connais pas la cause.')
]);
nora.qualification_required=[];nora.trace_required=['initial_response','information'];
save('reponse-initiale','S1-04','Répondre à Nora','documented','Rédiger une réponse initiale de 5 à 8 lignes : accueil, reformulation, engagement, questions, suite et signature.',[nora],'Prise en charge sous 2 heures ouvrées ; aucune garantie de résolution avant 14 h. Questions utiles sans secret, faits exacts, ton professionnel.',[],'S1_04_PHP_Qualification/06_Cours_vendredi.md','Contrat de ce dossier : prise en charge sous 2 heures ouvrées. Aucune garantie de résolution avant 14 h.');
const transmission=documentary(ticket('T','Export en erreur 503','Incident déjà qualifié : export indisponible pour quatre personnes, lecture possible ; extraction antérieure utilisable jusqu’à demain midi. Cause inconnue.',[
  transfer('transmit','Transmettre la synthèse à Octette','J’ai reçu votre transmission. Pouvez-vous préciser les essais déjà réalisés et qui conserve le suivi utilisateur ?'),
  transfer('complete','Compléter la transmission et le suivi','Merci, votre complément est enregistré pour l’analyse. Aucun diagnostic ni délai de réparation n’est encore confirmé.','support',['transmit'])
]),['orientation','initial_response','reflection']);
save('transmission','S1-04','Orienter et garder le suivi','oriented','Transmettre les faits, répondre à la demande de précision et organiser attente et relance.',[transmission],'Destinataire pertinent, faits et inconnues, motif de l’attente, réponse attendue, responsable et relance. Aucune résolution annoncée.');
const access=ticket('H','Accès d’un nouvel archiviste','Un archiviste demande rapidement un accès en consultation au registre des archives.',[
  question('authorization','Préciser le besoin et la validation','J’ai besoin de consulter le registre à partir de lundi. La direction des archives n’a pas encore validé ma demande.'),
  transfer('orient','Transmettre au référent habilitations','La validation de la direction des archives est nécessaire avant attribution. Aucun accès n’est créé ; merci de conserver le suivi.','access',['authorization'])
],{nature:'service'});access.trace_required.push('orientation');
save('acces','S1-04','Obtenir une autorisation','oriented','Qualifier la demande et orienter vers le circuit d’autorisation. Aucune création de compte.',[access],'L’urgence ne crée pas une habilitation. Distinguer demande, autorisation et réalisation.',[],'procedure_gestion_tickets.html');
const color=ticket('O','Une couleur pour aujourd’hui','Octave Décision : « Il me faut une couleur supplémentaire dans mon tableau aujourd’hui ! »',[
  question('need','Questionner l’usage attendu','Je souhaite distinguer visuellement les demandes à relire. Le tableau fonctionne déjà.'),
  question('consequence','Clarifier la conséquence d’un report','Aujourd’hui est un souhait. Je n’ai pas de conséquence métier particulière à signaler en cas de report.')
],{nature:'evolution',impact:'Faible',urgency:'Faible',priority:'P3'});
save('demande-insistante','S1-03','Répondre à une demande insistante','qualified','Poser deux questions ciblées, reformuler, justifier la priorité et annoncer le prochain point de suivi.',[color],'Courtoisie malgré l’insistance ; ne pas confondre souhait, hiérarchie et urgence métier.',[],'support_03_bloc1_s1-03_ce_priorisation_v3.md');

// S1-05: faithful to the current local simulator, separate from the S1-03 case.
const diagnostic=documentary(ticket('D05','SPOPI-B1-TCK-014 — perte de saisie','Kévin perd sa saisie sur le portail. Dans cet exercice, l’efficacité du contournement « un seul onglet » reste à vérifier.',[
  question('context','Préciser les conditions du signalement','Je constate une déconnexion lors de l’envoi et je ne retrouve pas ma saisie. Je ne peux pas encore isoler le rôle des onglets et du temps passé avant l’envoi.'),
  transfer('handover','Transmettre le diagnostic et ses limites','Je peux poursuivre l’investigation sur un service réel à partir des conditions, résultats et preuves transmis. Les journaux et la configuration du serveur restent à examiner.')
]),['symptom','hypothesis','observed','proof','initial_response','reflection']);
const protocol=resource(diagnostic,'protocol','Protocole S1-05','Utiliser portail_simulation.html du dossier S1_05_Diagnostic. Réinitialiser et se connecter avant chaque essai. Même saisie fictive. E1 : 1 onglet / 2 min ; E2 : 3 onglets / 2 min ; E3 : 1 onglet / 25 min ; E4 : 3 onglets / 25 min. Avancer le temps après la saisie et avant l’envoi. Relever message exact, connexion, devenir de la saisie ; vérifier après reconnexion. Ajouter deux essais E5/E6 avec même nombre d’onglets et autres durées justifiées. Deux captures légendées minimum. Documenter limites et prochaine investigation. Aucune correction définitive attendue.','procedure');
diagnostic.reference_facts='Dans le simulateur fourni, E1/E2 réussissent ; E3/E4 : session expirée, déconnexion et saisie perdue, y compris après reconnexion. Seuil du modèle : 20 minutes. Aucun effet du nombre d’onglets dans ces essais. Les résultats ne prouvent pas la cause sur un serveur réel.';
save('s05-diagnostic','S1-05','Reproduire et observer','documented','Réaliser les six essais dans le simulateur fourni au cours. Reporter observations et références des captures, puis transmettre un diagnostic. Une référence de fichier seule ne prouve pas son contenu.',[diagnostic],'Comparer un paramètre à la fois ; confronter deux hypothèses aux essais. Ne pas supposer efficace le contournement un seul onglet. Réponse de 4 à 6 lignes présentant les limites de la simulation.',[protocol],'S1_05_Diagnostic/02_TP_2h.md');
const verification=documentary(ticket('D06','Tester une hypothèse','Dossier d’observations simulées : une demande longue est perdue lors de l’envoi. Choisir des tests, puis décider de la suite.',[
  test('short','Tester à 2 minutes avec un seul onglet','Environnement simulé réinitialisé : à 2 min, envoi réussi, connexion conservée.'),
  test('long','Tester à 25 minutes avec un seul onglet','Environnement simulé réinitialisé : à 25 min, session expirée et saisie perdue.'),
  test('tabs','Comparer 3 onglets à 25 minutes','Même durée et même saisie : session expirée et saisie perdue. Le nombre d’onglets ne distingue pas ces résultats.'),
  transfer('transmit','Transmettre les résultats et la prochaine investigation','Le comportement est documenté dans le modèle. La configuration et les journaux du service réel sont nécessaires pour poursuivre ; aucune correction serveur n’est établie.')
]),['hypothesis','observed','orientation','initial_response','reflection']);
save('s06-tests','S1-06','Tester et décider','documented','Analyser des résultats simulés, relier chaque test à une hypothèse et décider : investigation, mesure temporaire à vérifier ou transmission.',[verification],'Les résultats soutiennent une piste liée au temps dans le modèle ; ils ne prouvent pas une cause serveur. Distinguer test, contournement, correction et transmission.',[],'groupe_s1-06_traitement_verification.md');
function closure() {
  const t=documentary(ticket('D07','Réservation après intervention','Une intervention simulée sur le calendrier a été annoncée. Sybille doit encore vérifier la réservation de la salle 204.',[
    test('verify','Vérifier le parcours de réservation','Simulation : calendrier affiché, salle 204 sélectionnée, réservation confirmée dans le parcours de test.',['take'],'success'),
    test('verify_again','Rejouer après le retour négatif','Simulation après reprise : le parcours complet de Sybille aboutit à une réservation confirmée.',['verify'],'success')
  ]),['proof','reflection']);
  t.resolution_requires=['verify'];
  t.actions.push({id:'resolve',type:'resolve',label:'Documenter la résolution',states:['accepted','diagnosing','reopened'],repeatable:true},{id:'close',type:'close',label:'Clôturer après confirmation',states:['resolved']});
  t.requester_validation={enabled:true,replies:[{outcome:'persists',message:'Je viens de refaire le parcours : ma réservation reste impossible. Merci de reprendre le suivi.'},{outcome:'confirmed',message:'Je confirme que la réservation de la salle 204 fonctionne après la reprise et la nouvelle vérification.'}]};
  // A fresh full verification is required after the refusal; no click-only confirmation.
  t.confirmation_requires=['verify_again'];
  t.actions.find(a=>a.id==='verify_again').states=['reopened'];
  return t;
}
const closing=closure();
save('s07-cloture','S1-07','Vérifier, reprendre et clôturer','closed','Documenter une résolution, recevoir le retour de Sybille, reprendre les vérifications après refus et clôturer après confirmation. Résultats explicitement simulés.',[closing],'Compte rendu contexte, symptôme, actions, résultat, vérification et suite. Réponse utilisateur compréhensible ; ne pas inventer de validation.',[],'groupe_s1-07_cloture_compte_rendu.md');

// Later scenarios are proposed applications of the annual progression, with explicit deliverables.
const later=[
 ['s08-article','S1-08','Transformer une intervention en aide','Des collègues rencontrent régulièrement la même difficulté pour retrouver la procédure de réservation. Gérard demande un article réutilisable.','Un nouvel arrivant doit pouvoir suivre cette aide seul. Il lui faut les prérequis, les étapes, le résultat attendu et le contact en cas d’échec.',['context','correction','proof','reflection'],'Rédiger un article structuré en HTML simple dans l’environnement de cours. Fournir le texte et la référence du fichier.','Exactitude par rapport au dossier, prérequis, étapes ordonnées, résultat attendu, limites et vocabulaire adapté.'],
 ['s09-publication','S1-09','Publier une aide accessible','L’article d’aide est prêt mais reste difficile à retrouver dans le CMS pédagogique.','Je cherche une entrée claire dans la navigation et un titre qui annonce la tâche. Une illustration n’est utile que si elle aide à comprendre.',['context','correction','verification','proof'],'Publier dans le CMS pédagogique déjà installé : catégorie, titre, lien, média pertinent et navigation. Référencer la page et les captures de réglage.','Vérifier la publication réelle, la navigation et les liens. Une intention de publier ne prouve pas une publication.'],
 ['s10-procedure','S1-10','Améliorer une procédure testée','Un binôme a suivi votre aide mais reste bloqué. Il faut faire tester la procédure puis la corriger.','Je ne savais pas qu’il fallait se connecter avant la première étape. Une fois connecté, je ne retrouve pas le bouton cité : son emplacement n’est pas indiqué.',['observed','correction','verification','proof','initial_response'],'Faire tester la procédure par un autre binôme. Tracer difficultés, modifications et nouvel essai. Répondre au retour utilisateur.','Distinguer relecture et test effectif. Relier chaque correction à une difficulté et à une vérification.'],
 ['s11-audit','S1-11','Auditer une page SPOPI','Le responsable souhaite vérifier si une page du site représente correctement SPOPI et répond aux besoins de son public.','Le public visé est constitué de nouveaux usagers. La page doit expliquer le service et indiquer comment le contacter. Utilisez la charte et le dossier documentaire de la séance.',['context','information','observed','proof','reflection'],'Auditer la page, la charte et le dossier fournis au cours. Remettre constats, priorités et checklist juridique justifiée.','Relier public, image, charte et objectifs. Justifier les points juridiques avec le dossier étudié, sans inventer de conformité.'],
 ['s12-audience','S1-12','Interpréter visibilité et audience','Le responsable juge une page peu consultée et demande des améliorations.','Je souhaite que les visiteurs trouvent la procédure et accèdent au formulaire. La variation du nombre de visites ne suffit pas à expliquer leur comportement.',['observed','hypothesis','correction','proof','reflection'],'Analyser le rapport anonymisé fourni en ressource, proposer des améliorations SEO et expliquer une lecture SQL simple dans l’environnement de cours.','Distinguer indexation, positionnement et audience. Pas de causalité automatique. Vérifier ce que sélectionne la requête et la concordance des données.'],
 ['s13-affichage','S1-13','Vérifier les données affichées','Un utilisateur signale un écart entre les données attendues et celles affichées sur le site fourni au cours.','Je souhaite que la page affiche les enregistrements attendus et que le contrôle de saisie explique clairement un refus. Merci de vérifier les cas valides et invalides.',['symptom','hypothesis','correction','verification','proof'],'Dans le site de cours déjà fonctionnel, adapter la lecture/présentation des données et un contrôle JavaScript simple. Fournir les fichiers modifiés et les tests.','Comparer données et affichage, tester les cas limites. Une comparaison textuelle au corrigé ne remplace pas l’exécution et les preuves.'],
 ['s14-evolution','S1-14','Cadrer et réaliser une évolution limitée','Octave souhaite améliorer le tableau des demandes sur le site et les données déjà étudiés.','Je souhaite repérer les demandes en attente sans masquer les autres informations utiles. Le responsable doit valider le périmètre et les critères avant réalisation.',['context','information','orientation','correction','proof'],'Formaliser besoin, périmètre, autorisation et critères de réussite. Réaliser une adaptation limitée dans l’environnement fourni.','Distinguer enregistrement et autorisation. Critères observables, réalisation proportionnée et preuves.'],
 ['s15-recette','S1-15','Livrer et restituer','L’évolution est présentée au demandeur pour recette. Une réserve doit être examinée avant le bilan.','Le cas courant semble conforme, mais il faut aussi vérifier un tableau sans résultat et expliquer ce que voit l’utilisateur. Je réserve ma validation tant que ce cas n’est pas documenté.',['verification','correction','proof','initial_response','reflection'],'Vérifier les critères convenus, traiter la réserve, démontrer la réalisation et préparer une restitution individuelle courte.','Relier critères et tests, consigner la réserve et son traitement, distinguer validation simulée et validation réelle.']
];
for(const [key,week,title,request,reply,traces,mission,expected] of later){
  const t=documentary(ticket(week.replace('-',''),title,request,[question('need','Préciser les attentes du demandeur',reply),transfer('review','Présenter les éléments au responsable','Votre dossier est reçu pour examen. Les références de fichiers doivent être accompagnées des éléments permettant de vérifier la réalisation.','manager')]),traces);
  t.expected={nature:week==='S1-13'?'incident':'evolution'};
  const resources=[];
  if(week==='S1-08') resources.push(resource(t,'case','Dossier d’intervention à capitaliser','Dossier fictif : le lien direct de la procédure de réservation pointait vers une ancienne page. Le document à jour restait accessible par le menu Aide > Réserver une salle. Le lien a été actualisé ; le support a vérifié les deux accès et Sybille a confirmé la consultation. Ne pas en déduire les étapes de réservation non fournies.'));
  if(week==='S1-12') resources.push(resource(t,'audience','Rapport d’audience simulé','Données fictives, périodes de même durée : période A, 200 visites de la page / 40 clics vers le formulaire ; période B, 250 visites / 35 clics. Provenances : A, recherche 100 / accès direct 100 ; B, recherche 100 / accès direct 150. Aucune information sur les changements de campagne, le positionnement ou les profils des visiteurs.'));
  save(key,week,title,'documented',mission+' Atelier proposé selon la progression annuelle ; utiliser les supports pratiques de la séance.',[t],expected,resources);
}
save('global-permanence','S1-04','Une permanence à la DSIIR','qualified','Quatre dossiers à qualifier, prioriser et suivre. Pour G, consigner la décision initiale avant le point de suivi à 9 h 15. Aucun diagnostic approfondi ni résolution.',[boulier,kevin,octave,g],'Priorités justifiées, ordre de traitement argumenté, réponse initiale, évolution de G P3 vers P1 et alerte. Évaluer les décisions selon les faits connus à leur date.');
const fullIncident=clone(closing);
fullIncident.description=sybille.description;
fullIncident.qualification_required=clone(sybille.qualification_required);
fullIncident.actions.splice(1,0,
  question('scope','Préciser les conditions de réservation','La page devient blanche après sélection de la salle 204. Les autres salles et navigateurs restent à comparer.'),
  test('reproduce','Reproduire le signalement','Simulation : salle 204, page blanche ; une autre salle s’affiche normalement.'),
  transfer('investigate','Transmettre le diagnostic à Octette','Dans cette variante simulée, le support applicatif confirme un défaut sur le traitement de la salle 204 et prépare une correction autorisée. Merci de documenter vos essais et de vérifier ensuite le parcours utilisateur.'),
  {id:'apply',type:'technical',label:'Appliquer la correction autorisée dans la simulation',requires:['investigate','reproduce'],states:['diagnosing'],result:'Simulation : correction applicative appliquée ; le résultat doit encore être vérifié.'}
);
fullIncident.actions.find(a=>a.id==='verify').requires=['apply'];
save('global-incident','S1-07','Un incident de bout en bout','closed','Qualifier le signalement de Sybille, documenter le diagnostic et l’intervention simulée, résoudre, traiter le refus et vérifier avant clôture.',[fullIncident],'Démarche de diagnostic, résultats, compte rendu, reprise et confirmation. Ne pas présenter les tests simulés comme des manipulations réelles.');
const articleScenario=JSON.parse(fs.readFileSync(new URL('SPOPI-s08-article-v4.json',dir)));
const article=articleScenario.tickets[0];
article.actions.push(question('feedback','Recueillir le retour de test','Je ne retrouve pas l’aide par la navigation du CMS. Merci de vérifier le titre, le lien et le chemin d’accès.',['review']));
article.trace_required=['context','observed','correction','verification','proof','initial_response'];
save('global-capitalisation','S1-10','De l’incident à l’aide réutilisable','documented','À partir du dossier d’intervention, rédiger l’aide, la publier dans le CMS pédagogique, la faire tester et la corriger après retour. Conserver les preuves de chaque étape.',[article],'Cohérence dossier/article, publication, test croisé, correction et réponse au demandeur. Évaluer seulement les réalisations dont les preuves sont disponibles.',articleScenario.resources);
const evolutionScenario=JSON.parse(fs.readFileSync(new URL('SPOPI-s14-evolution-v4.json',dir)));
const delivery=evolutionScenario.tickets[0];
delivery.actions.push(question('reserve','Recueillir les réserves de recette','Le cas courant est présenté, mais je demande aussi la vérification d’un tableau vide avant de me prononcer.',['review']));
delivery.trace_required=['context','information','orientation','correction','verification','proof','initial_response','reflection'];
save('global-evolution','S1-14–15','Une évolution livrée et vérifiée','documented','Sur le site et les données du cours : besoin, autorisation, critères, adaptation limitée, tests, réserve de recette, documentation et restitution individuelle.',[delivery],'B1.2 et B1.3 : distinguer besoin, autorisation, réalisation, preuves et validation ; une discussion dans PataDesk seule ne démontre pas une réalisation web.');
fs.writeFileSync(new URL('catalogue-v4.json',dir),JSON.stringify(catalog,null,2)+'\n');
const demo=fs.readFileSync(new URL('SPOPI-qualification-v4.json',dir),'utf8');
fs.writeFileSync(new URL('modele-scenario.json',dir),demo);
fs.writeFileSync(new URL('../src/Modules/TicketSimulator/training-demo.php',import.meta.url),`<?php\ndefined('ABSPATH') || exit;\nreturn json_decode(<<<'SCENARIO_JSON'\n${demo}SCENARIO_JSON\n, true);\n`);
console.log(`${catalog.length} scénarios scriptés v4 générés. Aucune donnée WordPress modifiée.`);
