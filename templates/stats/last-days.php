<?php
use Mawiblah\Campaigns;
use Mawiblah\Templates;

$campaignTitle = $data['title'];
$lastCampaign = $data['campaign'];
?>
    <?php if ($campaignTitle): ?>
        <section>
            <h2><?= esc_html($campaignTitle) ?> - <?= __('Active days', 'mawiblah'); ?></h2>
            <?php
                $activeDays = Campaigns::getClickTimesByDayOfWeek($lastCampaign->id, (int) ($data['from'] ?? 0), (int) ($data['to'] ?? 0));
                $dataForBarGraph = [];
                $dataForBarGraph[__('Weekdays', 'mawiblah')] = [];
                $headers=[__('Day', 'mawiblah'), __('Count', 'mawiblah')];
                $tableData = [];

                foreach($activeDays as $day=>$count) {
                    $dataForBarGraph[__('Weekdays', 'mawiblah')][] = $count;
                    $tableData[] = [Templates::getDayTranslation($day), $count];
                }
            ?>

            <?php $dataForBarGraph['__labels'] = array_map([Templates::class, 'getDayTranslation'], array_keys($activeDays)); ?>
            <div class="graph-wrap">
                <?php Templates::loadTemplate('campaign/bar-graph.php', $dataForBarGraph); ?>
            </div>
            <div class="graph-wrap">
                <?php
                Templates::renderTable($headers, $tableData);
                ?>
            </div>

        </section>
    <?php endif; ?>