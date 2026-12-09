## 0.7.40-beta — Synchronisation de la distribution

- Sources et tests d’export SQL réunis avec les correctifs des versions distribuées.

## 0.7.39-beta — Devoirs et rendus

- Tri par nom des élèves dans la liste des rendus côté enseignant.

## 0.7.38-beta — Export MySQL/MariaDB et conservation des travaux SQL

- Export en `utf8mb4_unicode_ci` par défaut, sur les tables et les colonnes ; option explicite de comparaison sensible à la casse/aux accents (`utf8mb4_bin`).
- Détection des collisions de casse ASCII et d’espaces finaux dans les clés textuelles, avec refus avant téléchargement. Les autres équivalences Unicode restent contrôlées par le moteur cible ; les avertissements sont affichés et inclus dans le SQL.
- Conservation des tables dont le nom commence par `sqlite` sans le préfixe interne réservé `sqlite_` ; conversion correcte des textes UTF-16LE/BE vers UTF-8 ; refus des textes invalides ; précision des réels préservée sans intermédiaire `printf`.
- Validation des défauts, des identifiants et des relations `SET NULL`. Le DEFAULT ignoré d’un alias INTEGER PRIMARY KEY n’est plus exporté sur AUTO_INCREMENT.
- Traduction de LENGTH adaptée au texte (arrêt au premier NUL) et aux BLOB (octets) ; appels de fonction distingués des noms de colonnes ; refus explicite des divisions et modulos CHECK dont les règles diffèrent entre moteurs.
- Les objets temporaires et bases attachées encore présents à la fin d’une exécution sont refusés avant sauvegarde, au lieu de disparaître après un faux succès. Les objets transitoires supprimés dans le même script restent autorisés.
- Restauration, imports, création et suppression protégés contre un changement de base pendant les opérations asynchrones ; contrôle de l’appartenance d’une version à la base restaurée ; limites de script harmonisées en octets UTF-8.
- Suites de régression livrées dans `tools/`, documentation et procédure de mise à jour dans [la note de version](docs/sql-lab-validation-0.7.38.md). Les bases MariaDB déjà importées ne sont pas converties automatiquement.

## 0.7.37-beta — Avancement des stages et rapports en retard

- Bilan des rapports de recherche transmis par rapport aux semaines attendues, avec nombre de semaines sans rapport et retards cumulés accessibles depuis tous les onglets élèves.
- Après confirmation du stage : GeStage avec assurance, convention téléchargée et signatures séparées du professeur, de l’entreprise et de l’élève. L’avancement est déclaré par l’élève et visible dans son dossier enseignant.
- Tableau professeur avec étape actuelle, prochaine démarche, ratio de recherche et filtres sur les CR manquants de la semaine choisie ou les retards de toutes les semaines terminées.
- Courriel le vendredi pour les rendus de la semaine encore attendus et le lundi pour les manquants de la semaine précédente, à partir de 8 h dans le fuseau du site. Les absences sont prises en compte et chaque rappel réussi n’est envoyé qu’une fois. Les rappels sont actifs par défaut ; une désactivation explicite antérieure est conservée.

## 0.7.36-beta — Recherche immédiate et confirmation simplifiée

- La première ouverture du suivi démarre automatiquement une période de recherche.
- L’élève indique uniquement la date dans **J’ai trouvé mon stage**, puis renseigne les dates et jours en entreprise sur l’écran suivant.
- Le calendrier conserve les périodes déjà renseignées et les comptes rendus historiques.

## 0.7.35-beta — Parcours de stage par étapes

- La page élève ouvre l’étape déterminée par le calendrier, de la recherche au bilan de fin de stage. Le menu de choix du type de CR est supprimé.
- Après confirmation, l’accueil présente les dates prévues. Pendant la période en entreprise, les CRA restent accessibles même les jours de repos ou d’absence.
- L’historique donne accès aux CR de recherche, aux CRA, au carnet de candidatures et aux compléments demandés par l’enseignant.

## 0.7.34-beta — Revue hebdomadaire des stages

- Relecture des CR de la semaine en un seul écran, remarques par CR, retour global et signalement des semaines modifiées.
- Calendrier individuel, carnet des candidatures, demandes de contact et bilan de compétences imprimable avec les captures choisies.
- Rappel des rendus attendus après prise en compte des dates et absences. Le rappel par courriel est activable dans le suivi enseignant.

## 0.7.33-beta — Suivi des stages

- Les élèves renseignent leurs démarches de recherche chaque semaine et leur activité en entreprise chaque jour, avec technologies et captures d’écran.
- Les enseignants consultent les comptes rendus et les périodes sans rendu depuis le menu **Suivi des stages**.

## 0.7.32-beta — Date limite de rendu

- L’enseignant peut fixer une date de rendu et, s’il le souhaite, une heure. Une date seule donne aux élèves jusqu’à 23 h 59 dans le fuseau du site.
- Le dépôt et le remplacement restent possibles après l’échéance. Les élèves et l’enseignant voient la mention **En retard** sur chaque fichier reçu après la minute choisie.

## 0.7.31-beta — Consignes jointes et archivage des devoirs

- Dans **Devoirs et rendus**, l’enseignant peut joindre un document aux consignes, le remplacer ou le retirer.
- **Archiver le devoir** le retire des travaux à rendre et ferme les dépôts. Chaque élève peut toujours télécharger son propre rendu dans **Mes dépôts**. Le remplacement et la suppression sont bloqués.
- **Rouvrir le devoir** rétablit les dépôts pour les élèves affectés. Les rendus et les corrections sont conservés.

## 0.7.30-beta — Sous-groupes de classe dans SQL Lab

- Réutilisation des sous-groupes de Travaux et rendus pour distribuer les séances et filtrer les exports collectifs.
- Appartenance à la classe vérifiée ; sous-groupes supprimés refusés ; travaux existants conservés.

## 0.7.29-beta — Export collectif SQL Lab

- Export complet par séance et groupe : SQLite, scripts, historique et bilan des inscrits, y compris sans rendu.
- Droits enseignant, CSRF, noms de fichiers numériques, limites et nettoyage des temporaires privés.

# Changelog — OuInPo Suite

Toutes les modifications notables de OuInPo Suite sont documentées dans ce fichier.

## [0.7.28-beta] - 2026-11-10

- SQL Lab : confirmations par instruction dans les résultats, y compris pour les requêtes sans tableau. Comptages SQLite des insertions, modifications et suppressions avec table cible ; résultat zéro explicite, gestion des CTE, UPSERT, REPLACE et transactions annulées.
- Les écritures RETURNING sont terminées avant calcul du compteur, même au-delà de la limite d’affichage. Un lancement en erreur conserve son comportement atomique et n’affiche pas de faux succès intermédiaire.

## [0.7.27-beta] - 2026-11-10

- SQL Lab : export MySQL complet depuis la base ouverte, avec structure, données, clés, index et contraintes compatibles. Import cible MySQL 8.0.16+ / MariaDB 10.4+ dans une base vide ; refus explicite des objets non convertibles, sans modification du travail SQLite.
- Nouveau bouton distinct de l’export du texte de l’éditeur, contrôle de distribution du convertisseur et recettes moteur, import réel et navigateur dédiées.

## [0.7.26-beta] - 2026-11-09

- SQL Lab : propriétaires affichés par prénom et initiale du nom dans le sélecteur, le message d’ouverture et la liste des travaux ; repli pour profils incomplets, sans adresse e-mail. Les droits et identifiants internes restent inchangés.

## [0.7.25-beta] - 2026-11-08

- SQL Lab : tables et structures en une, deux ou trois colonnes selon la largeur du panneau. Chaque nom et sa définition restent dans un même bloc ; résultats toujours au-dessus sur toute la largeur.

## [0.7.24-beta] - 2026-11-08

- SQL Lab : gestion des séances en tête du back-office, modification du nom, du modèle et des destinataires, annulation et suppression contrôlée.
- Choix explicite de la base initiale : base enregistrée, fichier SQLite, base ouverte ou base vide ; téléchargement du modèle.
- Liste des travaux par séance : consultation, téléchargement et suppression individuelle avec ses versions.
- Suppression des séances et bases sources bloquée tant que des travaux y sont liés ; conservation des origines lors du remplacement du modèle, sans écraser les copies existantes.
- Migration additive, révisions contre les écrasements concurrents et verrou commun pour distributions/suppressions ; tests WordPress et navigateur dédiés.
## [0.7.23-beta] - 2026-11-08

- SQL Lab : les suggestions de noms simples insèrent METIERS ou METIERS.code sans guillemets automatiques. Citation conservée pour les mots-clés SQLite, noms particuliers ou guillemets explicitement commencés.
- La liste se ferme après validation d’une suggestion, pour que Tab/Entrée ne réinsère pas indéfiniment le même nom.
- Tests d’une jointure construite avec les suggestions, en SQLite WASM et dans Chrome ; mise à jour de l’aide sur la position des colonnes et tables.

## [0.7.22-beta] - 2026-11-08

- SQL Lab : convention pédagogique sur les nouveaux noms et renommages des tables/champs, vérifiée sur le schéma réellement produit par SQLite. Tables en majuscules, champs en minuscules, aucun accent dans les identifiants ; valeurs textuelles inchangées.
- Contrôle des nouvelles importations et des modèles distribués ; bases déjà enregistrées accessibles avec avertissement, sans renommage ni perte de données automatique.
- Suggestions des noms de tables/vues et champs dès deux caractères, champs de la table après NOMTABLE., liste filtrée et actualisée depuis le schéma. Choix au clavier ou à la souris, identifiants insérés entre guillemets SQL, pas de suggestions dans les chaînes/commentaires.

## [0.7.21-beta] - 2026-11-08

- SQL Lab : erreurs affichées directement sous l’éditeur avec le message du moteur, son code SQLite réel lorsqu’il existe, le numéro de l’instruction exécutée et un repère de début de ligne. Bouton d’accès à cette ligne, y compris pour une sélection de texte.
- Gouttière de numéros de ligne synchronisée avec la saisie, l’import, la réouverture et le défilement ; exécution inchangée du SQL original.
- Résultats des requêtes puis Tables et structures sur toute la largeur. Zone réservée au libellé du terminal BSIO dans les définitions SQL, sans chevauchement ni libellé parasite dans les numéros de ligne.
- Les anciens résultats sont retirés après une exécution en erreur ; le dernier état valide de la base est conservé. Aucun numéro de caractère fautif ni code SQLite n’est inventé pour les erreurs applicatives.

## [0.7.20-beta] - 2026-11-08

- SQL Lab : la sélection d’une base ou séance lance son ouverture et garde la liste synchronisée avec la base effectivement ouverte. Le bouton Ouvrir reste disponible pour recharger.
- Création directe d’une séance vide sans base ouverte ; indication de la base initiale et messages d’attente/erreur/succès au niveau du formulaire enseignant.
- Retours explicites pour sauvegarde sans changement, arrêt sans calcul, restauration sans version et actions sans base. Confirmation d’enregistrement après actualisation de l’historique, blocage des doubles clics et conservation de l’état en cas d’erreur.
- Boutons indépendants des formulaires WordPress environnants ; gestion des réponses HTTP illisibles et des URL REST avec paramètres. Reprise du moteur après arrêt, délai dépassé ou erreur de chargement.
- Recette complète des actions : création, sélection, import/export, exécution et sélection SQL, consultation des tables, sauvegardes, reprise, erreurs, interruption, restauration et suppression.

## [0.7.19-beta] - 2026-11-08

- SQL Lab : sélection des destinataires par classes/groupes de la suite, classes des profils et élèves par nom, avec recherche et compteur de destinataires uniques ; suppression de la saisie manuelle d’identifiants dans l’interface.
- Réutilisation des mêmes inscriptions et libellés de noms que les devoirs, sans dépendance à l’activation du module Dépôts ; vérification serveur des élèves autorisés, dédoublonnage et refus des sélections vides/invalides.
- Destinataires figés à la création, conservation des séances existantes et compatibilité de l’ancien format d’API. Tests REST et parcours Chrome actualisés.

## [0.7.18-beta] - 2026-11-08

- SQL Lab : habillage BSIO lorsque ce thème est sélectionné dans la suite (papier, boutons verts, éditeur terminal), y compris pour le tableau de bord enseignant.
- Interface structurée en zones bases/fichiers, éditeur, tables et résultats ; disposition adaptative pour les petits écrans, actions secondaires et suppression distinguées.
- Styles limités au laboratoire ; versionnement des ressources par le gestionnaire de la suite pour renouveler leur cache après mise à jour. Le mode neutre conserve son habillage propre.

## [0.7.17-beta] - 2026-11-08

- Ajout du module optionnel SQL Lab au registre et aux réglages de la suite, avec son sous-menu enseignant et son shortcode [ouinpo_sql_lab].
- SQLite WASM embarqué, bases personnelles, sauvegardes par compte, scripts, import/export et historique ; distribution de séances et restauration individuelle.
- Droits dédiés intégrés aux rôles OuInPo existants ; création du schéma à l’activation du module, y compris lors d’une mise à jour sans réactivation de la suite.
- Moteur et licence inclus dans le paquet de distribution ; documentation et tests locaux dans tools/check-sql-*.

## [0.7.16-beta] - 2026-09-29

- SegFault dans PataDesk : consignes de tutorat renforcées (repère de méthode et question ouverte, sans réponse à recopier ni solution technique). Exclusion des documents RAG et des anciennes réponses de l’assistant pour limiter la restitution de solutions.

## [0.7.15-beta] - 2026-09-29

- SegFault : la chatbox reçoit automatiquement le scénario et le ticket PataDesk ouverts en complément de la page courante. Contexte reconstruit côté serveur selon les droits, limité aux informations élève et aux dernières traces enregistrées ; respect de la désactivation des indices.

## [0.7.14-beta] - 2026-09-29

- PataDesk : avertissement détaillant les éléments manquants pour terminer un exercice ; téléchargement du bilan réservé aux scénarios terminés, y compris côté serveur.

## [0.7.13-beta] - 2026-09-29

- PataDesk : import de plusieurs scénarios JSON en brouillons ; sélection multiple pour publier et affecter à des classes, sous-groupes ou élèves, avec bilan des erreurs et reprise des traitements partiels.

## [0.7.12-beta] - 2026-09-29

### Modifié

- PataDesk : retour aux dialogues scriptés. Questions, transmissions, réponses différées et confirmations fonctionnent sans fournisseur IA ; les élèves rédigent leurs messages.
- Interface : file de tickets et panneaux Conversation, Échanges et actions, Ressources, Notes, Mon travail et Historique ; matrice et engagements consultables à la demande.
- Qualification : menus liés catégorie/sous-catégorie, retrait du champ courant de service informatique et affectation Non attribué / Vous. Les transmissions scriptées restent identifiées et protégées pendant l’attente.

### Ajouté

- Banque de 23 scénarios ciblés et globaux, alignés sur les supports SPOPI et la progression S1-02 à S1-15, avec catalogue des sources et des supports pratiques requis.
- Fin de parcours « travail documenté » pour les activités sans résolution imposée.
- Correction IA contextualisée du bilan : raisonnement, preuves, orthographe, syntaxe, clarté et adaptation au destinataire. Les citations rédactionnelles doivent provenir des écrits élèves.

### Corrigé

- Conservation des brouillons, des anciennes valeurs et des historiques ; exclusion des échanges antérieurs à la dernière remise à zéro dans la correction courante.
- Les bilans restent téléchargeables quand la correction IA est indisponible. Aucun jugement favorable ne remplace une correction invalide.

### Compatibilité et validation

- Les anciennes tentatives ne sont pas migrées automatiquement. Une ancienne copie IA sans réponse scriptée nécessite une nouvelle tentative sur un scénario v4 ; ses traces restent conservées.
- Contrôles automatisés du moteur, des dialogues, de la correction, des remises et des brouillons, ainsi que parcours HTTP isolé. La recette visuelle complète et la pertinence d’un fournisseur IA réel restent à vérifier.

## [0.7.11-beta] - 2026-09-21

### Corrigé

- Niveaux : le compteur et le message de suppression ne comptent plus deux fois un exercice présent à la fois dans le champ historique et dans les associations de niveaux.
- Exercices : l’édition et l’import CSV synchronisent désormais le niveau historique avec les associations de niveaux enregistrées, y compris lorsqu’aucun niveau n’est sélectionné. Un déplacement ne laisse plus d’ancien rattachement bloquant la suppression du niveau quitté.

## [0.7.10-beta] - 2026-09-21

### Ajouté

- Espace « Traiter le ticket » réunissant actions, tests et conversation, avec boutons Ressources, Notes et Historique et repère de progression indicatif.

- Dialogues IA facultatifs avec demandeur et spécialistes : contextes séparés définis par le professeur, historique et export, quotas et absence de validation automatique des actions. Modèle JSON adapté au parcours complet avec création de fiche et interlocuteurs IA.

- Mode facultatif de création d'un ticket à partir d'un message utilisateur brut : fiche rédigée par l'élève, questions préparées, historique des versions et bilan enrichi. Le mode ticket préparé reste inchangé par défaut.
- Remise à zéro d'un seul ticket avec confirmation, conservation de l'historique et des autres tickets.
- Avertissement dans le guide élève : utiliser PataDesk dans un seul onglet du navigateur.

### Corrigé

- Ergonomie PC : confirmations proches des formulaires, état des brouillons PataDesk visible au défilement, suppression des indicateurs Flashcards répétés, grilles du suivi enseignant adaptées à la largeur disponible et message explicite sans données.
- Projects : choix des livrables synchronisé dans les formulaires voisins sans perdre les saisies ; tableaux plus lisibles et types/statuts des livrables en français.
- Navigation d'administration : noms accessibles des niveaux de navigation, repère de page courante et focus clavier visible.
- RechText : commandes désactivées aux bornes, arrêt immédiat de la lecture automatique à la fin et apparence distincte des boutons indisponibles.

- Lot ergonomie PC 1 : brouillons PataDesk sauvegardés sur le serveur, état de sauvegarde, protection contre les conflits entre fenêtres et contrôle des brouillons avant remise (migration du schéma PataDesk vers 3).
- Projects : journal, livrables et traces actualisés sans rechargement de page ; conservation des autres formulaires, verrouillage pendant la requête et nouvelle tentative de lecture si seul le rafraîchissement échoue.
- Flashcards : verrouillage des commandes pendant la notation, retour du focus et distinction entre notation enregistrée et échec du rafraîchissement des indicateurs.
- Conservation en mémoire des brouillons PataDesk lors de la navigation entre onglets et tickets (qualification, notes, messages, résolution et code).
- Bouton de restauration de l'extrait initial dans la console de correction, à enregistrer pour valider et relancer les tests.

## [0.7.9-beta] - 2026-09-16

### Ajouté

- Téléchargement d'un bilan Markdown des tentatives, incluant les traces et le code de l'élève, sans les corrections privées du professeur.

- Suppression des tentatives d'un élève précis (archives et traces comprises), avec conservation de ses affectations et du travail des autres élèves.
- Numérotation affichée des tentatives et bilans remise à 1 après nettoyage global, sans réutiliser les identifiants techniques.

- Parcours pédagogique PataDesk : nature de demande distincte de la catégorie, qualification argumentée exigible en mode guidé, validation simulée du demandeur avec réouverture et critère de fin à la résolution ou à la clôture.
- Bilan enrichi avec décision de clôture, contrôles automatiques et appréciation IA distincte des réponses libres ; nouveaux scénarios de démonstration et d'import, compatibilité des anciennes tentatives conservée.

- Nettoyage global des tentatives PataDesk depuis l'administration : suppression définitive des essais et de leurs traces, avec conservation des scénarios et affectations.

- Qualification PataDesk : menus déroulants pour l'impact, l'urgence et la priorité, avec repères pédagogiques et conservation des anciennes valeurs personnalisées.

- Conseils pédagogiques SegFault dans le bilan Markdown PataDesk : priorisation des tickets, diagnostic progressif, communication et validation, fondés sur les traces de l'élève. Bilan disponible même sans IA.

### Corrigé

- Validation des transitions de retour des échanges dès l'import/enregistrement ; message explicite pour les anciennes tentatives dont une réponse cible un état non autorisé.

- Conseils SegFault PataDesk contextualisés avec les actions accessibles, les ressources révélées et les limites de la simulation, pour éviter les recommandations d'intervention réelle hors scénario.

- Bilan PataDesk : les anciennes pages utilisant le téléchargement GET reçoivent désormais aussi la section de conseils SegFault.

## [0.7.8-beta] - 2026-09-16

### Corrigé

- Affichage des élèves au format « Nom Prénom » dans les listes du plugin, avec conservation du nom d’affichage si le profil ne renseigne ni nom ni prénom.

- Tri alphabétique des listes et sélecteurs d’élèves sur « Nom Prénom », appliqué avant la pagination.

## [0.7.7-beta] - 2026-09-15

### Ajouté

- Module optionnel PataDesk (`ticket_simulator`), désactivé par défaut, pour la simulation de tickets informatiques en BTS SIO.
- Éditeur de scénarios, ressources pédagogiques, actions, tests simulés et réponses conditionnelles, avec import/export JSON.
- Affectations aux étudiants, classes et sous-groupes existants ; tentatives indépendantes avec historique, notes, échanges spécialistes et résolution documentée.
- Observation professeur, archivage, réinitialisation conservant les traces et scénario de démonstration de Madame Boulier.
- Shortcode `[ouinpo_ticket_simulator]` et guide `docs/ticket-simulator.md`.
- Console de correction des extraits pédagogiques, copies par tentative, historique des modifications et tests comparant le code enregistré à la correction privée du professeur.
- Modèle JSON d'import documenté, guide étudiant dépliable et suppression définitive des scénarios avec leurs affectations et tentatives, après confirmation.
### Validation

- 123 contrôles PHP isolés, incluant la suppression en cascade et le modèle JSON, et parcours de démonstration complet par HTTP avec édition de code.
- Vérifications de syntaxe PHP/JavaScript et contrôles de régression existants.
- Recette WordPress/MySQL et vérification visuelle responsive restant à effectuer.

## [0.7.6-beta] - 2026-09-14

### Ajoute

- Groupes facultatifs au sein des classes, avec affectation des eleves.
- Partage des ressources avec une classe entiere ou certains groupes, y compris pour le telechargement protege.

### Corrige

- Affichage des ressources rattachees a une section personnalisee, avec une seule section retenue par ressource.
- Filtrage des capacites des depots pour ignorer les contextes editeur qui ne sont pas des identifiants de publication.

### Validation

- Verification de syntaxe PHP, tests des acces aux groupes et controles des optimisations.
- Validation de l'interface sur WordPress restant a effectuer.

## [0.7.5-beta] - 2026-06-18

### Ajoute

- Centre d entrainement NSI autonome pour utilisateurs `ouinpo_learner` non rattaches a une classe.
- Shortcodes `[ouinpo_training_home]`, `[ouinpo_learner_dashboard]` et `[ouinpo_learner_badges]`.
- Routes REST `/training` pour lister, demarrer et suivre des parcours publics.
- Badges de parcours avec `source = path`, rattaches aux parcours existants.

### Modifie

- Reutilisation stricte du moteur de parcours existant `ouin_sf_paths`, `ouin_sf_path_items`, `ouin_sf_path_targets` et `PathsService`.
- Ajout de `path_scope` et de `ouinpo_path_badges` pour distinguer les parcours classe, mixtes et autonomes.
- Exclusion des apprenants autonomes des classes, tableaux professeurs, exports, statistiques, clotures scolaires et conversion alumni.
- Documentation des pages et roles du centre d entrainement autonome.

### Corrige

- Respect du kill switch `ouinpo_training_public_paths_enabled` lors du demarrage direct d un parcours public.
- Conservation des parcours autonomes lors des purges annuelles et clotures scolaires.
- Filtrage des eleves rostered sans role WP eleve, en excluant strictement `ouinpo_learner`.
- Purge annuelle des parcours de classe `teacher_assigned` ou `mixed` avec `year_id` nul.
- Correction des garde-fous review sur les cibles utilisateur pour eviter toute pollution des cibles classe/groupe.

### Validation

- Tests LocalWP sur `ouinpo-test` et installation fraiche `vierge`.
- `php -l`, `php tools/verify-packs.php`, `php tools/verify-optimizations.php` et `git diff --check`.

## [0.7.4-beta] - 2026-06-16

### Ajoute

- Mode Centre d entrainement NSI avec role `ouinpo_learner`, parcours publics/autonomes, inscription personnelle, progression personnelle et badges lies aux parcours existants.
- Socle de cloture annuelle non destructive avec cycles pedagogiques, transitions de niveaux, cohortes, politiques de conservation et journalisation des runs/items.
- Ecrans admin `Cycles pedagogiques` et `Cloture annuelle` avec simulation, confirmation explicite et execution non destructive.
- Role `ouinpo_alumni` et capacites `ouinpo_practice_exercises`, `ouinpo_track_learning_data`, `ouinpo_view_own_learning_data`, `ouinpo_portfolio_view_own_archive`, `ouinpo_portfolio_export_own`.
- Politique centrale `LearningDataPolicy` pour empecher le stockage de suivi pedagogique actif pour les alumni.
- Extension Projects pour reporter, archiver en lecture seule ou figer les projets portfolio sans suppression automatique.
- Documentation `docs/year-closure-cycles.md`.

### Migrations

- Migration Exercices `2.8.0`.
- Ajout des tables `ouinpo_cycles`, `ouinpo_level_transitions`, `ouinpo_cycle_cohorts`, `ouinpo_cycle_members`, `ouinpo_cycle_data_policies`, `ouinpo_year_closure_runs` et `ouinpo_year_closure_items`.
- Ajout de `path_scope` sur `ouin_sf_paths` et de la table `ouinpo_path_badges` pour relier un parcours existant a un badge.
- Ajout de colonnes idempotentes sur niveaux, annees scolaires, classes et tables Projects.

### Fixed

- Fixed Exercises schema migrations for assessment tables.
- Replaced fragile `dbDelta()` handling for `assessment_results` and `assessment_attendance`.
- Added controlled schema repair for partial migrations.
- Prevented Exercises DB version advancement after critical migration errors.
- Normalized Exercises `dbDelta()` calls to avoid invalid empty index `ALTER` statements.

### Validation

- Tested ZIP install on LocalWP `ouinpo-test`.
- Tested fresh install with non-standard database prefix `ouf_`.
- Validated idempotence and partial schema repair.

### Limites

- Aucune purge RGPD effective dans cette branche.
- Les suppressions RGPD sont journalisees comme `planned`.

## [0.7.3-beta] - 2026-06-14

### Ameliorations

- Decoupage des CSS thematiques OuInPo et BSIO en couches foundation/content/components/legacy et modules dedies.
- Ajout d'un CSS dedie aux sujets ecrits.
- Ajout d'un diagnostic CSS theme dans l'administration et via outil CLI.
- Amelioration de la stabilite du scroll sur les filtres et actions front.
- Nettoyage prudent de doublons CSS strictement identiques.

### Technique

- Conservation des handles CSS historiques.
- Ajout de verifications pour les CSS thematiques et le scroll restore.
- Aucun changement volontaire du rendu visuel.

## [0.7.2-beta] - 2026-06-12

- Release intermediaire de refactoring/stabilisation interne Projects, sans nouvelle fonctionnalite majeure visible.
- Extraction de la logique des colonnes Kanban Projects dans `ProjectColumnService`, avec conservation des facades publiques dans `Repository`.
- Extraction de la logique des liens de competences Projects dans `ProjectCompetencyService`, avec conservation de `cleanCompetencyObjectType()` et des facades `Repository`.
- Aucun changement de route REST, permission, shortcode, CSS/JS ou structure SQL.
- Renforcement des garde-fous `tools/verify-optimizations.php` pour couvrir les services colonnes/competences, les fallbacks, les jointures optionnelles et les facades `Repository`.

## [0.7.1-beta] - 2026-06-12

- Release intermediaire de stabilisation/refactoring, sans nouvelle refonte fonctionnelle majeure.
- Optimisation du chemin normal de chargement: migrations Projects lourdes evitees quand la version installee est deja a jour, cache de lecture `ModuleSettings`, allowlist des modules activables et cache de version des assets.
- Optimisations SQL Projects: suppression du N+1 sur les checklists du Kanban et agregats dedies pour la synthese `getProjectSummary()`.
- Mutualisation technique: parseur JSON IA commun et validateur d'upload prive commun pour les fichiers sensibles.
- Decoupage maintenabilite Projects en services: board, statistiques, permissions, livrables, evidence, journal, checklists, membres et taches.
- Renforcement des garde-fous qualite avec `tools/verify-optimizations.php`, couvrant les optimisations, services Projects, fichiers prives, permissions et coherence taches/colonnes.
- Ajout de la checklist de smoke test manuel `docs/smoke-test-0.7.1.md` pour validation WordPress locale et preproduction avant diffusion.

## [0.7.0-beta] - 2026-06-11

- Ajout du module optionnel Projects / SPOPI Projects.
- Ajout du suivi de projets, Kanban, journal, livrables, exports et fichiers privés.
- Ajout des assistants IA Projects encadrés et opt-in.
- Ajout des annales écrites / sujets écrits.
- Ajout de l’import PDF et du flux OCR Albert optionnel.
- Ajout des shortcodes et routes REST des sujets écrits.
- Ajout du suivi de progression élève par question.
- Ajout de l’aide IA contextualisée pour les sujets écrits.
- Durcissement des accès fichiers écrits : route contrôlée, URL OCR temporaire signée, pas de fallback durable.
- Retrait du dossier local `CSS_additionnels/` du dépôt partageable.

## [0.6.5-beta] - 2026-06-10

- Sujets ecrits : contexte IA enrichi avec les reponses precedentes du meme exercice, les extraits de cours/RAG filtres, le contexte pedagogique anonymise et les competences BO.
- Evaluation IA question par question : gestion explicite des erreurs heritees via `inherited_issue_note`, garde-fou programme, consignes de verdict plus stables et sauvegarde complete avant analyse.
- Ajout du compteur d'essais IA par question ecrite, affiche cote eleve, pris en compte dans le rapport et remis a zero avec la reinitialisation du sujet.
- Migration Exercices `2.7.2` : ajout de `attempt_count` et `last_attempt_at` sur `written_question_status`.
- Journalisation debug du contexte IA des sujets ecrits : nombre de reponses precedentes, sources RAG retenues, taille des contextes et garde-fou programme.

## [0.6.4-beta] - 2026-06-06

- Lot 5.1 Projects : stabilisation securite/runtime de l'assistant IA eleve Projects.
- Migration Projects IA eleve rendue idempotente meme si la version installee est deja a jour, et diagnostic Suite enrichi avec l'etat/quota IA eleve Projects.
- Version plugin mise a jour en `0.6.4-beta` et migration idempotente des options `ouinpo_projects_student_ai_enabled`, `ouinpo_ai_projects_student_per_minute`, `ouinpo_ai_projects_student_per_day` et `ouinpo_ai_projects_student_max_tokens`.
- Refus explicite des projets archives, de l'IA globale/projet desactivee, des non membres, des nonces invalides et des payloads eleves vides avant tout appel fournisseur ou consommation de quota.
- Validation JSON eleve renforcee avec bornes `MAX_STUDENT_AI_QUESTIONS`, `MAX_STUDENT_AI_TEXT_LENGTH`, `MAX_STUDENT_AI_WARNINGS` et `MAX_STUDENT_CONTEXT_ITEMS`.
- Nettoyage des entrees eleves, schemas stricts pour questions, synthese et brouillon portfolio, et copie front robuste avec fallback sans Clipboard API.
- Documentation de la recette de test lot 5.1, des logs minimaux et du rappel : `Cette aide ne remplace pas ton propre bilan.`
- Hotfix revue Projects : refus admin 403 pour `project_id` non gere, menu Projects coherent avec les capacites de gestion, avertissement si la protection locale des fichiers de traces ne peut pas etre confirmee, rollback des uploads en echec et suppression des attachments prives lors de la suppression d'une trace.

## [0.6.3-beta] - 2026-06-06

- Lot 4 Projects : ajout de l'assistant IA enseignant "Assistant pataprojectif" en brouillon/previsualisation.
- Ajout des capacites `ouinpo_projects_ai_use` et `ouinpo_projects_ai_apply`, reservees aux enseignants et administrateurs.
- Ajout des routes REST IA Projects pour proposer des taches, livrables, competences, analyser les risques, aider le portfolio et produire une synthese enseignant.
- Reutilisation des reglages IA centraux, de l'usage `pedagogical_suggestions` et des quotas enseignants existants.
- Application serveur uniquement apres selection et confirmation enseignant, avec verification des identifiants, de l'appartenance au projet et dedoublonnage.
- Journalisation IA synthetique sans prompt complet ni reponse complete.
- Lot 4.1 Projects : durcissement runtime IA, validation stricte du JSON, refus des objets hors schema ou hors projet, messages d'erreur propres et boutons IA verrouilles pendant les appels.
- Documentation du quota IA Projects : reutilisation des quotas enseignants, consommation seulement sur appel fournisseur, aucune consommation lors de l'application ou des erreurs de permission.
- Lot 5 Projects : ajout d'un assistant IA eleve strictement lecture seule pour preparer questions de recul, synthese personnelle et brouillon portfolio.
- Ajout de l'option globale `ouinpo_projects_student_ai_enabled`, du drapeau projet `student_ai_enabled`, de la capacite `ouinpo_projects_ai_student_use`, de quotas dedies et du shortcode `[ouinpo_project_student_ai]`.
- Ajout des routes REST `POST /projects/{id}/student-ai/reflection-questions`, `personal-summary` et `portfolio-draft`, reservees aux membres actuels du projet avec nonce REST.
- Contexte IA eleve minimise et anonymise : pas de noms d'autres membres, emails, chemins prives, URLs de telechargement, contenu de fichiers, prompts complets ni reponses completes dans les logs.
- L'IA eleve ne peut pas creer, modifier, supprimer ni appliquer tache, livrable, competence ou trace ; aucun acces anonyme et aucun build ni modification du dossier `dist/`.

## [0.6.2-beta] - 2026-06-06

- Extension du module SPOPI Projects avec livrables, traces/preuves et fiche projet HTML imprimable.
- Ajout des tables `ouinpo_project_deliverables`, `ouinpo_project_evidence` et `ouinpo_project_competency_links`.
- Ajout des liens entre projets/taches/livrables et le referentiel existant `ouin_exo_competencies`.
- Ajout des shortcodes `[ouinpo_project_deliverables]`, `[ouinpo_project_evidence]` et `[ouinpo_project_sheet]`.
- Enrichissement de la vue enseignant avec avancement taches/livrables, derniere trace et alertes simples.
- Extension REST `ouinpo-projects/v1` pour livrables, traces et liens competences.
- Durcissement lot 2.1 des acces indirects REST, des actions Kanban en lecture seule et des validations de livrables.
- Lot 3 Projects : upload securise de fichiers de traces, fiche portfolio enrichie, fiche situation BTS SIO, exports HTML/Markdown et CSS d'impression.
- Stabilisation lot 3.1 des uploads Projects : refus `.env`, verrouillage de `attachment_id` au chemin upload, robustesse copie Markdown et URLs longues.
- Lot 3.2 Projects : stockage prive des nouveaux fichiers de traces sous `uploads/ouinpo/projects/` et telechargement protege par nonce REST et droits projet.
- Aucun appel IA, export PDF, badge projet, integration depot Git ni notification dans ce lot.

## [0.6.1-beta] - 2026-06-06

- Ajout du module optionnel SPOPI Projects pour le suivi pedagogique de projets BTS SIO.
- Ajout des tables projets, membres, colonnes Kanban, taches, commentaires, checklist et journal de bord.
- Ajout des capacites `ouinpo_projects_*` pour administrateurs, enseignants et eleves.
- Ajout des routes REST securisees `ouinpo-projects/v1`.
- Ajout des shortcodes `[ouinpo_my_projects]`, `[ouinpo_project_kanban]`, `[ouinpo_project_journal]` et `[ouinpo_teacher_projects]`.
- Ajout d'une interface admin simple pour creer les projets et gerer les membres.
- Stabilisation des permissions de taches, du payload REST front et des index de migration.
- Aucun appel IA dans ce lot.

## [0.6.0-beta] - 2026-05-23

- Ajout des workflows IA admin pour generer des exercices, composer des devoirs et assister la correction.
- Ajout de la correction IA a partir de scans/OCR et de fichiers numeriques eleves.
- Ajout de la gestion admin des fichiers de sujets pratiques.
- Durcissement des acces publics SegFault, exercices et fichiers pratiques.
- Ajout de tables et colonnes de correction via migration Exercises 2.6.9.

## [0.5.2-beta] - 2026-05-17

- Importeur de packs v2 avec prevalidation, erreurs bloquantes, warnings et transaction best-effort.
- Packs distribues nettoyes.
- Pack demo minimal rendu autonome.

## [0.5.1-beta] - 2026-05-16

### Gate

- Conservation et consolidation des modifications Gate configurables.
- Validation IA Gate optionnelle via l'usage dedie `gate_validation`.
- Cooldown serveur anti-spam et fallback exact normalise.
- Migration douce depuis le corpus historique sans ecraser une configuration existante ni supprimer les progressions.
- Niveaux Gate alignes sur les niveaux admin dynamiques quand ils existent.
Version beta technique partageable pour test encadre, non stable pour diffusion large.

### Securite et distribution

- Ajout de `SECURITY.md` avec consignes beta, cles API, donnees eleves et signalement.
- Ajout d'une CI GitHub Actions minimale : fichiers interdits, syntaxe PHP, JSON des packs et motifs de secrets.
- Ajout de `scripts/test-dist.ps1` pour verifier localement le zip genere.
- Verification et durcissement du packaging de distribution.
- Documentation courte pour demarrage, mise a jour, acces publics/prives, roles/droits, donnees personnelles/IA et limites du plugin.
- Clarification des packs pedagogiques distribues et des packs de test exclus du zip.
- Nettoyage des branches distantes obsoletes `droits-capacites-ouinpo` et `niveaux-admin-dynamiques`.
- Documentation beta completee : parcours de demarrage, prudence sur les donnees eleves, cles API, exports SQL, acces publics et verification des roles.

## [0.5.0] - 2026-05-14

### Securite et distribution

- Nettoyage de la version de distribution et corrections de packaging.
- Durcissement des capacites eleves : retrait de `upload_files` pour les roles `eleve` et `ouinpo_student`, remplace par des capacites OuInPo dediees aux depots.
- Reglages IA rendus configurables depuis l'administration : activation globale/publique, usages, fournisseurs, URL, cle API, modeles, quotas, parametres de generation, personas et consignes systeme.
- Durcissement des reglages SegFault/RAG via `register_setting` et callbacks de sanitation adaptes.
- Reglages d'administration pour les acces REST anonymes aux exercices, indices, solutions, sujets pratiques et fichiers associes.
- Encadrement des logs IA/RAG : logs synthetiques uniquement si `WP_DEBUG` et l'option de debug IA/RAG sont actifs.
- Documentation des dependances systeme optionnelles, des routes publiques et des consequences des reglages anonymes.
- Documentation des assets, licences et elements remplacables par les enseignants.
- Gate : ajout d'une configuration admin versionnee des enigmes, migration douce depuis le corpus historique, validation IA/fallback exact configurables et cooldown serveur anti-spam.
- Gate : progression adaptee aux identifiants stables d'enigmes, sans reinitialiser les progressions existantes ni supprimer la signature/certificat.

## [0.4.0] — 2026-05-01

### Ajouté

- Ajout d’une page d’administration unifiée `OuInPo Suite`.
- Réorganisation du menu admin autour des usages enseignants :
  - Tableau de bord ;
  - Contenus ;
  - Révisions ;
  - Évaluations ;
  - Classes & élèves ;
  - Référentiel BO ;
  - IA & parcours ;
  - Réglages.
- Ajout d’un système de modules activables / désactivables.
- Ajout d’un onglet `Réglages → Modules`.
- Ajout d’un diagnostic de diffusion.
- Ajout d’un importeur de packs pédagogiques JSON.
- Import des compétences BO depuis JSON.
- Import des exercices depuis JSON.
- Import des liens exercices ↔ compétences.
- Import des liens exercices ↔ niveaux.
- Import des indices, solutions et métadonnées bac.
- Import des flashcards depuis JSON.
- Import des liens flashcards ↔ compétences.
- Import des sujets pratiques depuis JSON.
- Import des appels de sujets pratiques.
- Import des fichiers associés aux sujets pratiques.
- Ajout du dossier `packs/`.
- Ajout de la documentation des packs pédagogiques.
- Ajout d’une licence dédiée aux contenus pédagogiques.

### Modifié

- Le module Exercices est considéré comme socle de la suite et reste toujours chargé.
- Le menu admin masque les anciens sous-menus techniques au profit de hubs pédagogiques.
- Les liens de l’interface admin tiennent compte des modules désactivés.
- Les routes REST front sont compatibles avec les installations utilisant `index.php?rest_route=...`.
- L’import pédagogique est idempotent : un même pack peut être importé plusieurs fois sans créer de doublons.
- Les packs pédagogiques utilisent des slugs stables plutôt que des identifiants numériques.

### Corrigé

- Correction de l’affichage des exercices importés côté front.
- Correction de la génération des liens REST dans le JavaScript public.
- Correction du rattachement des exercices importés à leur niveau scolaire.
- Correction de l’import des flashcards après erreur d’appel de méthode.
- Correction de liens orphelins dans l’administration lorsque certains modules sont désactivés.
- Harmonisation des namespaces du module Exercices.
- Correction de plusieurs incohérences de schéma entre installation vierge et installation existante.

### Sécurité et diffusion

- Les clés API ne sont pas incluses dans les packs.
- Les données élèves ne sont pas incluses dans les packs.
- Les dumps SQL et exports WordPress ne sont pas destinés à la distribution.
- Les contenus pédagogiques redistribuables sont documentés séparément dans `CONTENT-LICENSE.md`.
- Les ressources officielles ou tierces doivent être vérifiées avant redistribution.

## [0.3.1] — version interne

### Modifié

- Consolidation de l’activation du plugin.
- Amélioration du schéma partagé.
- Premiers ajustements pour une installation sur WordPress vierge.
- Préparation de la structure de diffusion.

## [0.3.0] — version interne

### Ajouté

- Point d’entrée unique `OuInPo Suite`.
- Regroupement progressif des modules existants.
- Première structure de distribution.
