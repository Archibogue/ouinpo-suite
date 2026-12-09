# Recette SQL Lab — 0.7.24-beta

Validation locale du 8 novembre 2026, WordPress 7.1.4, PHP 8.2.12, MariaDB 10.4.32, Chrome et SQLite WASM 3.49.1. Aucun déploiement sur le site de classe.

## Gestion des séances

- `check-sql-sessions.php` : 44 assertions lors de la première migration depuis le schéma précédent, puis 41 assertions sur le schéma à jour. Ajout des métadonnées sans perte du travail existant ; conservation des droits et des copies.
- Attacher une base personnelle enregistrée ou un fichier SQLite, modifier le titre, conserver ou remplacer le modèle, modifier les destinataires, refuser une révision périmée et protéger les copies commencées.
- Refus côté serveur de supprimer une séance avec des travaux, la source actuelle et l’ancienne source dont des copies subsistent. Suppression individuelle possible, sans affecter l’autre élève ; suppression des bases/séances libérée après retrait des travaux concernés.
- `check-sql-sessions-browser.cjs` : 21 scénarios Chrome réussis. Parcours complet de création, téléchargement, modification, fichier SQLite, deux élèves, suppression sélective puis séance vide, annulation et formulaire mobile. Rendus BSIO inspectés sur écran large et à 390 px.
- `check-sql-concurrency.php` : 6 courses réelles entre deux processus WordPress distincts, rejoindre contre supprimer la séance. Les copies validées ont empêché la suppression (409), sans travail orphelin.

## Régressions

Moteur SQLite WASM : 24 scénarios ; nommage et suggestions : 43 assertions ; sauvegardes/droits/versions/quotas REST : 60 assertions ; destinataires : 27 assertions ; parcours principal Chrome : 9 scénarios ; actions du laboratoire : 34 scénarios. Désactivation/réactivation : travaux, schéma, droits, shortcode et routes vérifiés.

Les tests WordPress exigent une installation jetable `osql-integration`, les comptes locaux prof/alice/bob et la fixture du test moteur. Ils créent et suppriment leurs données ; ne pas les lancer sur le site de classe. Les scripts de tests restent hors du ZIP installable. Le contrôle de distribution vérifie la présence et les empreintes des composants SQL Lab, dont Sessions.php et le moteur WASM.

## Limites

Un modèle remplacé concerne uniquement les futurs travaux. Les listes de destinataires sont des instantanés, recalculés uniquement sur modification explicite. Les anciennes copies sans métadonnées ne permettent pas de retrouver une ancienne source historique inconnue ; leur séance reste protégée. Les nouveaux liens d’origine sont conservés même après remplacement du modèle.

La suppression d’un travail enlève aussi ses versions. Un destinataire toujours autorisé pourra recréer une copie depuis le modèle courant. Les verrous nommés multiples du serveur sont nécessaires ; leur absence provoque un refus explicite des opérations structurelles. Pas de test de charge d’une classe entière, d’audit externe ou de validation sur l’hébergement réel.
