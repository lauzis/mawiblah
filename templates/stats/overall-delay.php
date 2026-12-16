<?php
use Mawiblah\Campaigns;
use Mawiblah\Templates;

/* How long after the send people still click: share of each campaign's clicks
   per day after sending, averaged over the last twelve campaigns. */
$shares = Campaigns::getClickDelayShares(12);
$labels = Campaigns::clickDelayLabels();
?>
        <section>
            <h2><?= esc_html__('When clicks come, days after sending (last 12 campaigns)', 'mawiblah'); ?></h2>
            <?php
            $series = __('% of clicks', 'mawiblah');
            $dataForBarGraph = [
                $series => $shares,
                '__labels' => $labels,
                '__caption' => __('Each campaign counts the same, whatever its size. Days are calendar days: "Same day" is the day the send started.', 'mawiblah'),
            ];
            $tableData = [];
            $cumulative = 0.0;
            foreach ($shares as $i => $share) {
                $cumulative += $share;
                $tableData[] = [$labels[$i], $share . ' %', round($cumulative, 1) . ' %'];
            }
            ?>
            <div class="graph-wrap">
                <?php Templates::loadTemplate('campaign/bar-graph.php', $dataForBarGraph); ?>
            </div>
            <div class="graph-wrap">
                <?php Templates::renderTable([__('When', 'mawiblah'), __('Share of clicks', 'mawiblah'), __('By then', 'mawiblah')], $tableData); ?>
            </div>
        </section>
