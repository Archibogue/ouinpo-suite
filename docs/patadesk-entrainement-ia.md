> Cadrage historique du 23 septembre, remplacé le 29 septembre 2026 par [les dialogues scriptés et la progression S1](patadesk-dialogues-scriptes.md). Les personnages IA ne sont plus actifs. Les tests et générateurs compatibles pointent désormais vers la v4.

# PataDesk — entraînement autonome et correction IA

Révision du 23 septembre 2026. Ce cadrage remplace les parcours qui demandaient une intervention dans un AP/TD/TP ou une correction réelle de code.

## Comportement

Les personnages utilisent le fournisseur IA du site (`OpenAI::respond`, intégration Albert/OpenAI existante). Les messages libres, questions des actions, transmissions, réponses différées et confirmations n'ont aucun secours conversationnel prédéfini. Une panne, un quota ou une réponse malformée laisse les événements et la révision inchangés ; les brouillons sont sauvegardés avant l'envoi. Réessayer le même bouton après rétablissement du fournisseur.

Le serveur garde les permissions, prérequis, transitions, attentes, affectations, ressources révélées et résultats des tests simulés. Le modèle peut proposer uniquement l'identifiant d'un échange actuellement disponible pour le destinataire. Il ne peut pas choisir une action technique, résoudre ou clôturer. Une réponse libre pertinente peut réaliser l'échange et recevoir son retour atomiquement. Les boutons d'action conservent une attente explicite, reprise avec « Recevoir la réponse ». Les confirmations appliquent les conditions factuelles du scénario ; dans les anciennes copies, le résultat prévu est conservé mais la formulation est générée par IA. Aucune transaction SQL ne reste ouverte pendant un appel fournisseur ; révision et droits sont revérifiés avant écriture.

Les interlocuteurs reçoivent la demande initiale, leur fiche, leur historique et les échanges autorisés. Ils ne reçoivent ni barème ni corrigé. Les anciens résultats conversationnels peuvent servir de faits de contexte au fournisseur pour la compatibilité, mais ne sont jamais affichés comme une réponse de secours. Les dialogues nécessaires restent disponibles même si l'ancienne option d'aide `ai_dialogue` est désactivée. Les indices et la correction IA restent des aides facultatives ; le commutateur IA global du site est respecté.

Chaque ticket des six scénarios SPOPI v3 contient désormais un `ideal_ticket` privé, modifiable dans l’administration : `summary` (demande reformulée), `qualification` (nature et priorité justifiées), `handling` (traitement et suivi), `verification` (conditions de fin), `response` (exemple de réponse finale). Il décrit le résultat attendu dans le périmètre de l’exercice, sans imposer une formulation exacte. Les anciens scénarios restent compatibles sans ce champ.

Les connaissances sont définies séparément dans `ai_dialogue.requester_context` et dans le `context` de chaque entrée de `ai_dialogue.specialists`, identifiée par `specialist_id`. Indiquer les faits connus, les informations inconnues, les autorisations et limites du personnage. Un spécialiste ne connaît pas automatiquement les précisions données au demandeur : l’élève doit les lui transmettre. Le correcteur reçoit le ticket idéal et toutes les fiches pour apprécier les traces en tenant compte des informations accessibles. Aucun de ces paramètres privés n’est envoyé à la vue élève.

Exemple E01 : Octave connaît le portail SPOPI, la page « Demandes en attente », l’emplacement au-dessus du tableau et le besoin de validation groupée avec confirmation. Le support connaît le circuit d’étude et d’autorisation, sans disposer d’un développement ou d’un délai validé. Le ticket idéal attend une qualification d’évolution et des critères d’acceptation, pas la réalisation du bouton. Une précision obtenue peut valider l’échange de clarification autorisé et libérer ses actions dépendantes ; les autres prérequis restent contrôlés par le serveur.

La génération met à jour les fichiers importables et la démonstration du dépôt. Elle ne modifie pas les scénarios déjà importés dans WordPress ni les instantanés des tentatives existantes. Pour utiliser ces nouvelles références sur un site, importer les scénarios mis à jour et démarrer de nouvelles tentatives.

## Correction

« Télécharger mon bilan » appelle désormais `AttemptCorrection`, avec une vue cohérente des traces, le périmètre, les faits de référence, les attendus privés, les critères applicables et les conventions SPOPI. Le correcteur apprécie le sens et les justifications, accepte plusieurs formulations et distingue données accessibles, déclarations, résultats simulés et erreurs éventuelles des personnages. Les événements antérieurs à la dernière remise à zéro sont exclus de la correction actuelle, mais conservés dans l'historique.

Chaque critère reçoit une appréciation (satisfaisant, à améliorer, non démontré ou hors périmètre), un extrait des traces, une explication et une proposition de reprise. Une citation inexistante, un critère manquant ou une réponse structurée invalide annule la correction entière. Le serveur impose « hors périmètre » aux critères exclus. Les attendus privés ne sont pas retournés dans les vues élève ; le modèle reçoit l'instruction de produire un retour sur les traces sans recopier le corrigé. Les entrées sont délimitées comme données non fiables, sans outil d'exécution ; la sortie est rendue inerte dans le Markdown.

Le statut « parcours terminé » constate les étapes et la présence des champs. Il ne devient jamais automatiquement « travail réussi ». Le cas `aa` peut terminer un parcours structurel, mais ne constitue pas une preuve exploitable ; il doit être signalé par la correction. Une appréciation positive fondée sur un extrait de deux octets ou moins est rejetée. La pertinence des autres appréciations est du ressort du modèle et de la vérification enseignante, sans prétendre à une garantie sémantique programmée. Aucun score automatique de maîtrise n'est déduit des clics ou d'une comparaison textuelle du code. La correction reste indicative, distincte de la note du professeur, et attachée au bilan téléchargé ; elle ne modifie pas les notes enregistrées.

En cas d'erreur, le bilan des traces reste téléchargeable avec une mention de correction indisponible. Aucun jugement favorable n'est substitué. La route `summary/plain` conserve l'export sans appel IA. Les aides désactivées pour une évaluation ne dévoilent pas la correction.

## Scénarios disponibles

Tous sont dans `tools/templates/patadesk/*-v3.json`, au format importable 1 avec `training_version: 3`.

| Fichier | Périmètre |
|---|---|
| SPOPI-qualification-v3.json | Message vague, recueil, reformulation et qualification |
| SPOPI-priorisation-v3.json | Trois demandes concurrentes, priorité et ordre argumentés |
| SPOPI-acces-v3.json | Accès d'un nouvel arrivant, autorisation et orientation |
| SPOPI-transmission-v3.json | Incident déjà qualifié, transmission et suivi |
| SPOPI-evolution-v3.json | Besoin et critères d'acceptation, sans développement |
| SPOPI-reprise-v3.json | Résolution contestée, réouverture, vérification simulée et clôture |

Les fichiers `SPOPI-*-v2.json` sont désormais des alias d'import vers les remplacements autonomes. `modele-scenario.json` et la démonstration proposée par l'administration utilisent la qualification v3. `demo.php` et les anciens imports AP restent des références historiques pour les tests de compatibilité ; ils ne constituent plus la démonstration active. Le générateur v2 délègue au générateur v3.

Matrice du cours `support_03_bloc1_s1-03_ce_priorisation_v3.md` : lignes Fort/Moyen/Faible et colonnes Faible/Moyenne/Forte, respectivement `P2/P2/P1`, `P3/P3/P2`, `P3/P3/P2`. L'interface utilise Fort, Forte et P1/P2/P3. Les valeurs historiques Élevé/Élevée restent affichables et correspondent à Fort/Forte ; les anciennes priorités textuelles ne sont pas réécrites dans les copies. Les supports S1-02 v4, S1-04 actualisé et la procédure DSIIR–SUP–001 ont également été consultés : autorisation distincte de réalisation, prise en charge distincte de résolution, validation distincte de clôture.

## Migration explicite

Aucune migration automatique au chargement du plugin. Aucun déploiement de production réalisé. Publier les nouveaux scénarios ne réécrit jamais les snapshots des tentatives existantes ni les copies remises.

Le CLI `tools/migrate-patadesk-training.php` est volontairement limité au site Local **bsiotest**. Il charge le module du dépôt. L'aperçu ne modifie rien :

```powershell
php -d mysqli.default_port=10009 tools/migrate-patadesk-training.php 'C:\Users\vonk\Local Sites\bsiotest\app\public' <id-professeur>
```

Pour appliquer, ajouter `--apply <nouveau-fichier-de-sauvegarde-prive> <ids-a-archiver-separes-par-virgule>`. Utiliser `none` pour importer uniquement. Le fichier de sauvegarde doit être nouveau, dans un répertoire existant hors de la racine web. La sauvegarde contient les cinq tables PataDesk et leurs schémas ; elle est vérifiée avant la moindre migration. L'opération transactionnelle crée les six scénarios manquants, archive uniquement les anciens IDs explicitement indiqués et désactive leurs affectations. Elle ne touche ni aux tentatives, ni aux états de leurs tickets, ni aux événements. Une nouvelle affectation est nécessaire avec une grille adaptée au périmètre. Les relances sont idempotentes par titre et propriétaire. Conserver la sauvegarde privée pour un retour arrière administré ; aucun effacement automatique.

## Recette locale reproductible

Sans WordPress ni fournisseur réel :

```powershell
node tools/build-patadesk-spopi-v3.mjs
php tools/check-ticket-ai-training.php
php tools/check-ticket-dialogue.php
php tools/check-ticket-pedagogy.php
php tools/check-ticket-assessment.php
php tools/check-ticket-reply-transitions.php
php tools/check-ticket-server-drafts.php
node tools/check-ticket-autosave.mjs
node tools/check-ticket-drafts.mjs
node tools/check-ticket-preview.mjs
```

La recette WordPress crée des comptes et un scénario identifiés `[RECETTE IA ...]` après une sauvegarde dans `tmp/*.backup` (hors distribution et contrôle de version). Elle charge le code du dépôt sans remplacer le plugin installé. Aucun réglage fournisseur n'est persisté et aucun appel externe n'est autorisé :

```powershell
php -d mysqli.default_port=10009 tools/check-patadesk-ai-wordpress.php --bsiotest-local 'C:\Users\vonk\Local Sites\bsiotest\app\public'
php -d mysqli.default_port=10009 -S 127.0.0.1:8793 tools/patadesk-ai-local-preview.php
```

Le port MariaDB 10009 est celui constaté dans cette installation Local ; vérifier la configuration Local s'il change. Ouvrir `http://127.0.0.1:8793`, sélectionner la tentative de recette, saisir un message et envoyer : le fournisseur de cette page est volontairement en panne pour contrôler la conservation du brouillon. Le routeur est limité au loopback et à cette tentative de test ; ne jamais l'installer dans WordPress ni l'exposer sur le réseau. Arrêter le serveur après la recette.

## Résultats et limites

Recette effectuée avec PHP 8.2 et Node 24 : suite IA avec doublures (175 contrôles, dont 117 contrôles hérités), régressions dialogues/permissions (173), pédagogie (176), évaluation (177), transitions (123), export (140), brouillons et parcours HTTP. Ces nombres se recouvrent et ne doivent pas être additionnés. La recette MariaDB vérifie le succès d'une transmission libre, le refus d'une réponse malformée, la conservation du brouillon, l'immutabilité du snapshot et l'absence de modification des anciennes tentatives et événements. L'aperçu de migration a été exécuté en lecture seule ; aucun ancien scénario du site n'a été migré.

Reproduction sur la définition v2 d'origine extraite de `HEAD` : T02, T04, E06, E07, P01, P02 et P03 atteignent tous `resolved` avec prise en charge → diagnostic → résolution et `aa` dans les cinq champs. Cette reproduction confirme l'absence d'appréciation sémantique dans l'ancien mécanisme ; les nouveaux tests séparent explicitement ce constat structurel de la correction.

Le rendu initial de la page de recette a été inspecté dans Chrome. Le contrôle navigateur a ensuite échoué avant l'exécution des clics : la recette visuelle complète des formulaires et du parcours reste à effectuer. Les tests HTTP et de brouillons ne remplacent pas cette vérification.

Avec un vrai fournisseur, vérifier encore la pertinence des questions et des réponses, la divulgation progressive des faits, la fidélité des confirmations au résultat serveur, la résistance aux injections, le traitement des informations inaccessibles et erreurs des personnages, les formulations alternatives, `aa`, la qualité des explications par critère et les temps de réponse. Les doublures prouvent les contrats logiciels, pas la qualité réelle du modèle.
