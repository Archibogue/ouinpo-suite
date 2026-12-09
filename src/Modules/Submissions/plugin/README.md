# OuInPo - Dépôts & Ressources

## Devoirs affectés et téléchargement groupé

Dans **OuInPo Suite → Devoirs et rendus** (également accessible dans l’onglet
**Dépôts**), saisir un titre et des consignes, sélectionner des classes et/ou
des élèves, puis enregistrer. Les destinataires sont mémorisés à la sauvegarde ;
enregistrer à nouveau le devoir pour intégrer les changements de composition des classes.
Les classes du module Exercices et celles des profils sont prises en charge.

Le champ **Date limite de rendu** est facultatif. Choisir un jour et, si besoin,
une heure. Une date seule donne jusqu’à 23 h 59 dans le fuseau du site. La minute
indiquée est incluse. Les élèves voient l’échéance dans **Travail à rendre** et
**Mes dépôts**. Les dépôts et les remplacements restent ouverts après l’échéance.
Chaque fichier reçu après celle-ci porte la mention **En retard** pour l’élève et
l’enseignant. Remplacer un fichier actualise sa date de dépôt. Reporter ou effacer
la date limite recalcule les mentions sur les rendus existants.

**Joindre un document de consignes** permet d’ajouter un fichier, par exemple
un PDF, un document Word ou un ODT. Les élèves affectés le téléchargent depuis
les consignes du devoir ou depuis **Mes dépôts**. Pour le remplacer, sélectionner
un nouveau fichier puis enregistrer. Pour le retirer, cocher **Retirer le document actuel** puis enregistrer.

Sur la fiche d’un devoir, **Archiver le devoir** le retire immédiatement du
sélecteur **Travail à rendre**. Dans **Mes dépôts**, chaque élève peut toujours
télécharger ses rendus en lecture seule et consulter les consignes et sa
correction sous **Devoirs archivés**. L’archivage bloque tout nouveau rendu,
remplacement ou suppression pour ce devoir, y compris depuis une page restée
ouverte. **Rouvrir le devoir** rétablit les dépôts pour les destinataires.

Le formulaire existant `[ouinpo_upload]` propose les devoirs affectés à l’élève.
Seul le dépôt libre exige la saisie d’un titre ; un devoir affecté accepte un titre
vide (y compris sans JavaScript) et reçoit côté serveur le titre
`Titre du devoir_classe_nom_prenom`. Le fichier est renommé avec ces mêmes
informations (espaces normalisés et accents retirés). Une classe, un nom et un
prénom renseignés sont nécessaires aux nouveaux dépôts. Les anciens dépôts restent inchangés.

Dans `[ouinpo_my_submissions]`, l’élève peut modifier le titre d’un dépôt libre,
remplacer son fichier ou supprimer son propre rendu après confirmation.
Le devoir associé et le titre automatique ne peuvent pas être modifiés par l’élève.
Un échec de remplacement conserve le fichier précédent. Les rendus supprimés
passent par la corbeille WordPress ; ils ne sont plus téléchargeables.

La fiche du devoir et les pages élèves affichent **Rendu / Non rendu**, calculé
sur les dépôts actifs rattachés au devoir avec un fichier accessible. Le dépôt
est enregistré avant l’affichage des pages ; supprimer le dernier rendu remet
le statut à **Non rendu**, tandis que supprimer une ancienne version conserve
**Rendu** si une autre version active existe. Un dépôt libre ne valide aucun devoir.

**Télécharger tous les rendus (ZIP)** exporte les versions actives, avec l’identifiant
du dépôt en préfixe pour éviter les collisions. L’extension PHP **zip** doit être
activée sur le serveur. Le téléchargement est réservé aux gestionnaires de dépôts,
protégé par nonce ; le ZIP temporaire est supprimé après la requête. Un fichier
manquant bloque l’export avec un message explicite.

Vérification isolée : `php tools/check-submissions-assignments.php` (avec ZIP activé
pour vérifier aussi le contenu réel de l’archive).
Vérification du titre côté navigateur : `node tools/check-submissions-upload.mjs`.

Les ressources `.md` sont acceptées par le chargement privé existant. Les élèves
autorisés disposent du lien de téléchargement et de **Lire le Markdown** dans
la liste des fichiers. La lecture formatée ouvre un nouvel onglet et utilise
les mêmes contrôles de connexion, nonce et affectation que le téléchargement.
L'aperçu accepte jusqu'à 1 Mo ; les fichiers plus grands restent téléchargeables.
Le HTML actif et les images externes ne sont pas exécutés ou chargés dans l'aperçu.
Correctif critique : point-virgule manquant dans la sauvegarde du fichier (metabox) + metabox robuste (sélecteur Médiathèque).

## Composition de devoirs en ligne

Le menu **Devoirs en ligne** ajoute modèles réutilisables, affectations figées,
réponses texte/code, modes domicile et examen SEB, correction et publication.
Les sessions apparaissent dans `[ouinpo_my_submissions]` ou `[ouinpo_online]`.
Voir [le guide d’utilisation, migration, SEB et recette](../../../../docs/devoirs-en-ligne.md).
