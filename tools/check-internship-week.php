<?php
// Isolated calendar cases: signup, staggered placements, absences and changes after a review.
use Ouinpo\Suite\Modules\Internships\Calendar;
use Ouinpo\Suite\Modules\Internships\Reports;
use Ouinpo\Suite\Modules\Internships\Week;
use Ouinpo\Suite\Modules\Internships\Progress;
use Ouinpo\Suite\Modules\Internships\Reminders;
use Ouinpo\Suite\Modules\Internships\Checklist;

if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__);
foreach (['Calendar', 'Week', 'Reports', 'Progress', 'Reminders', 'Checklist'] as $class) {
    require dirname(__DIR__) . '/src/Modules/Internships/' . $class . '.php';
}
function wp_timezone(): DateTimeZone { return new DateTimeZone('Europe/Paris'); }
function mysql2date(string $format, string $date): string { return (new DateTimeImmutable($date, wp_timezone()))->format($format); }
function expect($actual, $wanted, string $case): void {
    if ($actual !== $wanted) {
        throw new RuntimeException($case . ' · ' . json_encode($actual, JSON_UNESCAPED_UNICODE));
    }
    echo "OK {$case}\n";
}

$week = '2026-12-28';
$calendar = [['name' => 'Atelier', 'search' => $week, 'signed' => '2026-12-29', 'start' => '2026-12-30',
    'end' => '2027-01-04', 'days' => [1, 3, 4, 5], 'absences' => ['2027-01-01']]];
expect(Reports::period('search', '2027-01-03'), $week, 'Semaine à cheval sur deux années');
expect(Reports::period('daily', '2027-02-29'), null, 'Date invalide');
$due = Calendar::expected($calendar, $week, '2027-01-03');
expect(array_keys($due), ['search:2026-12-28','daily:2026-12-30','daily:2026-12-31'], 'Signature, début en milieu de semaine et jour fermé');
expect(array_keys(Calendar::expected($calendar, $week, '2026-12-30')), ['search:2026-12-28','daily:2026-12-30'], 'Jours futurs exclus');
expect(array_keys(Calendar::expected($calendar, '2027-01-04', '2027-01-10')), ['daily:2027-01-04'], 'Dernier jour en entreprise inclus');
expect(Calendar::expected([], $week, '2027-01-03'), [], 'Calendrier inconnu');
$other = ['search' => '', 'signed' => '', 'start' => '2026-12-31', 'end' => '2027-01-02', 'days' => [4, 6], 'absences' => []];
expect(array_keys(Calendar::expected([...$calendar, $other], $week, '2027-01-03')),
    ['search:2026-12-28','daily:2026-12-30','daily:2026-12-31','daily:2027-01-02'], 'Plusieurs périodes et samedi travaillé');
$reports = [['kind' => 'search', 'period_start' => $week, 'revision' => 2], ['kind' => 'daily', 'period_start' => '2026-12-30', 'revision' => 1]];
expect(array_keys(Week::missing($due, $reports)), ['daily:2026-12-31'], 'Une relance uniquement pour le jour manquant');
$review = ['stamp' => Week::stamp($reports), 'status' => 'read'];
expect(Week::status($review, $reports), 'Lu', 'Revue enregistrée');
++$reports[0]['revision'];
expect(Week::status($review, $reports), 'À relire', 'Correction immédiate après la revue');

expect(Calendar::phase([], '2026-12-28')['state'], 'search', 'Recherche par défaut sans calendrier');
expect(Calendar::phase($calendar, '2026-12-27')['state'], 'upcoming', 'Recherche future');
expect(Calendar::phase($calendar, '2026-12-28')['state'], 'search', 'Recherche en cours');
expect(Calendar::phase($calendar, '2026-12-29')['state'], 'waiting', 'Confirmation avant le début du stage');
expect(Calendar::phase($calendar, '2026-12-30')['state'], 'daily', 'Premier jour de stage');
expect(Calendar::phase($calendar, '2027-01-01')['state'], 'daily', 'Une absence conserve la phase en entreprise');
expect(Calendar::phase($calendar, '2027-01-03')['state'], 'daily', 'Le dimanche conserve la phase en entreprise');
expect(Calendar::phase($calendar, '2027-01-04')['state'], 'daily', 'Dernier jour de stage');
expect(Calendar::phase($calendar, '2027-01-05')['state'], 'finished', 'Bilan après le stage');
$confirmed = [['name' => 'Stage trouvé', 'search' => '2026-11-01', 'signed' => '2026-12-01', 'start' => '', 'end' => '']];
expect(Calendar::phase($confirmed, '2026-12-15')['state'], 'waiting', 'Stage trouvé sans dates en entreprise');
$planned = [['name' => 'Stage prévu', 'search' => '', 'signed' => '', 'start' => '2026-12-30', 'end' => '2027-01-04']];
expect(Calendar::phase($planned, '2026-12-28')['state'], 'waiting', 'Dates en entreprise déjà connues');
$next = ['name' => 'Deuxième recherche', 'search' => '2027-01-05', 'signed' => '', 'start' => '', 'end' => ''];
expect(Calendar::phase([...$calendar, $next], '2027-01-05')['state'], 'search', 'Nouvelle recherche après un ancien stage');
$concurrent = $next;
$concurrent['search'] = '2026-12-28';
expect(Calendar::phase([$concurrent, ...$calendar], '2027-01-03')['state'], 'daily', 'Stage en cours prioritaire sur une autre recherche');
expect(Calendar::phase(array_reverse([...$calendar, $next]), '2027-01-05')['state'], 'search', 'Ordre de saisie indépendant du parcours');

$search = ['name' => 'Recherche', 'search' => '2026-09-14', 'signed' => '', 'start' => '', 'end' => '', 'days' => [1,2,3,4,5], 'absences' => []];
$sent = [];
foreach (['2026-09-14','2026-09-21','2026-10-05','2026-10-19','2026-11-02'] as $date) {
    $sent[] = ['kind' => 'search', 'period_start' => $date];
}
$summary = Progress::summary([$search], $sent, '2026-11-20');
expect([$summary['received'], $summary['total'], $summary['unsubmitted'], $summary['late_research']], [5,10,5,4], '5 rapports sur 10 semaines : semaine courante non en retard');
expect(Progress::ratio($summary), '5 rapports transmis / 10 semaines de recherche', 'Ratio lisible');
$summary = Progress::summary([$search], $sent, '2026-11-23');
expect([$summary['total'], $summary['late_research']], [11,5], 'Lundi : nouvelle semaine et retard de la semaine passée');
$found = $search;
$found['signed'] = '2026-11-16';
expect(Progress::summary([$found], $sent, '2026-11-23')['total'], 9, 'Stage trouvé le lundi : aucun CR de recherche pour cette semaine');
$found['signed'] = '2026-11-18';
$summary = Progress::summary([$found], $sent, '2026-12-10');
expect([$summary['received'], $summary['total'], $summary['late_research']], [5,10,5], 'Stage trouvé mercredi : dernière semaine due et anciens retards conservés');
$search['absences'] = ['2026-11-16','2026-11-17','2026-11-18','2026-11-19','2026-11-20'];
expect(Progress::summary([$search], $sent, '2026-11-20')['total'], 9, 'Semaine entière absente exclue du dénominateur');
expect(Progress::summary([$found,$found], [...$sent, ['kind'=>'search','period_start'=>'2025-01-06']], '2026-11-23')['received'], 5, 'Périodes superposées et CR hors calendrier ne gonflent pas le ratio');
$weekend = $found;
$weekend['search'] = '2026-11-21';
$weekend['signed'] = '2026-11-23';
expect(Progress::summary([$weekend], [], '2026-11-24')['total'], 0, 'Recherche limitée au week-end sans rapport hebdomadaire attendu');
$summary = Progress::summary($calendar, $reports, '2027-01-05');
expect(array_keys($summary['late']), ['daily:2026-12-31'], 'CRA manquant ancien en retard, CRA de semaine courante à rendre');
expect(Checklist::available($search), false, 'Dossier indisponible avant stage trouvé');
$found['checklist'] = ['gestage'=>true, 'downloaded'=>true, 'teacher'=>true, 'company'=>false, 'student'=>true];
expect(array_keys(Checklist::remaining($found)), ['company'], 'Chaque signature reste indépendante');
expect(Checklist::summary($found), 'À faire : Convention signée par l’entreprise · 2/3 signatures', 'Prochaine étape et nombre de signatures');
$found['checklist']['company'] = true;
expect(Checklist::summary($found), 'Dossier complet · 3 signatures obtenues', 'Dossier complété');
foreach (['2026-11-24 10:00', '2026-11-27 07:59', '2026-11-28 09:00', '2026-11-30 07:59'] as $date) {
    expect(Reminders::window(new DateTimeImmutable($date, wp_timezone())), null, 'Pas de rappel hors créneau : ' . $date);
}
expect(Reminders::window(new DateTimeImmutable('2026-11-27 08:00', wp_timezone())),
    ['type'=>'friday','week'=>'2026-11-23','through'=>'2026-11-27'], 'Vendredi : semaine courante sans journées futures');
expect(Reminders::window(new DateTimeImmutable('2026-11-30 08:00', wp_timezone())),
    ['type'=>'monday','week'=>'2026-11-23','through'=>'2026-11-29'], 'Lundi : semaine terminée');
expect(Reminders::window(new DateTimeImmutable('2027-03-29 06:00 UTC'))['type'], 'monday', 'Heure locale après passage à l’heure d’été');
expect(Reminders::window(new DateTimeImmutable('2026-10-26 06:00 UTC')), null, 'Heure locale après passage à l’heure d’hiver');
