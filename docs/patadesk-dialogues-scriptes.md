# PataDesk — dialogues scriptés et progression S1

Décision du 29 septembre 2026. Ce document remplace le cadrage conversationnel IA du 23 septembre. Le cours reste la référence ; les fichiers de cours n’ont pas été modifiés.

## Fonctionnement

L’élève choisit une action correspondant à l’objet de son message, rédige, envoie puis reçoit la réponse prévue par le scénario. Les prérequis, variantes, attentes, retours, ressources révélées et confirmations sont déterministes. Aucun appel IA pour les personnages, même si le fournisseur est disponible. Les anciens appels de dialogue libre sont refusés sans enregistrer d’échange.

L’interface conserve la file de tickets et la fiche de qualification. Les panneaux Conversation, Échanges et actions, Ressources, Notes, Mon travail et Historique sont accessibles par boutons ; un seul panneau est ouvert. Les références de priorité et de contrat sont repliables. Les brouillons serveur, révisions, droits, protections des remises et historiques sont conservés.

Catégorie et sous-catégorie utilisent des menus liés ; changer de catégorie réinitialise seulement la sous-catégorie. Le classement SPOPI proposé distingue Applicatif, Accès, Données, Documentation, Site web, Poste de travail et Réseau ; il ne remplace pas la nature incident/assistance/évolution. Le champ de service informatique est retiré de la saisie courante. L’affectation manuelle propose Non attribué ou Vous. Une transmission scriptée affiche le destinataire et empêche son remplacement pendant l’attente. Les anciennes valeurs et les anciens brouillons restent récupérables ; un brouillon de service déjà présent peut encore être enregistré une fois.

Une action effectuée constate une étape, pas sa qualité. La fin « travail documenté » permet de terminer un diagnostic, une procédure ou un audit sans déclarer une résolution technique. Le statut du ticket est conservé. Les traces doivent être enregistrées ; un brouillon n’est ni un message envoyé ni un travail remis.

## Évaluation IA

Le bilan utilise la grille du scénario, les faits de référence, les scripts, les tests, les ressources accessibles et les traces enregistrées. Trois critères rédactionnels sont ajoutés à chaque grille : orthographe/syntaxe/ponctuation, clarté/structure/concision, ton/destinataire. Les citations de ces critères doivent provenir des écrits élèves, jamais des réponses scriptées. Le correcteur distingue erreurs métier et erreurs de langue et propose une reprise contextualisée.

Les réponses structurées incomplètes et citations absentes sont rejetées. Une satisfaction appuyée sur « aa » est refusée. Ces contrôles ne garantissent pas la pertinence réelle du modèle. En cas de panne ou de quota, le bilan des traces reste disponible sans jugement de remplacement. La correction est indicative et ne publie pas de note à la place du professeur. Les restrictions IA des évaluations restent applicables.

La correction tient compte de la chronologie : les faits révélés tardivement ne rendent pas rétroactivement fautive une première réponse. Une référence à un fichier n’en fournit pas le contenu ; les manipulations externes doivent être étayées et vérifiées. Les essais du simulateur ne prouvent pas une intervention réelle.

## Banque actuelle : 23 imports

Les fichiers sont dans `tools/templates/patadesk/SPOPI-*-v4.json`. `catalogue-v4.json` donne la semaine, le titre, le fichier, la source pédagogique et la fin de parcours. Ce catalogue n’est pas lui-même un scénario importable.

| Période | Entraînements ciblés | Synthèse |
|---|---|---|
| S1-02 | Ticket exploitable ; natures incident/assistance/évolution | — |
| S1-03 | Priorisation ; révision de priorité ; demande insistante | — |
| S1-04 | Réponse à Nora ; transmission et suivi ; autorisation d’accès | Une permanence à la DSIIR |
| S1-05 | Reproduire et observer : dossier actuel Kévin, six essais et preuves | — |
| S1-06 | Tester les hypothèses et décider de la suite | — |
| S1-07 | Résolution, refus, reprise, vérification et clôture | Un incident de bout en bout |
| S1-08 | Transformer une intervention en aide HTML | — |
| S1-09 | Publier et rendre l’aide accessible dans le CMS pédagogique | — |
| S1-10 | Tester et corriger une procédure | De l’incident à l’aide réutilisable |
| S1-11 | Audit de page, charte, public et dossier juridique | — |
| S1-12 | Audience, référencement et première lecture SQL | — |
| S1-13 | Données affichées et contrôle JavaScript simple | — |
| S1-14 | Besoin, autorisation et évolution limitée | — |
| S1-15 | Recette, réserve, preuves et restitution | Une évolution livrée et vérifiée |

Les ciblés S1-02–04 correspondent à environ 10–20 minutes chacun, la permanence à 60–75 minutes. Les suivants se répartissent dans les séances existantes ; ils n’ajoutent pas d’heures à la progression. Les supports pratiques (simulateur, Python, CMS, site et données fournis) restent dans l’environnement de cours. Les scripts de S1-08–15 sont des déclinaisons proposées de la progression, à compléter avec les supports effectivement distribués. Ils ne prétendent pas être des séances déjà réalisées ou des preuves automatiques de B1.3.

### Sources et points de vigilance

- `support_02_bloc1_s1-02_ce_centre_services_v4.md` : faits/hypothèses, acteurs, six étapes, attente et maintien du suivi.
- `support_03_bloc1_s1-03_ce_priorisation_v3.md` : matrice exacte, cas A/B/C/G/H, passage de G de P3 à P1 à 9 h 15.
- `S1_04_PHP_Qualification/06_Cours_vendredi.md` : Nora, réponse de 5–8 lignes, prise en charge sous 2 heures ouvrées dans ce dossier seulement, sans garantie de résolution avant 14 h.
- `procedure_gestion_tickets.html` : DSIIR–SUP–001, autorisation distincte de réalisation, suivi après transmission, vérification et clôture.
- `S1_05_Diagnostic/02_TP_2h.md` et son `portail_simulation.html` : E1/E2 à 2 minutes, E3/E4 à 25 minutes, E5/E6 choisis et justifiés. La simulation expire à partir de 20 minutes quel que soit le nombre d’onglets. Ce cas ne doit pas hériter du contournement efficace annoncé dans l’exercice S1-03.
- `groupe_s1-06_traitement_verification.md`, `groupe_s1-07_cloture_compte_rendu.md`, progression annuelle Bloc 1 et progression AP S1 : diagnostic, traitement, capitalisation, CMS, B1.3 et synthèse.

Les variantes d’intervention de S1-07 sont explicitement fictives. Pour les semaines futures, les manipulations Python/HTML/CSS/SQL/JavaScript restent limitées à ce qui est enseigné. Les AP renforcent les acquis ; ils ne remplacent pas le socle commun. Les approfondissements SISR restent à articuler avec l’autre enseignant.

## Import et compatibilité

`node tools/build-patadesk-spopi-v4.mjs` régénère les 23 imports, le catalogue et la démonstration active. Les anciens fichiers de scénarios ont été retirés du dossier ; utiliser les imports v4 pour les nouveaux entraînements. Le modèle actif utilise `training_version: 4` et `format_version: 1`.

Importer les fichiers choisis dans l’administration, vérifier leurs ressources, puis publier et affecter explicitement. Les JSON contiennent des attendus privés et ne doivent pas être distribués aux élèves. Aucune base WordPress ni aucun scénario installé n’est modifié par le générateur.

### Import, publication et affectation en nombre

Dans « Mes scénarios », sélectionner plusieurs fichiers JSON (100 au maximum, 1 Mo par fichier), puis cliquer sur « Importer en brouillons ». Chaque fichier est contrôlé séparément ; le catalogue n’est pas importable. Les scénarios importés sont automatiquement cochés. Le bilan affiche les réussites et les erreurs ; relancer l’import avec la même sélection ne recrée pas les fichiers déjà importés avec succès.

Cocher les scénarios à traiter, puis choisir « Publier la sélection ». La sélection est conservée pour l’affectation. Afficher les destinataires, cocher une ou plusieurs classes, sous-groupes ou élèves, puis choisir « Affecter la sélection ». « Publier et affecter la sélection » réalise les deux opérations. Les destinataires cochés sont conservés entre les recherches ; « Vider les destinataires » les retire tous.

Ces affectations créent un entraînement libre. Les évaluations avec dates, barème et limites de tentatives restent configurables depuis chaque scénario. Les droits serveur existants s’appliquent à chaque opération. Les traitements réussis sont conservés si une autre opération échoue ; les scénarios en échec restent sélectionnés pour une reprise. Un scénario modifié ailleurs exige de recharger la liste avant publication ou affectation. Les anciennes tentatives restent intactes.

Les anciens snapshots scriptés continuent de fournir leurs réponses écrites. Les snapshots IA sans texte de réponse ne sont pas convertis à partir de leurs fiches privées : ils signalent la réponse manquante. Leur historique et leurs brouillons restent conservés ; créer une nouvelle tentative sur un import v4 pour poursuivre avec le nouveau parcours. Ne pas réinitialiser les copies existantes pour les migrer.

## Vérifications

`php tools/check-ticket-scripted-training.php` vérifie les imports, la disponibilité des branches, les réponses exactes sans fournisseur, le refus d’un remplacement par le client, les droits et révisions, la reprise après refus, les critères rédactionnels, les citations et l’exclusion des échanges antérieurs à une remise à zéro.

Compléter par les recettes existantes : pédagogie, évaluations, transitions, brouillons serveur, autosauvegarde, brouillons navigateur, présentation, espace de travail et parcours HTTP. La qualité sémantique de l’évaluation nécessite encore des copies représentatives et un vrai fournisseur ; les doublures testent les contrats logiciels.

Recette du 29 septembre : 395 contrôles dans la suite scriptée (incluant 117 contrôles du moteur historique). Les suites complémentaires vérifient notamment les remises, brouillons, exports, transitions et menus dépendants. Ces nombres se recouvrent et ne s’additionnent pas. Le catalogue a été ouvert dans Chrome sur une fixture locale isolée ; deux tentatives de clic ont été bloquées par le contrôle navigateur avant envoi. La validation visuelle complète reste donc à faire. Aucun déploiement, import WordPress ou appel à un fournisseur réel n’a été effectué.

Le CLI `tools/migrate-patadesk-training.php` reste limité à bsiotest : aperçu par défaut, sauvegarde privée obligatoire avant application, import v4 en brouillon et archivage uniquement des anciens IDs explicitement indiqués. Il ne modifie pas les tentatives existantes. Publier et affecter les exercices choisis après préparation de leurs supports.
