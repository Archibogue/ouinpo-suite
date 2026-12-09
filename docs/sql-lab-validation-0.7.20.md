# SQL Lab — recette 0.7.20-beta

Validation locale du 8 novembre 2026 : WordPress 7.1.4, PHP 8.2.12, MariaDB 10.4.32 et Chrome, avec deux comptes élèves distincts et un enseignant. Aucun déploiement ni test authentifié sur bsio.ouinpo.org.

## Problèmes traités

- Une sélection dans la liste ne déclenchait pas d’ouverture ; elle exigeait le bouton Ouvrir. La sélection ouvre désormais la base ou rejoint la séance, et la liste reflète la copie personnelle effectivement ouverte.
- Créer une séance sans base ouverte produisait une erreur située en haut de page, loin du formulaire. La création peut désormais partir d’une base vide ; les retours apparaissent aussi près du bouton, avec l’origine de la base, un état d’attente et une confirmation.
- Des actions sans effet utile restaient muettes : sauvegarde sans modification, arrêt à vide, restauration sans version choisie et action sans base ouverte.
- La confirmation de sauvegarde pouvait précéder la fin de la mise à jour de l’historique. Elle intervient désormais après celle-ci.
- Les boutons ne doivent pas soumettre un formulaire du thème/WordPress ; ils utilisent le type button, empêchent l’action native et bloquent les doubles clics pendant leur traitement.
- Les erreurs de chargement du moteur, réponses HTTP non JSON et URL REST à paramètres disposent d’un traitement explicite. Un arrêt ou dépassement du délai redémarre le moteur au prochain usage à partir du dernier état valide.

## Parcours vérifiés dans Chrome

34 scénarios réussis avec `tools/check-sql-actions.cjs` :

| Domaine | Vérifications |
|---|---|
| Séances | Erreur de sélection vide au niveau du formulaire ; création avec base vide sans base préalable ; actualisation des destinataires ; sélection d’une séance et copie personnelle ouverte automatiquement |
| Bases | Création, annulation, sélection synchronisée, ouverture explicite et réouverture avec données et script |
| SQL | Script vide, plusieurs instructions, sélection seule, lecture d’une table, script erroné annulé, affichage tronqué expliqué |
| Sauvegardes | Enregistrement manuel, retour sans modification, sauvegarde automatique du texte, reprise après rechargement |
| Exports | En-tête SQLite réel et contenu du script exporté contrôlés |
| Imports | Import et exécution d’un script ; remplacement de la base par un SQLite valide ; fichier invalide sans perte du dernier état ; limites de taille ; annulation du choix de fichier |
| Interruptions | Arrêt explicite d’une requête longue, arrêt sans calcul, délai dépassé, réexécution après interruption avec données conservées |
| Versions | Message sans sélection d’historique ; sélection et restauration enregistrée |
| Réseau et intégration | URL REST avec rest_route et autre paramètre ; réponse 502 HTML lisible et récupération ; clics sans soumission d’un formulaire environnant |
| Annulations et suppression | Refus d’un changement de base avec conservation du texte et de la sélection ; suppression annulée puis confirmée ; éditeur et historique vidés ; erreurs explicites sans base |

Les neuf scénarios précédents de `tools/check-sql-browser.cjs` passent également : deux sessions indépendantes, conflit d’écriture, consultation enseignante sans sauvegarde du travail élève, restauration individuelle et distribution avec les destinataires par nom.

## Vérifications complémentaires

- 27 assertions de destinataires : catalogues, classes/groupes/élèves, union sans doublon, refus des sélections invalides, confidentialité et copie par élève.
- 60 assertions REST : nonces, droits, isolement, sauvegardes, versions, quotas et rôle enseignant.
- 20 scénarios/assertions du moteur SQLite WASM réel, version SQLite 3.49.1.
- Syntaxe JavaScript/PHP et contrôles de distribution de la suite ; fichiers du module comparés à leur source dans le ZIP, puis comparaison du paquet complet après extraction.

## Limites

Cette recette vérifie les actions listées et leurs principaux cas d’échec. Elle ne constitue pas une preuve d’absence de tout défaut ni une validation de tous les thèmes, extensions de cache ou politiques CSP du site cible. Après installation du ZIP, effectuer un rechargement complet de la page puis tester une séance vide et l’ouverture d’une base avec un compte réel. En cas d’échec spécifique à l’hébergement, relever le message désormais affiché pour poursuivre le diagnostic.
