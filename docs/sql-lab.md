# SQL Lab dans OuInPo Suite 0.7.28-beta

SQL Lab est un module natif de la suite. Ne pas installer l’ancienne extension autonome. Aucune migration n’est nécessaire dans le cas présent : elle n’a pas été utilisée.

## Mise à jour et mise en service

1. Sauvegarder le site et sa base ; tester d’abord le ZIP sur une copie du site.
2. Téléverser `dist/ouinpo-suite-0.7.28-beta.zip` dans Extensions → Ajouter → Téléverser et accepter le remplacement de OuInPo Suite existant. Ne pas supprimer la suite pour la mettre à jour.
3. Dans OuInPo Suite → Réglages → Modules, cocher **Ouinpo SQL Lab**, puis enregistrer. Le module est optionnel et reste désactivé par défaut sur les installations neuves et existantes. Le schéma SQL Lab se crée automatiquement à son premier chargement, sans désactiver/réactiver la suite.
4. Créer une page avec le shortcode `[ouinpo_sql_lab]`. Les élèves se connectent avec leurs comptes individuels.
5. Ouvrir **OuInPo Suite → SQL Lab** pour préparer les bases initiales et distribuer les séances.

Le paquet est construit à partir de l’état local actuel de la suite, qui contient également des évolutions préexistantes de PataDesk, SegFault et des dépôts/devoirs. Aucun déploiement vers bsio.ouinpo.org n’est effectué.

## Apparence BSIO

Depuis la version 0.7.18-beta, SQL Lab suit le choix **B.S.I.O.** dans **OuInPo Suite → Réglages → Apparence** : papier crème, accents verts, bordures de dossier et éditeur sombre façon terminal. Cet habillage s’applique à la page élève et au tableau de bord SQL Lab enseignant. Il est limité au laboratoire, sans modifier les autres écrans WordPress. Les résultats des requêtes occupent toute la largeur ; les tables et structures se trouvent en dessous, également sur toute la largeur. Le mode neutre reste indépendant. Les fichiers CSS et JavaScript utilisent les versions de ressources de la suite pour actualiser le cache après mise à jour.

## Droits et ressources

Le droit `ouinpo_sql_lab_use` est attribué aux rôles Élève OuInPo, Apprenant autonome NSI, Enseignant OuInPo et leurs rôles historiques `eleve`/`prof` lorsqu’ils existent. Un simple compte Abonné n’a pas automatiquement accès. Les anciens élèves ne reçoivent pas de droit nouveau.
Le droit `ouinpo_sql_lab_teach` est attribué aux enseignants et administrateurs. Il autorise la consultation de **tous** les travaux SQL Lab du site et leur restauration individuelle : il n’est pas limité à une classe. Aucun rôle supplémentaire n’est créé par SQL Lab.
Le rôle enseignant n’a pas besoin du droit WordPress manage_options. Les deux droits apparaissent dans le système de droits de la suite. La mise à jour 0.7.17-beta applique les nouveaux droits aux rôles existants.

Les données sont dans la table `<préfixe>ouinpo_sql` ; le suivi du schéma est l’option `ouinpo_suite_sql_lab_schema`. Désactiver le module retire ses routes, son shortcode et son menu au prochain chargement, tout en conservant ses données. Réactiver retrouve les travaux. La politique de désinstallation de la suite conserve aussi ces données.

Prévoir un navigateur récent avec WebAssembly et Web Workers, HTTPS, InnoDB, les fonctions MySQL GET_LOCK/RELEASE_LOCK et des requêtes HTTP/PHP acceptant au moins 4 Mio. Aucune installation SQLite chez l’élève ni extension SQLite PHP n’est requise.
Les fichiers du moteur sont inclus sous `src/Modules/SqlLab/assets/runtime` avec leur licence MIT ; aucune ressource externe n’est chargée à l’usage. Exclure la page et `/wp-json/ouinpo-sql/v1/*` des caches partagés et des regroupements de scripts. Autoriser les workers de même origine, le chargement WASM et sa compilation dans la CSP du site. Type MIME recommandé : application/wasm.

## Utilisation et limites

ÉLÈVE
Créer une nouvelle base ou sélectionner une base/séance dans la liste : elle s’ouvre automatiquement. Le bouton Ouvrir / rejoindre reste disponible pour la recharger. Une séance fournit une copie personnelle à sa première ouverture. Les ouvertures suivantes retrouvent la même copie.
Écrire plusieurs instructions dans le script ; Exécuter lance la sélection, ou le script entier sans sélection. Cliquer une table affiche au plus 1 000 lignes. La structure SQL, les vues, index et déclencheurs sont affichés sous l’éditeur.
Les erreurs SQL sont affichées directement sous l’éditeur : message original du moteur et code SQLite réel lorsqu’il est disponible (par exemple 1 / SQLITE_ERROR ou 19 / SQLITE_CONSTRAINT). L’éditeur est numéroté et le bouton Aller à la ligne place la sélection au début de l’instruction concernée. Le numéro est relatif au script complet, même lorsqu’on exécute une sélection. SQLite WASM ne fournit pas systématiquement le caractère ou la ligne exacte de la faute : le libellé indique donc honnêtement **début de l’instruction**, pas une position exacte inventée. Les commentaires avant l’instruction sont ignorés pour ce repère. Une erreur applicative sans code SQLite n’en reçoit pas artificiellement un. Une exécution échouée est annulée en entier, y compris les instructions déjà passées du même lancement. Les clés étrangères doivent rester activées. Chaque script doit terminer ses transactions par COMMIT ou ROLLBACK dans le même lancement.
La base et le script complet sont enregistrés automatiquement après environ trois secondes d’inactivité, ou avec Enregistrer. Attendre le message « Enregistré sur le serveur » avant de quitter. Les erreurs SQL n’effacent pas le script.
Le prochain navigateur retrouve la base et le dernier script sauvegardés après connexion au même compte et ouverture de la base.
En cas de panne réseau, le travail reste dans l’onglet ouvert : exporter .sqlite ET .sql, puis réessayer. Il n’existe pas de sauvegarde hors ligne durable dans cette version. L’avertissement à la fermeture ne remplace pas une sauvegarde serveur.
En cas de conflit entre deux onglets, le serveur refuse d’écraser la version récente. Exporter les deux fichiers du travail local puis recharger la base serveur et choisir les éléments à conserver. Aucun mélange automatique.
L’historique conserve au maximum vingt états précédents. Restaurer une version crée un nouvel état courant et garde l’état remplacé dans l’historique sous réserve des quotas.
Importer .sqlite remplace la base ouverte après confirmation. Importer un script remplace le texte de l’éditeur sans l’exécuter. Exporter .sqlite inclut tables, données, vues, index et déclencheurs ; le script d’édition est un fichier .sql distinct.

ENSEIGNANT — S09 MÉTIERS
Ouvrir OuInPo Suite → SQL Lab. Pour une séance de départ vide, renseigner directement le nom et les destinataires puis créer la séance. Pour distribuer un modèle prérempli, ouvrir ou créer une base initiale et y importer l’exemple SQL ci-dessous. Cet exemple à deux tables est à adapter au modèle construit avec la classe.
Dans Gestion des séances, saisir « S09 métiers », puis sélectionner les destinataires par nom : classes/groupes de la suite, classes des profils et/ou élèves individuels. Ces listes utilisent les mêmes inscriptions et le même format de nom que les devoirs. La recherche filtre la liste des élèves ; une sélection multiple permet d’en choisir plusieurs. Les sélections s’ajoutent : groupe complet + élèves supplémentaires. Pour ne viser que quelques élèves, laisser les listes de classes/groupes vides et choisir uniquement les noms. Le nombre de destinataires uniques s’affiche avant la création. Une sélection vide, une classe sans élève autorisé ou une sélection de plus de 200 élèves est refusée. Seuls les élèves avec le droit SQL Lab sont proposés ; les enseignants et apprenants autonomes sont exclus de la distribution de classe. Seuls les destinataires et les enseignants habilités peuvent voir le modèle.

Les destinataires sont vérifiés côté serveur et figés à la création ; les changements de groupe ou de classe ultérieurs ne réaffectent pas les séances existantes. Actualiser les listes efface la sélection en cours pour éviter de garder un destinataire devenu indisponible. L’accès à la liste des noms est réservé aux enseignants SQL Lab. Cette fonction reste disponible si le module Dépôts est désactivé : elle lit les mêmes données de classes existantes sans activer les devoirs.
Chaque élève sélectionne la séance (ou clique Ouvrir / rejoindre) pour recevoir sa copie. Une modification du modèle ne change pas les copies déjà créées ; sa suppression est bloquée tant que des travaux sont liés. Pour changer le départ des futurs élèves, modifier la base initiale de la séance.
La liste enseignant indique le compte propriétaire et le numéro de chaque base. Ouvrir un travail pour consulter sa structure, lancer des requêtes et exporter .sqlite et .sql. Les manipulations de consultation de l’enseignant restent locales ; Enregistrer refuse de modifier une base d’un autre compte. Seule la restauration explicite d’une version écrit dans ce travail. Supprimer demande une confirmation et supprime cette base et ses versions, sans supprimer les bases des autres élèves.
Le sélecteur par classes, groupes et noms est disponible depuis 0.7.19-beta. L’export collectif ZIP n’est pas encore disponible ; l’enseignant peut consulter et télécharger les travaux un par un. Il ne dispose pas encore d’un écran pour modifier la liste des destinataires d’une séance existante.

LIMITES ET QUOTAS
- Base : 2 Mio ; script : 100 000 octets ; 10 bases et modèles de séance par compte.
- 200 instructions par lancement ; délai de 5 secondes par opération du worker.
- Résultats : au plus 1 000 lignes au total et environ 200 000 caractères ; les résultats sont tronqués, les données de la base ne le sont pas.
- Au plus 20 versions par base ; 64 Mio de stockage encodé par compte, modèles et versions compris. Les versions les plus anciennes du compte sont éliminées si nécessaire pour rester sous le quota.
- 60 écritures par minute et par compte ; 200 destinataires par séance.
- La liste affiche au plus 1 000 bases/modèles récents. Adapter avant un usage dépassant cette taille.
- Pas de mode collaboratif sur une même base, de notation, de groupes synchronisés, de pièces jointes, de gestion multi-site réseau ou de migration automatique d’autres plugins.
- Pas de commandes du terminal sqlite3 (.tables, .read...), d’extensions natives, d’accès aux fichiers serveur ou de connexion à MariaDB. Les bases attachées temporaires ne sont pas exportées : travailler dans main pour conserver les données.
- SQLite est un vrai moteur WASM (sql.js 1.13.0, SQLite 3.49.1), exécuté en mémoire dans un worker. Les limites de temps et d’affichage protègent l’interface ; elles ne constituent pas un plafond strict de mémoire du navigateur contre un SQL hostile.

EXPLOITATION ET CONSERVATION
Sauvegarder régulièrement la table <préfixe>ouinpo_sql avec le reste de WordPress. Ne pas y mettre de données sensibles réelles : ce laboratoire est destiné aux exercices.
La désactivation et la suppression des fichiers du plugin conservent volontairement les travaux et le rôle enseignant pour éviter une perte de données. Pour une purge définitive, exporter les travaux souhaités puis faire supprimer explicitement la table et le rôle par l’administrateur. Aucune purge automatique lors de la désinstallation.
Les comptes supprimés ne déclenchent pas de purge des travaux dans cette version. L’administrateur doit les supprimer dans SQL Lab avant la suppression du compte si la politique de conservation l’exige. Les enseignants habilités et les administrateurs du site et de sa base ont accès aux travaux ; pas de chiffrement applicatif.
Cette livraison est un ZIP à installer : elle ne publie rien automatiquement sur bsio.ouinpo.org. Valider la configuration réelle du site avant l’utilisation en classe.



## Exemple S09 métiers

À importer comme script dans une nouvelle base puis à exécuter avant distribution. Cet exemple est à adapter au modèle construit en classe.

```sql
-- Exemple de base initiale pour S09. À adapter au modèle construit en classe.
PRAGMA foreign_keys = ON;
CREATE TABLE SECTEUR (
 id INTEGER PRIMARY KEY,
 nom TEXT NOT NULL UNIQUE
);
CREATE TABLE METIER (
 id INTEGER PRIMARY KEY,
 nom TEXT NOT NULL,
 secteur_id INTEGER NOT NULL REFERENCES SECTEUR(id)
);
INSERT INTO SECTEUR VALUES (1, 'Développement'), (2, 'Infrastructure');
INSERT INTO METIER VALUES (1, 'Développeur web', 1), (2, 'Administrateur systèmes', 2);
SELECT m.nom AS METIER, s.nom AS SECTEUR
FROM METIER m JOIN SECTEUR s ON s.id = m.secteur_id;

```

## Vérification et sécurité

Le SQL est exécuté uniquement dans le worker du navigateur. Le serveur conserve des fichiers opaques limités en taille, sans interpréter leur SQL. Session WordPress, droit SQL Lab et nonce explicite sont requis sur chaque route ; le propriétaire ou le droit enseignant est revérifié pour chaque base/version. Révisions attendues, verrouillage et transactions protègent les sauvegardes concurrentes. Les réponses privées ne sont pas mises en cache et les résultats SQL sont affichés comme texte.
Les limites du worker ne sont pas un plafond strict de mémoire du navigateur ; ne pas y mettre de données personnelles sensibles réelles. Pas de chiffrement applicatif ni d’audit de sécurité externe.

Validation locale du 8 novembre 2026 sur WordPress 7.1.4, PHP 8.2.12 et MariaDB 10.4.32 : **20 scénarios SQLite WASM, 60 assertions REST WordPress et 9 scénarios Chrome réussis**. Les contrôles de désactivation/réactivation confirment que les travaux enregistrés sont conservés. Le paquet est vérifié avec les contrôles de distribution de la suite et les empreintes des fichiers du moteur.

Tests du module dans cette livraison : moteur SQLite réel, REST WordPress (isolation entre élèves, versions, quotas, rôles), navigateur Chrome (deux sessions indépendantes, conflits, consultation et restauration enseignant), désactivation/réactivation du module et contenu du ZIP.
Les scripts `tools/check-sql-engine.cjs`, `tools/check-sql-wordpress.php`, `tools/check-sql-module.php` et `tools/check-sql-browser.cjs` servent à la validation locale. Les tests WordPress exigent `--sql-lab-test <wp-load.php>` et une installation jetable avec un administrateur ID 1 et les comptes alice/bob, sans bases préexistantes pour ces derniers. Ils créent/suppriment des travaux, réinitialisent les compteurs de test et changent temporairement un rôle. Ne jamais les exécuter sur le site de classe. Le test moteur génère `tmp/sql-lab-fixture`, utilisé par le test REST. Le test navigateur nécessite playwright-core, Chrome et les comptes de test ; voir ses paramètres en début de fichier.
La compatibilité des thèmes, du cache, de la CSP et des limites HTTP de bsio.ouinpo.org reste à valider sur une copie de cet hébergement. Pas de test de charge de classe entière ni de matrice complète de navigateurs.

Validation de l’habillage 0.7.18-beta : rendu inspecté dans Chrome en BSIO et en mode neutre, sur écran large et à 390 px ; absence de débordement des commandes vérifiée. Les neuf scénarios de fonctionnement dans Chrome ont été rejoués avec le thème BSIO.


Validation de la version 0.7.19-beta : 27 assertions dédiées aux destinataires (classes, groupes, noms, dédoublonnage, refus des sélections invalides, confidentialité du catalogue et copies individuelles), 60 assertions REST de sauvegarde/droits et les neuf scénarios Chrome du laboratoire ont été vérifiés dans le WordPress local. Le sélecteur a été contrôlé visuellement sur écran large et mobile : recherche par nom, compteur, cumul groupe/classe/élève et création avec deux destinataires. Ces tests ne constituent pas un déploiement sur le site réel.

Depuis 0.7.20-beta, les actions disposent d’un retour d’attente, d’erreur ou de réussite, y compris près du formulaire enseignant. Créer une séance sans base ouverte utilise une base vide. La sélection d’une base ou séance l’ouvre automatiquement ; les modifications non sauvegardées nécessitent une confirmation avant changement. Les exports permettent toujours de conserver le dernier état local avant un rechargement. Le détail des parcours vérifiés est dans [la recette 0.7.20-beta](sql-lab-validation-0.7.20.md).

Depuis 0.7.21-beta, les lignes du script sont numérotées et défilent avec l’éditeur. Les longues lignes utilisent le défilement horizontal : une ligne visuelle correspond à une ligne du script. Les numéros ne sont pas inclus dans les exports. Les résultats précèdent les tables et structures, tous deux sur toute la largeur. Le libellé terminal dispose d’un espace dédié, sans ajouter de ligne au SQL. La [recette 0.7.21-beta](sql-lab-validation-0.7.21.md) décrit les codes SQLite et les limites des repères de début d’instruction.

## Convention de nommage et aide à la saisie (0.7.22-beta)

Pour les tables utilisateur nouvellement créées ou renommées, les noms doivent être en **MAJUSCULES et sans accents** ; les nouveaux champs ou champs renommés doivent être en **minuscules et sans accents**. Exemples : `METIERS`, `ORIENTATIONS`, `id_metier`, `intitule`. C’est une convention pédagogique du laboratoire, pas une exigence native de SQLite. Les mots-clés SQL, les noms d’index/déclencheurs, les alias de résultat et les valeurs textuelles ne sont pas transformés par ce contrôle. « Développeur », les apostrophes et les accents restent possibles dans les données.

Le contrôle examine le schéma réellement produit par SQLite après chaque instruction. Il reconnaît donc aussi les noms entre guillemets et les changements par ALTER TABLE. Un refus annule le lancement courant et s’affiche comme « Convention pédagogique » avec son repère d’instruction ; il ne reçoit pas de faux code SQLite.

Une nouvelle importation ou distribution d’un modèle non conforme est refusée. Les bases déjà sauvegardées restent ouvrables et consultables avec un avertissement ; aucun nom ni aucune donnée n’est modifié automatiquement. Pour corriger une ancienne base, renommer les champs puis la table. SQLite peut refuser un renommage qui ne change que la casse : passer alors par un nom intermédiaire conforme et libre, par exemple `ancien` → `ANCIEN_TEMP` → `ANCIEN`. Conserver un export avant correction. Une séance déjà distribuée conserve ses copies individuelles existantes.

L’aide propose les noms présents dans la base dès **deux caractères**, et uniquement les champs de la table immédiatement après **NOMTABLE.**. Les noms de vues sont aussi proposés comme objets consultables ; leurs alias ne sont pas soumis à la convention des colonnes physiques. La liste se met à jour après une création, modification, suppression, importation ou réouverture de base. Il n’y a pas de propositions à l’intérieur d’une chaîne de texte entre apostrophes ou d’un commentaire.

- Flèches haut/bas : choisir une suggestion.
- Entrée ou Tab : insérer ; clic à la souris également possible.
- Échap : fermer la liste ; Entrée reprend alors son rôle habituel de nouvelle ligne.

Depuis 0.7.23-beta, les suggestions insèrent les noms simples sans guillemets : `METIERS.` suivi du choix `intitule` devient `METIERS.intitule`. Les noms spéciaux, les mots-clés SQLite et les identifiants dont vous avez explicitement commencé les guillemets restent protégés par des guillemets doubles SQL. La casse du nom est conservée. La liste se ferme après insertion. La qualification par alias (`m.`) n’est pas résolue automatiquement : utiliser le nom réel de la table pour obtenir sa liste.

Les contrôles de nommage sont une aide pédagogique dans le moteur du navigateur ; ils ne remplacent pas les contrôles d’accès WordPress et ne visent pas à sécuriser une évaluation contre un client modifié. Détails : [recette 0.7.22-beta](sql-lab-validation-0.7.22.md).

## Gestion des séances et suppression (0.7.24-beta)

Dans **OuInPo Suite → SQL Lab**, la gestion des séances apparaît avant le laboratoire. La liste indique le nom, la base initiale attachée, les destinataires et le nombre de travaux. **Modifier** permet de changer le nom, le modèle et, en cochant l’option correspondante, les destinataires. Sans cette option, les destinataires enregistrés restent identiques. Une modification concurrente est refusée : actualiser la fiche avant de réessayer.

Pour attacher une base, choisir explicitement **une base personnelle enregistrée**, **un fichier .sqlite**, **la base ouverte dans le laboratoire** ou **Base vide**. En modification, **Conserver la base initiale** est sélectionné par défaut. La copie du modèle et son script sont conservés dans la séance : modifier ensuite la base source personnelle ne change pas automatiquement la séance. Le bouton de préparation permet d’aller au laboratoire pour construire et enregistrer une base avant de la sélectionner dans le formulaire.

**Travaux (n)** affiche les copies individuelles : ouvrir, télécharger ou supprimer un travail précis. La suppression enlève ce travail et ses versions, avec confirmation ; elle ne supprime aucun autre travail. Un élève toujours destinataire peut rejoindre à nouveau la séance et repartir de son modèle courant.

La suppression d’une **séance** ou d’une **base source liée à des travaux individuels** est bloquée côté serveur (HTTP 409), y compris par appel direct. Supprimer d’abord les travaux concernés. Une fois ces travaux supprimés, la suppression redevient possible. Remplacer la base initiale ne libère pas l’ancienne base source tant que des travaux issus de celle-ci subsistent. Les copies déjà commencées restent intactes, même si leurs destinataires sont retirés de la séance.

Le schéma est mis à jour automatiquement par ajout de métadonnées, sans effacer les travaux existants. Les opérations de distribution, modification et suppression sont sérialisées afin d’éviter qu’un élève rejoigne une séance au même instant que sa suppression. Le serveur MySQL/MariaDB doit prendre en charge plusieurs verrous nommés simultanés (MariaDB 10.4 validé localement ; MySQL 5.7.5 ou ultérieur). Les anciennes bases sans origine enregistrée ne permettent pas de reconstituer rétroactivement une source historique inconnue ; les liens de séance existants sont protégés et les origines sont suivies pour les nouvelles copies et modifications.

Recette : [validation 0.7.24-beta](sql-lab-validation-0.7.24.md).
Depuis 0.7.25-beta, le panneau Tables et structures reste sous les résultats mais répartit les objets dans une grille : une colonne sur petit panneau, deux à partir de 640 px disponibles, trois à partir de 1040 px. Chaque nom de table et sa définition SQL restent réunis dans un bloc. Les longues lignes reviennent à la ligne. Rendu BSIO vérifié dans Chrome à 390, 1000 et 1500 px, avec quatre objets et consultation par clic conservée.
Depuis 0.7.27-beta, le sélecteur des bases/séances, le message d’ouverture et la liste des travaux affichent le prénom et l’initiale du nom du propriétaire (exemple : Jules M.), issus du profil WordPress. Pour un profil incomplet, un libellé court est utilisé à partir du nom affiché ; une adresse e-mail seule est remplacée par Utilisateur. Les profils supprimés portent la mention Utilisateur supprimé. Ces libellés sont ajoutés uniquement aux éléments déjà accessibles ; les contrôles d’accès et les identifiants internes restent inchangés. Formats vérifiés pour accents, prénom composé, nom à particule et profils incomplets.

## Export MySQL pour les projets PHP

Le bouton **Exporter MySQL** produit un fichier `-mysql.sql` à partir de la base actuellement ouverte, y compris les modifications exécutées localement et non encore enregistrées sur WordPress. Le texte non exécuté de l’éditeur n’est pas inclus. L’export contient toutes les lignes, indépendamment de la limite d’affichage de 1 000 lignes. Il ne modifie pas la base source.

Importer avec phpMyAdmin dans une **base vide**, sur MySQL 8.0.16+ ou MariaDB 10.4+. Le script crée des tables InnoDB en utf8mb4, charge les données puis ajoute et valide les clés étrangères, y compris dans les graphes cycliques. Aucune table existante n’est supprimée. En cas d’erreur d’import, ne pas ignorer les erreurs : repartir sur une base vide après correction. Les DDL MySQL ne sont pas annulables par une transaction globale.

Les types pédagogiques INTEGER et assimilés deviennent BIGINT, REAL devient DOUBLE, BLOB devient LONGBLOB ; TEXT/CHAR/VARCHAR deviennent LONGTEXT ou VARCHAR(255) si la colonne est indexée ou liée par une clé étrangère. Les clés simples INTEGER PRIMARY KEY deviennent automatiques ; les identifiants existants, y compris zéro, et les séquences AUTOINCREMENT sont conservés. Les index classiques et uniques, les relations, les défauts littéraux et les CHECK simples sont repris. Depuis 0.7.38-beta, la collation est `utf8mb4_unicode_ci` par défaut, pour les tables et leurs colonnes : les recherches ignorent les différences usuelles de casse et d’accents. Dans **Options de l’export MySQL / MariaDB**, le mode sensible choisit `utf8mb4_bin`. Les deux modes peuvent ignorer les espaces finaux dans les comparaisons d’égalité. Ce choix affecte aussi tris, unicité, contraintes et relations textuelles ; leurs règles doivent être vérifiées après migration. L’export n’est pas un convertisseur universel de tous les dialectes SQL.

Les vues, triggers, tables virtuelles, colonnes générées, collations explicites, clés différées, index partiels/calculés/descendants, types non reconnus, expressions de défaut et CHECK non portables provoquent un refus explicite avant téléchargement. Les valeurs incompatibles avec le type déclaré et les textes indexés de plus de 255 caractères sont également refusés. Aucun objet non pris en charge n’est omis silencieusement. Limites : 2 Mio pour la base source, 20 millions de caractères générés et délai du worker de 5 secondes. Les fonctions/règles propres à SQLite nécessitent une adaptation manuelle.

### Contrôles de migration depuis 0.7.38-beta

Les textes des bases UTF-8, UTF-16LE et UTF-16BE sont exportés en UTF-8 ; les octets des BLOB sont conservés sans conversion. Les textes invalides, défauts incohérents avec le type ou NOT NULL, identifiants incompatibles et actions de clé étrangère SET NULL sur une colonne obligatoire sont refusés avant téléchargement. Les entiers 64 bits sont traités sans arrondi et les nombres réels sont sérialisés à partir de leur valeur effective dans SQLite.

Les collisions connues de casse ASCII et d’espaces finaux dans les clés primaires ou uniques textuelles provoquent un refus explicite. Ce précontrôle ne simule pas toute la collation Unicode MySQL : les équivalences supplémentaires (accents, ligatures, etc.) restent vérifiées par les contraintes du moteur cible à l’import. La présence de telles clés est signalée dans l’interface et dans l’en-tête du SQL. Changer de mode ne modifie jamais les données SQLite.

Les CHECK simples sont conservés. LENGTH sur une colonne textuelle est traduit en respectant l’arrêt SQLite au premier caractère NUL ; LENGTH sur un BLOB conserve une longueur en octets. Les divisions, modulos et LENGTH portant sur un nombre ou une expression sont refusés explicitement plutôt que traduits avec une sémantique différente. Les comparaisons textuelles des CHECK dépendent de la collation choisie et sont signalées.

Un DEFAULT déclaré sur un véritable INTEGER PRIMARY KEY est ignoré lors de la génération d’AUTO_INCREMENT, comme dans SQLite pour cet alias du rowid. Les règles d’attribution et de réutilisation des futurs identifiants ne sont toutefois pas identiques entre SQLite et MySQL/MariaDB.

Les tables ordinaires telles que SQLITEX sont désormais incluses ; seul le préfixe interne réservé `sqlite_` est exclu. Une exécution laissant des objets TEMP ou une base ATTACH est refusée avant la sauvegarde, car ces éléments ne peuvent pas être conservés dans le fichier de travail principal. On peut les créer puis les supprimer/détacher dans un même script. En cas de refus, le dernier état valide reste disponible.

La restauration et les imports verrouillent le changement de base pendant leur chargement. Une version est vérifiée comme appartenant à la base restaurée. La limite des scripts est de 100 000 octets UTF-8 à l’import, à l’exécution et à l’enregistrement ; les caractères accentués peuvent occuper plusieurs octets.

Validation de cette version et limites de recette : [0.7.38-beta](sql-lab-validation-0.7.38.md).

À distinguer : **Exporter .sqlite** sauvegarde le fichier SQLite ; **Exporter script .sql** sauvegarde seulement le texte de l’éditeur ; **Exporter MySQL** convertit la structure et les données exécutées. Après passage à MySQL pour PHP, conserver MySQL comme référence et utiliser l’export structure et données de phpMyAdmin pour la livraison finale. Aucun changement du moteur du laboratoire ni de son stockage WordPress.


## Confirmations des instructions SQL

Chaque instruction réussie affiche sa confirmation dans le panneau Résultats, dans l’ordre du script. INSERT indique le nombre de lignes insérées et la table cible ; UPDATE et DELETE indiquent le nombre de lignes directement affectées. Zéro ligne est aussi affiché, par exemple lorsqu’un WHERE ne correspond à aucune ligne ou qu’un INSERT OR IGNORE est ignoré. CREATE, ALTER, DROP et les autres instructions sans tableau reçoivent une confirmation explicite. SELECT conserve son tableau et indique les lignes affichées, y compris zéro ; les résultats tronqués restent signalés.

Les compteurs proviennent du moteur SQLite pour chaque instruction, sans reprendre le compteur précédent pour une création de table. Ils excluent les effets indirects des triggers et cascades ; un UPDATE peut compter une ligne même si la valeur reste identique. UPSERT indique « lignes affectées » ; REPLACE indique « lignes insérées ou remplacées ». RETURNING affiche ses données et le compteur d’écriture ; les écritures sont entièrement exécutées même si plus de 1 000 lignes sont renvoyées et que l’affichage est limité.

Une transaction annulée est explicitement signalée. Si une instruction du lancement échoue, le lancement entier est abandonné comme auparavant, les confirmations intermédiaires ne sont pas présentées comme validées et la base précédente est conservée.
