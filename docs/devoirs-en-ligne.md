# Devoirs en ligne : utilisation et recette

## Architecture et compatibilité

Le module Dépôts charge `plugin/Online/Plugin.php`. Il ajoute un menu **Devoirs en ligne**, un lien dans le concepteur existant et les sessions de l’élève au-dessus de `[ouinpo_my_submissions]`. Le shortcode `[ouinpo_online]` permet aussi une page dédiée.

Les modèles et sessions sont des documents distincts dans `{prefix}ouinpo_online`. Une affectation copie le modèle, les libellés BO, critères et points : cette version est figée **dès l’affectation**, donc avant la première copie. Modifier le modèle ne modifie aucune session. Les destinataires sont figés à partir des membres élèves de la classe, filtrés par `LearningAudiencePolicy`.

Les copies sont incluses dans le document de session, avec révision propre, réponses, échéance et journal limité. Une écriture conditionnelle SQL sur la révision de session protège les accès concurrents ; un conflit sur une autre copie est réessayé, un conflit sur la même copie est signalé à l’élève. Ce stockage privilégie la cohérence pour des classes ordinaires ; il n’a pas été testé en charge pour de grands examens simultanés.

Les anciens CPT de devoirs, dépôts et ressources, les DS du concepteur et les évaluations BO ne sont ni convertis ni remplacés. Les fichiers sont repris depuis les ressources privées existantes ; leur empreinte est figée à l’affectation. Le téléchargement de session vérifie le destinataire, la copie en cours, l’échéance, le nonce et SEB en salle. Il ne fournit jamais l’URL directe du fichier. Un fichier modifié ou supprimé est refusé plutôt que remplacé silencieusement.

## Enseignant

1. Activer **Exercices / suivi BO** et **Dépôts & Ressources**. Utiliser un compte disposant de `ouinpo_manage_assessments` (ou administrateur).
2. Ouvrir **Devoirs en ligne**, créer un modèle, saisir titre et consignes. Ajouter des questions texte/code ou importer l’énoncé d’un exercice (les 1 000 plus récents sont proposés). Le code est affiché comme texte, jamais exécuté.
3. Réordonner avec Monter/Descendre. Saisir un barème par question, un attendu privé et autant de compétences/critères distincts que nécessaire. Les points d’une question sont comptés une seule fois.
4. Sélectionner les fichiers dans les ressources privées. Les charger au préalable par l’interface Ressources existante. Ne pas remplacer ces fichiers après affectation.
5. Affecter une classe, éventuellement une sélection nominative, les dates, les outils et ressources autorisés et le mode. Les dates du formulaire sont exprimées dans le fuseau de l’ordinateur enseignant puis envoyées comme instants UTC.
6. En salle : saisir la durée et les Browser Exam Keys, définir les minutes supplémentaires **avant** le démarrage individuel, puis ouvrir la session. Le créneau global doit inclure les aménagements : aucune durée individuelle ne dépasse sa fin.
7. Après incident en salle, utiliser **Autoriser une reprise** avec le code affiché dans la page de composition de l’élève. Une nouvelle page, une interruption de plus de 120 secondes entre sauvegardes ou un refus SEB nécessitent cette intervention. Une copie remise/échue n’est pas rouverte et la reprise ne prolonge pas son temps.
8. Corriger les copies remises par élève ou sélectionner une question pour toute la classe. Les corrections partielles sont sauvegardées en privé ; la publication exige toutes les questions et tous les niveaux. Saisir chaque compétence séparément.
9. **Publier la correction enregistrée** rend sa photographie visible à cet élève. Une modification ultérieure reste privée jusqu’à une nouvelle publication. La synthèse de classe indique notes, moyenne des copies entièrement corrigées et répartition des observations BO.
10. Après publication, choisir explicitement un niveau final par compétence puis **Transférer la synthèse au suivi BO**. Le service `AssessmentsService` crée une évaluation liée à la session et met à jour la progression existante. Les transferts ultérieurs réutilisent cette évaluation. Les observations de plusieurs questions ne sont pas moyennées automatiquement.

Un enseignant peut gérer ses modèles et sessions ; les administrateurs peuvent gérer l’ensemble. Le choix des classes repose sur la capacité globale de gestion des évaluations du projet.

## Élève et fiabilité

La liste ne présente que les sessions affectées. Le lien ouvre une composition sans navigation de thème. Consignes, conditions et outils sont présentés avant le bouton de démarrage ; les questions n’arrivent qu’après ce démarrage.

La sauvegarde automatique se produit toutes les dix secondes lorsqu’un texte a changé (également comme maintien de connexion en salle). **Sauvegarde confirmée** n’apparaît qu’après réponse du serveur. Les modifications faites pendant une sauvegarde restent signalées en attente. Une requête dont la réponse réseau est perdue est réessayée avec exactement le même contenu et identifiant ; le serveur ne la rejoue pas deux fois. Les 100 derniers identifiants sont conservés par copie ; une répétition plus ancienne ne peut pas écraser une révision récente.

Après un conflit de deux pages, la sauvegarde s’arrête : conserver/copier le texte avant de recharger. En cas de coupure, le texte non accepté reste **dans la page ouverte** : il n’est pas conservé dans le stockage local du navigateur. Fermer ou recharger cette page peut perdre ce texte. La reprise à domicile restitue la dernière version acceptée par le serveur.

**Rendre ma copie** demande confirmation, envoie les dernières réponses et verrouille la copie. L’expiration conserve uniquement la dernière sauvegarde acceptée ; une requête tardive ne peut pas la remplacer. Les questions et commentaires sont rendus avec échappement HTML, y compris le code.

Le journal conserve au maximum 500 événements utiles par copie : démarrage, sauvegarde, remise, échéance, incidents en salle et reprise enseignant. Il n’enregistre ni IP, ni User-Agent, ni frappes. Les changements de visibilité ne déclenchent aucune sanction. À domicile, le client n’envoie aucun événement de surveillance des onglets.

## SEB : configuration et vérification serveur

Le contrôle suit la [spécification Browser Exam Key](https://safeexambrowser.org/developer/documents/SEB-Specification-BrowserExamKey.pdf) et les [instructions officielles d’intégration](https://safeexambrowser.org/developer/seb-integration.html).

1. Sur les ordinateurs de l’établissement, préparer un fichier `.seb` avec le Config Tool officiel. Utiliser HTTPS avec certificat reconnu, protéger les réglages et la sortie, définir les applications autorisées (éditeur/IDE si nécessaire), les téléchargements utiles et les filtres d’URL. Inclure connexion WordPress, portail des devoirs, page de session, fichiers CSS/JS et `/wp-json/ouinpo-online/v1/`. Bloquer les autres outils et sites selon les consignes.
2. Activer **Send Browser Exam Key in HTTP header**. Choisir le portail des devoirs comme Start URL : il permet de préparer les clés avant la création de la session. Enregistrer la configuration définitive, puis copier la Browser Exam Key. Charger cette même configuration sur chaque version/plateforme autorisée pour relever ses clés ; une clé par ligne dans l’affectation.
3. Le serveur compare `X-SafeExamBrowser-RequestHash` avec `SHA256(URL_absolue_sans_fragment + BEK_hexadécimale)` en temps constant, pour chaque clé autorisée. Il vérifie page de composition, lecture REST, sauvegarde, remise, événements et téléchargements de session. Aucun test User-Agent ne remplace ce contrôle. Un mauvais en-tête pendant une copie impose une reprise professeur.
4. L’origine est reconstruite depuis `home_url`, jamais depuis `Host` ou des en-têtes de proxy non fiables. Le chemin et la requête doivent parvenir inchangés à PHP. Configurer le proxy et WordPress avec l’origine HTTPS publique exacte, conserver l’en-tête SEB et exclure ces routes/pages du cache.

Les clés sont stockées uniquement côté serveur dans la base WordPress, comme les copies. Elles ne sont pas renvoyées par les API, y compris les API de consultation enseignant. Le plugin ne génère pas de fichier SEB, ne configure pas les postes et ne prétend pas prouver leur intégrité matérielle : la configuration et la surveillance de salle restent nécessaires. Le contrôle BEK valide la configuration et la version attendues selon le protocole SEB ; aucun essai avec un véritable client SEB n’a été effectué ici.

## Migration, exploitation et retour arrière

- Migration additive automatique au chargement : table InnoDB `{prefix}ouinpo_online`, option `ouinpo_online_schema=1`. Aucun ancien devoir, résultat ou rendu n’est modifié par cette migration.
- Le transfert BO exige les tables de suivi migrées en InnoDB. Il effectue création et mise à jour dans une transaction puis vérifie les résultats enregistrés.
- Sauvegarder la base et les fichiers privés avant installation. Désactiver ce parcours ou revenir au code précédent laisse les documents en base ; ne pas supprimer la table si les copies doivent être conservées.
- Un événement ponctuel est planifié pour les échéances et un balayage toutes les minutes ferme les copies échues. **Configurer une tâche système exécutant les événements WordPress dus au moins chaque minute**, même sans visite. WP-Cron déclenché uniquement par le trafic ne garantit pas l’écriture de la clôture lorsque personne ne visite le site. Les contrôles d’accès appliquent toujours l’échéance et finalisent aussi la copie à la prochaine requête, sans accepter de réponse tardive.
- Vérifier la protection HTTP directe de `/uploads/ouinpo/` avec la configuration Apache/Nginx du projet : le routage privé ne remplace pas cette protection de stockage.
- Les fichiers remis par les élèves continuent d’utiliser le parcours de dépôts existant. Cette composition ajoute des réponses texte/code ; elle n’ajoute pas de téléversement de fichier dans une réponse.
- Le lien **Consulter ma copie et mon bilan publié** ouvre un parcours distinct en lecture seule, utilisable dans un navigateur ordinaire même après un examen. Il exige une copie remise et une publication pour cet élève ; il ne permet ni mutation ni téléchargement des ressources d’examen.
- La pagination des catalogues/copies, l’archivage automatique, les tests de charge et une migration des anciens DS vers ces modèles ne sont pas inclus.

## Vérifications réalisées le 26 septembre 2026

Automatisées sans WordPress :

```text
php tools/check-online-assessments.php
node tools/check-online-client.mjs
php tools/check-submissions-assignments.php
node tools/check-submissions-upload.mjs
```

Le premier script couvre 21 assertions : destinataires, créneau, temps supplémentaire, expiration, verrouillage, répétitions, conflits, projection confidentielle, niveaux BO indépendants et hachage SEB. Le test JavaScript exécute les vrais gestionnaires client avec doubles DOM/transport : confirmation serveur, saisie pendant l’envoi, perte réseau, répétition exacte, conflit sans écrasement. Les régressions des dépôts existants passent ; la partie ZIP a été ignorée par PHP local faute d’extension ZIP.

Intégration WordPress/MariaDB locale :

```text
php -d mysqli.default_port=10009 tools/check-online-wordpress.php --bsiotest-local "C:/Users/vonk/Local Sites/bsiotest/app/public"
```

Ce test crée des tables temporaires identifiées par un préfixe aléatoire et les supprime en fin de test ; il clone uniquement les schémas nécessaires, pas les copies ni les résultats existants. Il vérifie CAS, sauvegarde/rejeu, remise, confidentialité avant publication et après modification privée, contrôle SEB simulé, reprise, refus tardif, gel de l’affectation et intégration BO réelle sans doublon d’évaluation. Les en-têtes SEB sont synthétiques : ce n’est pas un test de client SEB.

Recette navigateur : le serveur local `tools/online-local-preview.php` a présenté les conditions de la fixture synthétique dans Chrome. Le contrôle automatisé du navigateur a échoué au clic avant démarrage ; **le parcours visuel complet enseignant/élève n’est pas validé**. Ce serveur n’est ni installé dans WordPress ni distribué ; il doit rester strictement en boucle locale.

Avant usage en classe : réaliser création/affectation/correction/publication avec deux vrais rôles distincts sur une préproduction, ouvrir le fichier `.seb` sur les versions de postes visées, vérifier les téléchargements et le proxy HTTPS, couper/reprendre la connexion, tenter deux pages concurrentes et laisser expirer une copie navigateur fermé avec le cron système actif. Aucun déploiement de production n’a été effectué.
