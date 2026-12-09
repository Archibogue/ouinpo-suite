# Validation SQL Lab 0.7.28 beta

Recette locale du 10 novembre 2026. Aucun déploiement sur le site de classe.

## Confirmations SQL

- `tools/check-sql-feedback.cjs` : 20 scénarios avec le moteur SQLite WASM réel. Ordre des messages, insertions multiples, UPDATE/DELETE, zéro ligne, INSERT OR IGNORE, DDL sans compteur périmé, SELECT vide, CTE INSERT/UPDATE/DELETE, UPSERT, REPLACE, COMMIT, ROLLBACK et retour au savepoint, EXPLAIN, noms de tables cités et comptages directs hors cascades.
- Un INSERT RETURNING de 1 205 lignes est terminé avant le calcul du compteur : 1 205 insertions réellement conservées et 1 000 lignes affichées. La limite de temps du worker reste active. Les erreurs annulent le lancement sans confirmation intermédiaire trompeuse.
- `tools/check-sql-feedback-browser.cjs` : 12 scénarios Chrome avec le véritable worker, CSS et interface ; API de sauvegarde simulée. Messages et résultats en ordre, table cible, compteurs, DDL, résultat vide, erreur atomique et retour à un état valide. Affichage inspecté à 1 280 et 390 px.

## Régressions

- Moteur SQLite existant : 24 scénarios réussis.
- Export MySQL, dont chemin du worker et conservation de la base après erreur : 25 scénarios réussis. L’import réel sur MariaDB n’a pas été rejoué pour ce changement d’affichage ; sa recette de la version précédente reste documentée dans sql-lab-validation-0.7.27.md.
- Conventions de nommage et complétion : 43 assertions réussies.
- Syntaxe PHP du fichier principal et syntaxe JavaScript vérifiées ; contrôle des espaces Git sans erreur sur les fichiers suivis concernés.
- Distribution : contrôle de structure du ZIP, exclusions et identité des ressources SQL Lab avec les sources.

Les nombres proviennent des lignes directement affectées par chaque instruction SQLite, hors effets des déclencheurs et cascades. Un UPDATE peut compter une ligne dont la valeur était déjà identique. Une transaction ensuite annulée est explicitement signalée ; une instruction réussie ne signifie pas une sauvegarde WordPress déjà terminée. Les comptes et droits WordPress n’ont pas été modifiés et la recette REST complète n’a pas été rejouée.
