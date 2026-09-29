<?php
namespace Ouinpo\Suite\Modules\TicketSimulator;
defined('ABSPATH') || exit;

final class ScenarioConventions
{
    public const PRIORITY = 'Matrice SPOPI S1-03 v3 : lignes impact Fort/Moyen/Faible, colonnes urgence Faible/Moyenne/Forte : [P2,P2,P1], [P3,P3,P2], [P3,P3,P2]. P1 mobilisation prioritaire ; P2 traitement accéléré ; P3 planifié. Dans les anciennes interfaces : Élevé = Fort, Élevée = Forte. Le souhait du demandeur ne prouve pas une urgence métier. Plusieurs qualifications argumentées sont recevables. Aucun délai de résolution contractuel implicite.';
    public const PRACTICE = 'Entraînement à la gestion des tickets avec dialogues scriptés. Les manipulations externes ne sont exigibles que si le scénario les prévoit explicitement. Un clic ne prouve pas une réalisation : distinguer résultats simulés, déclarations et preuves vérifiées. Distinguer incident, service, évolution ; observation, hypothèse, cause confirmée ; résolution vérifiée et clôture après validation. Une évolution ou un accès exige une autorisation, pas une réalisation automatique. Parcours terminé ne signifie pas travail réussi.';
}
