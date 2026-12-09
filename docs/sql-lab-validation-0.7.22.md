# SQL Lab — recette 0.7.22-beta

Validation locale le 8 novembre 2026, SQLite WASM 3.49.1, WordPress 7.1.4, PHP 8.2.12, MariaDB 10.4.32 et Chrome. Aucun déploiement sur bsio.ouinpo.org.

## Contrôles dédiés

**39 assertions moteur/aide à la saisie** dans `tools/check-sql-assist.cjs` :

- Tables majuscules, champs minuscules, accents composés ou décomposés refusés ; exemple de correction sans modifier le SQL automatiquement.
- Vérification réelle des CREATE TABLE et ALTER TABLE, noms quoted compris, ainsi que de l’atomicité d’un lancement contenant un nom refusé.
- Données textuelles accentuées inchangées ; base existante lisible avec avertissement ; nouvelle importation non conforme refusée ; correction progressive d’une ancienne base.
- Suggestions après deux caractères, après un point et après un nom de table entre guillemets ; filtrage par table, dédoublonnage des champs homonymes, absence de suggestions dans chaînes et commentaires.
- Renommage et suppression répercutés dans les propositions ; remplacement correct d’un identifiant déjà partiellement entouré de guillemets.

**21 scénarios Chrome** dans `tools/check-sql-assist-browser.cjs` :

- Refus visible des tables minuscules/accentuées et des champs majuscules/accentués ; création valide avec données accentuées.
- Ouverture de la liste après deux lettres ; Tab, Entrée, flèches, Échap et choix à la souris.
- Champs de METIERS proposés immédiatement après METIERS. et filtrés par le préfixe ; pas de propositions de champs d’ORIENTATIONS dans cette liste.
- Dictionnaire actualisé après ajout de colonne et après réouverture du travail sauvegardé.
- Liste contenue dans la zone d’édition sur mobile ; captures ordinateur et mobile inspectées.
- Import non conforme refusé ; ancienne base sauvegardée accessible, corrigible et sans perte de ses valeurs accentuées.

## Régressions

- 24 assertions/scénarios du moteur SQL et de ses erreurs.
- 34 scénarios d’actions du laboratoire.
- 9 scénarios de persistance, conflits et gestion enseignante.
- 17 scénarios de numérotation, erreurs et mise en page.

Les fixtures des tests créent désormais des tables en majuscules. Les supports S09 actifs ont aussi été harmonisés : exemples AUTEURS/LIVRES, modèle METIERS/ORIENTATIONS, bases de référence et ZIP TP élève. Le corrigé SQL a été exécuté ; les fichiers du ZIP S09 ont été comparés aux fichiers élève et les liens vérifiés après extraction.

## Portée

Les bases sauvegardées non conformes sont conservées, pas converties silencieusement. Les contrôles portent sur les tables utilisateur et leurs colonnes, à l’exclusion des objets internes SQLite, des tables auxiliaires générées par un module virtuel et des alias de vues/résultats. Le compléteur utilise le schéma disponible ; ce n’est pas un analyseur complet des alias et portées d’une requête SQL. Les possibilités propres à l’hébergement et aux optimisations de cache restent à confirmer sur le site réel après installation.
