<?php
use Mawiblah\Subscribers;
use Mawiblah\Templates;
?>
<section>
    <h2><?= __('Subscriber Growth (Last 12 Months)', 'mawiblah'); ?></h2>
    <div class="graph-wrap">
        <?php
        $growthStats = Subscribers::getSubscriberGrowthStats(12);
        
        $dataForDisplay = [
            __('New Subscribers', 'mawiblah') => array_values($growthStats)
        ];
        
        $dataForDisplay['__labels'] = array_keys($growthStats);
        $dataForDisplay['__caption'] = __('Each column is one month; the newest is on the right.', 'mawiblah');
        Templates::loadTemplate('campaign/bar-graph.php', $dataForDisplay);
        ?>
    </div>
    
    <?php 
    $headers = [__('Month', 'mawiblah'), __('New Subscribers', 'mawiblah')];
    $tableData = [];
    foreach ($growthStats as $month => $count) {
        $tableData[] = [$month, $count];
    }
    $tableData = array_reverse($tableData);
    
    ?>
    <div class="graph-wrap">
        <?php Templates::renderTable($headers, $tableData); ?>
    </div>
</section>