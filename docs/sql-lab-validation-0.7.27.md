# Validation de l’export MySQL SQL Lab 0.7.27 beta

Validation locale du 10 novembre 2026. Aucun déploiement sur l’hébergement de classe.

- `tools/check-sql-mysql-export.cjs --mysql-test` : 31 scénarios réussis sur le moteur SQLite WASM 3.49.1 et une instance temporaire MariaDB 10.4.32, distincte des bases existantes. Import complet de 4 tables et 1 210 lignes ; conservation des entiers 64 bits, du zéro, des accents/emoji, des apostrophes/antislashs/NUL, des textes longs et des BLOB ; index, CHECK, défauts, séquences et intégrité référentielle vérifiés par de véritables écritures acceptées/refusées. Un graphe cyclique a aussi été importé et validé. La base de test est supprimée à la fin.
- Refus explicite des objets et expressions non pris en charge, de types SQLite incohérents avec les données, des index textuels trop longs et des références invalides. Aucun fichier partiel n’est téléchargé ; un échec laisse l’état source intact.
- `tools/check-sql-mysql-browser.cjs` : 8 scénarios réussis dans Chrome avec ressources réelles du module et API de sauvegarde simulée. Bouton sans base, fichier complet indépendant de l’éditeur, nom/comptage, refus sans téléchargement, récupération après erreur et absence de débordement à 1 280 et 390 px. Captures inspectées. Ce test ne valide pas les droits REST WordPress ni l’écran d’import phpMyAdmin.
- Régressions : moteur SQLite existant 24 scénarios ; nommage et complétion 43 assertions ; syntaxe PHP de Lab.php et syntaxe JavaScript vérifiées.
- Contrôle de distribution : le nouveau convertisseur doit être présent dans le ZIP et son empreinte identique à la source ; exclusion des fixtures, bases temporaires et outils de test.

## Limites vérifiées et restantes

La cible annoncée est MySQL 8.0.16+ ou MariaDB 10.4+ ; seul MariaDB 10.4.32 a été exécuté localement. Une recette sur la version exacte de MySQL de la classe reste à faire. Le script doit être importé dans une base vide ; les opérations DDL MySQL ne constituent pas une transaction atomique globale. Ne pas poursuivre un import en ignorant les erreurs.

Les textes indexés et les colonnes liées par FK deviennent VARCHAR(255), les autres textes LONGTEXT. Les comparaisons suivent utf8mb4_bin ; notamment les espaces finaux, la casse et l’unicité doivent être retestés. Les objets non convertibles sont refusés sans omission silencieuse. Le laboratoire et ses sauvegardes continuent d’utiliser SQLite. Le script de l’éditeur conserve son bouton d’export distinct.

Le paquet inclut l’état local préexistant de la suite, notamment d’autres évolutions déjà présentes. Il n’a pas été installé sur le site de classe.
