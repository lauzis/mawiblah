<?php
use Mawiblah\Campaigns;
use Mawiblah\Templates;

/*
 * Which weekday to send on: the campaigns of the last twelve, grouped by the
 * day they went out, each counted by its own clicks per 100 e-mails sent.
 * (Clicks by the day they happen cannot answer it: most come in the first
 * 24 hours, so the busiest day is just the send day.)
 */
$bySendDay = Campaigns::getClickRateBySendWeekday(12);
?>
        <section>
            <h2><?= esc_html__('Clicks per 100 e-mails, by the weekday the campaign was sent (last 12 campaigns)', 'mawiblah'); ?></h2>
            <?php
            $series = __('Clicks per 100 e-mails', 'mawiblah');
            $dataForBarGraph = [$series => [], '__labels' => []];
            $headers = [__('Send day', 'mawiblah'), __('Campaigns', 'mawiblah'), __('Clicks per 100 e-mails', 'mawiblah')];
            $tableData = [];

            foreach ($bySendDay as $day => $row) {
                $label = Templates::getDayTranslation($day);
                $dataForBarGraph[$series][] = $row['rate'];
                $dataForBarGraph['__labels'][] = sprintf(
                    /* translators: 1: weekday, 2: number of campaigns sent that day */
                    _n('%1$s (%2$d campaign)', '%1$s (%2$d campaigns)', $row['campaigns'], 'mawiblah'),
                    $label,
                    $row['campaigns']
                );
                $tableData[] = [$label, $row['campaigns'], $row['campaigns'] ? $row['rate'] : '—'];
            }
            $dataForBarGraph['__caption'] = __('A day with no campaign sent on it shows 0. With one or two campaigns per day, a single good or bad month moves the bar a lot.', 'mawiblah');
            ?>

            <div class="graph-wrap">
                <?php Templates::loadTemplate('campaign/bar-graph.php', $dataForBarGraph); ?>
            </div>
            <div class="graph-wrap">
                <?php Templates::renderTable($headers, $tableData); ?>
            </div>
        </section>
