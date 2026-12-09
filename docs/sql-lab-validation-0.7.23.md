# SQL Lab — recette 0.7.23-beta

Validation locale du 8 novembre 2026. Pas de déploiement sur bsio.ouinpo.org.

Les noms simples sont insérés sans guillemets : METIERS, ORIENTATIONS.code. Les mots-clés SQLite et les noms contenant des caractères particuliers restent cités. Si l’utilisateur a commencé un identifiant entre guillemets, son choix explicite est conservé.

La fonction de citation utilisée pour interroger les métadonnées SQLite reste inchangée. Seul le format d’insertion de l’aide à la saisie change. Après insertion, la liste se ferme pour qu’un nouvel appui sur Entrée puisse créer une ligne normalement.

Résultats :

- 43 assertions moteur/aide à la saisie, comprenant les noms simples non cités, les mots-clés/noms particuliers cités, les identifiants déjà partiellement cités et une jointure exécutée à partir des noms insérés.
- 23 scénarios Chrome : insertion METIERS et METIERS.intitule sans guillemets, fermeture de la liste, exécution d’une jointure construite avec ORIENTATIONS.code, conventions, clavier/souris, réouverture, import et mobile.
- 24 assertions/scénarios du moteur SQLite existant.
- Syntaxe et contrôles de distribution de la suite ; contenu du ZIP comparé après extraction.

Une expression de colonne se place dans la liste SELECT ; FROM et JOIN attendent des sources de données. La forme ci-dessous est valide sur le jeu d’essai :

```sql
SELECT METIERS.*, ORIENTATIONS.code
FROM METIERS
JOIN ORIENTATIONS
  ON METIERS.id_orientation = ORIENTATIONS.id_orientation;
```

Les doubles guillemets sont une syntaxe valide pour les identifiants SQLite ; leur retrait ne rend pas valide une colonne placée à la place d’une table après FROM. Référence : [documentation SQLite sur les identifiants et mots-clés](https://www.sqlite.org/lang_keywords.html).
