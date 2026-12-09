<?php
namespace Ouinpo\Suite\Modules\Internships;

defined('ABSPATH') || exit;

final class Views
{
    public static function phasePanel(array $phase, string $base): void
    {
        $period = $phase['period'];
        $titles = ['search' => 'Ma recherche de stage',
            'waiting' => 'Stage trouvé · en attente du début', 'daily' => 'Mon activité en entreprise',
            'finished' => 'Stage terminé', 'upcoming' => 'Ma prochaine période'];
        echo '<section class="stage-card"><h2>' . esc_html($titles[$phase['state']]) . '</h2>';
        if ($period) {
            echo '<p>' . esc_html($period['name']) . '</p>';
        }
        switch ($phase['state']) {
            case 'search':
                echo '<p>Consignez vos candidatures et transmettez votre bilan de recherche chaque semaine.</p>';
                break;
            case 'waiting':
                if (!$period['start']) {
                    echo '<p>Stage trouvé le ' . esc_html(mysql2date('d/m/Y', $period['signed'])) . '. Renseignez maintenant votre période en entreprise.</p>';
                }
                break;
            case 'daily':
                echo '<p>Rédigez votre CRA chaque jour. Votre enseignant relit les comptes rendus de la semaine.</p>';
                break;
            case 'finished':
                echo '<p>Retrouvez vos CRA et choisissez les activités à présenter dans votre bilan.</p>';
                break;
            case 'upcoming':
                if ($period['search']) {
                    echo '<p>Début de la recherche prévu le ' . esc_html(mysql2date('d/m/Y', $period['search'])) . '.</p>';
                }
                break;
        }
        if (!empty($period['start'])) {
            echo '<p>En entreprise du ' . esc_html(mysql2date('d/m/Y', $period['start'])) . ' au ' . esc_html(mysql2date('d/m/Y', $period['end'])) . '.</p>';
        }
        if ($phase['state'] === 'search' || ($phase['state'] === 'waiting' && !$period['start'])) {
            Calendar::progressForm($phase['period_id']);
        } else {
            echo '<a href="' . esc_url(add_query_arg('stage_tab', 'calendar', $base)) . '">Mettre à jour le calendrier</a>';
        }
        echo '</section>';
        Checklist::render(get_current_user_id(), $phase['period_id']);
    }

    public static function selection(): array
    {
        $date = Module::param($_GET, 'stage_date', current_datetime()->format('Y-m-d'));
        $kind = Module::param($_GET, 'stage_kind');
        if ($kind === '') {
            if (!Reports::period('daily', $date)) {
                return ['', null];
            }
            $calendar = Records::get(get_current_user_id(), 'calendar')['data'];
            $phase = Calendar::phase($calendar, $date);
            $kind = in_array($phase['state'], ['search', 'daily'], true) ? $phase['state'] : '';
        }
        return [$kind, $kind === '' ? $date : Reports::period($kind, $date)];
    }

    public static function filters(string $base, string $kind, string $period): void
    {
        // GET forms replace the query string, including page_id on sites using plain permalinks.
        wp_parse_str((string) wp_parse_url($base, PHP_URL_QUERY), $query);
        ?>
        <form method="get" action="<?php echo esc_url($base); ?>" class="stage-filters">
            <?php foreach ($query as $name => $value): ?>
                <input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>">
            <?php endforeach; ?>
            <input type="hidden" name="stage_kind" value="<?php echo esc_attr($kind); ?>">
            <label><?php echo $kind === 'search' ? 'Semaine contenant le' : 'Journée du CRA'; ?>
                <input type="date" name="stage_date" required value="<?php echo esc_attr($period); ?>" max="<?php echo esc_attr(current_datetime()->format('Y-m-d')); ?>">
            </label>
            <button class="button" type="submit">Afficher</button>
        </form>
        <?php
    }

    public static function history(string $base, int $student, string $kind, string $period, bool $archive = false): void
    {
        $pageKey = 'stage_history_' . $kind;
        $page = min(100000, max(1, (int) Module::param($_GET, $pageKey, Module::param($_GET, 'stage_history', '1'))));
        $rows = Reports::history($student, $kind, $page);
        $pagination = $archive ? add_query_arg('stage_tab', 'history', $base)
            : add_query_arg(['stage_kind' => $kind, 'stage_date' => $period], $base);
        $base = add_query_arg(['stage_kind' => $kind, 'stage_date' => $period], $base);
        ?>
        <section class="stage-history">
            <h3>Historique · <?php echo esc_html(Reports::KINDS[$kind]); ?></h3>
            <?php if (!$rows): ?>
                <p>Aucun compte rendu sur cette page.</p>
            <?php else: ?>
                <ul>
                    <?php foreach (array_slice($rows, 0, Reports::PAGE_SIZE) as $row): ?>
                        <li><a href="<?php echo esc_url(add_query_arg('stage_date', $row['period_start'], $base)); ?>"><?php echo esc_html(Reports::label($kind, $row['period_start'])); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($page > 1): ?>
                <a href="<?php echo esc_url(add_query_arg($pageKey, $page - 1, $pagination)); ?>">Plus récents</a>
            <?php endif; ?>
            <?php if (count($rows) > Reports::PAGE_SIZE): ?>
                <a href="<?php echo esc_url(add_query_arg($pageKey, $page + 1, $pagination)); ?>">Plus anciens</a>
            <?php endif; ?>
        </section>
        <?php
    }

    public static function gallery(int $report, bool $editable): void
    {
        $images = Reports::images($report);
        if (!$images) {
            return;
        }
        ?>
        <div class="stage-gallery">
            <?php foreach ($images as $image): ?>
                <figure>
                    <a href="<?php echo esc_url(Screenshots::url((int) $image['id'])); ?>" target="_blank" rel="noopener">
                        <img src="<?php echo esc_url(Screenshots::url((int) $image['id'])); ?>" alt="<?php echo esc_attr('Agrandir ' . $image['filename']); ?>" loading="lazy">
                    </a>
                    <figcaption><?php echo esc_html($image['filename']); ?></figcaption>
                    <?php if ($editable): ?>
                        <label><input type="checkbox" name="stage_remove[]" value="<?php echo (int) $image['id']; ?>"> Retirer cette capture</label>
                    <?php endif; ?>
                </figure>
            <?php endforeach; ?>
        </div>
        <?php
    }
}
