<?php
namespace Ouinpo\Suite\Modules\TicketSimulator;
defined('ABSPATH') || exit;

final class TicketScenario
{
    /** Local classification for the SPOPI training desk; distinct from request nature. */
    public const CATEGORIES = [
        'Applicatif' => ['Portail','Calendrier / réservation','Formulaire','Session / connexion','Export'],
        'Accès' => ['Compte','Habilitation'],
        'Données' => ['SQL','Affichage des données','Qualité des données'],
        'Documentation' => ['Procédure','Base de connaissances','Lien documentaire'],
        'Site web' => ['Contenu','Présentation','Navigation','Référencement'],
        'Poste de travail' => ['Impression','Logiciel','Matériel'],
        'Réseau' => ['Connexion','Service réseau'],
    ];
    public const STATUSES = ['new','accepted','diagnosing','waiting_user','waiting_specialist','escalated','resolving','resolved','closed','reopened'];
    public const ACTION_TYPES = ['take','question','consult','test','diagnostic','technical','technical_note','communication','specialist','transfer','escalate','reassign','reply','resolve','close'];
    public const FIELDS = ['requester','service','location','fictional_date','nature','category','subcategory','impact','urgency','priority','priority_justification','it_service','assignee','sla','application'];
    public static function index(array $items): array { return array_column($items, null, 'id'); }
}
