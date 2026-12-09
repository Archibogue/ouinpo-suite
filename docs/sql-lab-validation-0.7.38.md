# OuInPo Suite 0.7.38-beta — SQL Lab

Version préparée le 1er décembre 2026 à partir de l’archive 0.7.37-beta fournie.

## Objet de cette version

Corriger les différences de comportement et les pertes possibles lors de l’export SQLite vers MySQL/MariaDB, ainsi que les opérations de chargement associées au laboratoire. La revue est ciblée sur SQL Lab ; elle ne constitue pas un audit complet des autres modules de la suite.

## Corrections

| Problème constaté | Comportement de la version 0.7.38-beta |
| --- | --- |
| Collation `utf8mb4_bin` imposée par l’export, rendant LIKE sensible à la casse. | `utf8mb4_unicode_ci` par défaut, pour les tables et les colonnes. Une option explicite permet de choisir une comparaison sensible. |
| Filtre `LIKE 'sqlite_%'` : `_` étant un joker, des tables légales comme SQLITEX étaient exclues. | Préfixe interne `sqlite_` reconnu exactement avec GLOB ; tables ordinaires conservées dans le schéma et l’export. |
| Textes UTF-16 écrits en hexadécimal puis annoncés comme UTF-8. | Lecture de l’encodage source, décodage strict et conversion en UTF-8, pour les données et les défauts. Les textes invalides sont refusés ; les BLOB conservent leurs octets. |
| Certains doubles modifiés par une conversion intermédiaire avec printf. | Lecture directe du réel SQLite et sérialisation JavaScript permettant de conserver cette valeur ; entiers 64 bits toujours lus comme texte exact. |
| DEFAULT exporté sur AUTO_INCREMENT, ou incompatible avec BIGINT/NOT NULL. | Défaut de l’alias INTEGER PRIMARY KEY ignoré avec explication ; valeurs par défaut incompatibles refusées avant téléchargement. |
| SET NULL sur une colonne obligatoire ou noms incompatibles avec MySQL/MariaDB. | Refus explicite avec identification du problème avant de produire le fichier. |
| LENGTH, divisions, modulos ou parenthèses littérales dans CHECK mal transposés. | LENGTH(TEXT) tient compte du premier NUL ; LENGTH(BLOB) compte les octets. Appels distingués des noms de colonnes. Divisions/modulos et arguments LENGTH non portables refusés explicitement. |
| Objets TEMP et bases ATTACH perdus lors d’un instantané sql.js, malgré un message de succès. | Refus avant validation de l’état si ces objets restent présents. Les objets temporaires supprimés et bases détachées avant la fin du même script restent autorisés. |
| Restauration ou import différé pouvant s’appliquer après l’ouverture d’une autre base. | Verrouillage des changements de base pendant restauration, import, création et suppression. Contrôle du parent d’une version restaurée. |
| Limite de script comptée en caractères côté navigateur, en octets côté serveur. | Limite de 100 000 octets UTF-8 à l’import, à l’exécution et à l’enregistrement. |

## Choix de comparaison à l’export

Ouvrir **Options de l’export MySQL / MariaDB** :

- **Ignorer les majuscules/minuscules et les accents (par défaut)** utilise `utf8mb4_unicode_ci`.
- **Distinguer les majuscules/minuscules et les accents** utilise `utf8mb4_bin`.

Le choix concerne aussi les tris, l’égalité, les contraintes et les relations textuelles. Il ne modifie pas les données SQLite.

Une clé unique contenant par exemple `PHP` et `php` ne peut pas conserver ces deux valeurs sous la première règle. Les collisions de casse ASCII et d’espaces finaux sont détectées avant téléchargement. Le mode binaire peut lui aussi ignorer les espaces finaux : il ne garantit pas une reproduction complète de SQLite BINARY.

Le précontrôle ne simule pas toute la collation Unicode MySQL. Les équivalences supplémentaires, notamment des accents ou ligatures, sont vérifiées par les contraintes du moteur cible à l’import. Les clés textuelles sont donc signalées dans l’interface et dans l’en-tête du SQL. Il ne faut pas ignorer une erreur d’import.

## Validation effectuée

Les trois suites suivantes ont été exécutées sur la version livrée :

| Suite | Résultat | Ce qui est réellement exécuté |
| --- | --- | --- |
| `tools/check-sql-mysql-export.cjs` | 61 / 61 | Véritable moteur SQLite WASM du plugin, exporteur et vérification du SQL produit. |
| `tools/check-sql-worker-export.cjs` | 11 / 11 | Véritable worker et moteur WASM, refus sans perte de la base active et limites UTF-8. |
| `tools/check-sql-lab-state.cjs` | 7 / 7 | Vrais lab.js, worker et WASM dans un DOM de test, avec réponses d’API et lectures de fichiers différées. |

Total : **79 scénarios réussis**. Syntaxe des trois scripts de production modifiés et des trois scripts de test contrôlée avec `node --check`.

Les cas couvrent notamment accents, emoji, apostrophes, antislash, retours à la ligne, NUL, BLOB, UTF-16LE/BE, entiers 64 bits, identifiant zéro, réels, séquences, relations cycliques/composites, contraintes et refus explicites. Le contenu de la base source est vérifié comme inchangé par l’export.

Pour relancer, depuis le dossier du plugin avec Node.js :

```bash
node tools/check-sql-mysql-export.cjs
node tools/check-sql-worker-export.cjs
node tools/check-sql-lab-state.cjs
```

Les tests utilisent le moteur WASM déjà fourni et les modules natifs de Node.js ; aucune installation de paquet supplémentaire n’est requise.

### Limites de cette validation

Aucun serveur MySQL/MariaDB ni installation WordPress réelle n’a été exécuté pour cette version. Le test d’interface est un test DOM, sans navigateur complet ni validation visuelle. Les résultats d’import MariaDB cités dans les anciennes notes de version sont historiques et ne constituent pas une recette de ce nouveau code.

Les cibles annoncées par le convertisseur restent MySQL 8.0.16+ et MariaDB 10.4+. Une recette sur l’installation cible doit confirmer l’import complet, les contraintes et les requêtes habituelles avant utilisation en classe.

L’export ne convertit pas tous les dialectes SQL : vues, déclencheurs, collations explicites, objets et expressions non pris en charge restent refusés clairement. Les identifiants présents sont conservés, mais les règles futures d’AUTO_INCREMENT ne reproduisent pas exactement l’allocation des rowid SQLite.

## Installation et bases déjà importées

1. Installer l’archive `ouinpo-suite-0.7.38-beta.zip` comme mise à jour de l’extension OuInPo Suite existante.
2. Recharger la page SQL Lab et ouvrir une base de test.
3. Exporter avec le réglage par défaut ; vérifier la présence de `utf8mb4_unicode_ci` sur les colonnes et les tables.
4. Importer dans une base MySQL/MariaDB vide, puis contrôler les données, les relations et une recherche avec des casses différentes.

La mise à jour du plugin agit sur les prochains exports. Elle ne modifie pas les fichiers SQL déjà téléchargés ni les bases MariaDB déjà importées. Pour le répertoire fourni dans cette conversation, la table METIERS peut être convertie séparément :

```sql
ALTER TABLE METIERS
CONVERT TO CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;
```

Cette commande concerne seulement METIERS. Pour d’autres tables, vérifier les éventuelles clés textuelles avant de changer leur collation.

## Références techniques

- SQLite, expressions et comportement de LIKE : https://www.sqlite.org/lang_expr.html
- SQLite, hex et length, encodages et NUL : https://www.sqlite.org/lang_corefunc.html
- MariaDB, règles de comparaison de LIKE : https://mariadb.com/docs/server/reference/sql-functions/string-functions/like
- MariaDB, jeux de caractères et collations : https://mariadb.com/docs/server/reference/data-types/string-data-types/character-sets/setting-character-sets-and-collations
- MariaDB, restrictions des identifiants : https://mariadb.com/docs/server/reference/sql-structure/sql-language-structure/identifier-names
- MySQL, fonctions de chaînes et SUBSTRING_INDEX : https://dev.mysql.com/doc/refman/8.0/en/string-functions.html
