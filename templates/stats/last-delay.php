<?php
use Mawiblah\Campaigns;
use Mawiblah\Templates;

$campaignTitle = $data['title'];
$lastCampaign = $data['campaign'];
?>
    <?php if ($campaignTitle && $lastCampaign): ?>
        <section>
            <h2><?= esc_html($campaignTitle) ?> - <?= esc_html__('When clicks came, days after sending', 'mawiblah'); ?></h2>
            <?php
            $counts = Campaigns::getClickDelayCounts($lastCampaign);
            $labels = Campaigns::clickDelayLabels();
            $total = array_sum($counts);
            $dataForBarGraph = [__('Clicks', 'mawiblah') => $counts, '__labels' => $labels];
            $tableData = [];
            $cumulative = 0;
            foreach ($counts as $i => $count) {
                $cumulative += $count;
                $tableData[] = [$labels[$i], $count, $total ? round($cumulative / $total * 100, 1) . ' %' : '—'];
            }
            ?>
            <div class="graph-wrap">
                <?php Templates::loadTemplate('campaign/bar-graph.php', $dataForBarGraph); ?>
            </div>
            <div class="graph-wrap">
                <?php Templates::renderTable([__('When', 'mawiblah'), __('Clicks', 'mawiblah'), __('By then', 'mawiblah')], $tableData); ?>
            </div>
        </section>
    <?php endif; ?>
