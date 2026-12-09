# Export collectif SQL Lab — 0.7.29-beta

Dans **OuInPo Suite → SQL Lab**, sous le laboratoire, utiliser **Export collectif complet**. Choisir la séance **S09 – Répertoire des métiers** dans les séances existantes, puis tous les inscrits ou un groupe. Cliquer sur **Télécharger le ZIP complet**. Aucun modèle S09 n’est créé ni remplacé automatiquement.

Le ZIP comprend `bilan_classe.csv` (UTF-8 avec BOM, séparateur point-virgule), et un dossier `eleve-ID` par élève. Chaque base liée à la séance comprend `base-ID/courant.sqlite`, `courant.sql` et ses versions conservées dans `historique/version-ID.sqlite` et `.sql`. Les noms reposent sur les identifiants numériques pour éviter collisions et chemins dangereux.

Le bilan contient l’identifiant, l’identité, le compte, les groupes actuels, la dernière sauvegarde UTC et l’état. Les inscrits qui n’ont jamais ouvert la séance apparaissent avec `sans rendu` et un dossier vide. Les anciens inscrits qui conservent une copie liée à la séance sont aussi inclus. Le filtre groupe utilise les appartenances actuelles du catalogue partagé, intersectées avec les élèves de la séance. Un compte supprimé reste identifiable par son numéro hors filtre groupe.

Le module ne dispose pas de remise formelle : `travail sauvegardé (pas de remise formelle)` signifie seulement qu’une copie serveur existe, y compris une copie initiale ouverte sans modification. Les changements non sauvegardés dans le navigateur ne sont pas exportés. Les bases personnelles non liées à la séance ne sont pas incluses.

## Protection et limites

- Droit enseignant SQL Lab contrôlé côté serveur et jeton CSRF WordPress ; requête POST uniquement.
- Export sans écriture, depuis un instantané transactionnel cohérent des travaux et de leur historique. Aucun changement de schéma ni migration des sauvegardes.
- Données toujours stockées dans la table privée existante ; aucune copie dans les médias WordPress. Pas de lien public de téléchargement, réponses privées sans cache. Identités neutralisées contre les formules CSV.
- Extension PHP ZipArchive obligatoire. Répertoire temporaire PHP situé hors des répertoires WordPress et accessible uniquement au compte serveur. Le plugin refuse un emplacement temporaire dans WordPress ou wp-content.
- 128 Mio décompressés, 10 000 fichiers de données et 1 000 élèves maximum. Historique inclus. Filtrer par groupe si nécessaire. Prévoir environ 400 Mio libres pour les fichiers de préparation, le ZIP et sa copie de téléchargement. Les limites de l’hébergeur (durée, fichiers ouverts) peuvent être plus basses.
- Sauvegarde invalide, séance/groupe inconnu, absence d’élève, extension manquante ou manque d’espace : erreur explicite, aucun export partiel présenté comme réussi.
- Lecture par flux du téléchargement. Fichiers de préparation fermés dans `finally` ; ZIP intermédiaire supprimé à la sortie ou à l’arrêt PHP ; fichier final automatiquement supprimé à sa fermeture, y compris à l’arrêt de la requête. Une interruption brutale du processus ou de la machine nécessite le nettoyage habituel du répertoire temporaire par l’hébergement.

## Validation effectuée

Tests WordPress local isolé : enseignant, étudiant et anonyme ; jeton CSRF forgé ; identifiant de traversée de chemin et groupe inconnu ; ouverture du ZIP ; égalité exacte des fichiers SQLite et SQL ; historique ; inscrits sans rendu ; suppression du temporaire ; neutralisation des formules ; comparaison de tous les enregistrements avant/après ; refus de lecture du travail d’un autre élève.

Tests isolés avec libzip réel : tous les inscrits, groupe avec rendu, groupe sans rendu, exclusion des autres élèves et travaux, erreur sur sauvegarde corrompue, conservation des données.

Le transport HTTP complet et l’installation sur le site de production restent à vérifier sur l’hébergement. Cette livraison ne modifie pas le site en ligne.

## Sous-groupes — 0.7.30-beta

Les sous-groupes créés dans Travaux et rendus sont proposés sous la forme Classe — Groupe dans la sélection des destinataires et le filtre d’export. Ils réutilisent les membres existants ; seuls les élèves toujours inscrits dans la classe et autorisés à utiliser SQL Lab sont retenus. Les séances déjà créées gardent leurs destinataires enregistrés tant que leur modification n’est pas demandée. Actualiser les listes ou recharger la page après la mise à jour.

Validation WordPress isolé : visibilité et libellé des sous-groupes, exclusion d’un membre hors classe, résolution des destinataires, dédoublonnage classe/groupe, refus d’un groupe inconnu ou supprimé, CSV et ZIP limités au groupe. Tests de confidentialité et d’intégrité de l’export repassés avec succès.
