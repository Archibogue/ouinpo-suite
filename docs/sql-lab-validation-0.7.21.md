# SQL Lab — recette 0.7.21-beta

Validation locale du 8 novembre 2026 sur WordPress 7.1.4, PHP 8.2.12, MariaDB 10.4.32 et Chrome. Le site bsio.ouinpo.org n’a pas été modifié ni testé dans cette recette.

## Erreurs SQL et lignes

- Le worker transmet le code numérique réellement reçu de SQLite avec le message original ; aucun code n’est déduit artificiellement du texte de l’erreur.
- Le repère de ligne vise le début de l’instruction SQL qui échoue, en ignorant ses commentaires et espaces initiaux. Le découpage reste celui du parseur SQLite, sans séparation naïve sur les points-virgules.
- Pour une sélection, le repère est recalculé dans le script complet. Le bouton de navigation sélectionne cette ligne dans l’éditeur.
- Ce repère n’est pas une promesse d’identification du caractère fautif dans une instruction de plusieurs lignes. Une erreur applicative sans position/code SQLite n’en reçoit pas d’inventé.
- Les numéros de ligne ne sont jamais ajoutés au script exécuté, sauvegardé ou exporté.

## Résultats et thème BSIO

Résultats des requêtes en premier, Tables et structures en dessous ; panneaux de même largeur. Le libellé terminal BSIO dispose d’une zone d’en-tête et d’un espace avant le code. Le SQL affiché n’est pas modifié pour contourner le chevauchement. La gouttière de numéros neutralise ce libellé décoratif.

## Vérifications réussies

- **24 assertions/scénarios SQLite WASM** : le socle précédent et les nouveaux tests de code 1 / SQLITE_ERROR, code 19 / SQLITE_CONSTRAINT, instructions précédées de commentaires, accents/emoji, point-virgule dans une chaîne, début de ligne et absence de repère inventé pour une transaction inachevée.
- **17 scénarios Chrome éditeur/présentation** : ressource worker versionnée, ordre et largeur des panneaux, espace du libellé avec la feuille BSIO publique chargée après les styles du module, absence de libellé dans la gouttière, codes et messages visibles, repères de ligne, sélection, accès à la ligne 101 avec défilement synchronisé, import, reprise d’un script et largeur mobile.
- **34 scénarios Chrome d’actions** rejoués : création, sélection, import/export, exécution, erreurs, sauvegardes, arrêt/délai dépassé, historique, annulations et suppression.
- **9 scénarios Chrome de fonctionnement général** rejoués : reprise entre sessions, conflit de sauvegarde, consultation enseignante, restauration individuelle et distribution par nom.
- Captures inspectées : message d’erreur avec ligne sélectionnée, résultats/structures pleine largeur et éditeur mobile. Syntaxe PHP/JavaScript et contrôles du ZIP vérifiés.

Scripts : `tools/check-sql-engine.cjs`, `tools/check-sql-editor.cjs`, `tools/check-sql-actions.cjs`, `tools/check-sql-browser.cjs`. Les essais nécessitant WordPress doivent se faire uniquement dans une installation jetable de test, selon les prérequis du guide SQL Lab.

## Limites

Le défaut CSS illustré dans la capture a été reproduit avec la couche publique BSIO ; cela ne couvre pas toutes les feuilles personnalisées ou extensions possibles sur le site réel. Après installation, recharger la page complètement. Le worker possède maintenant une URL versionnée pour éviter de réutiliser son ancienne version en cache.
