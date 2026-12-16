<h2><?= (isset($campaign) && $campaign->id) ? 'Update campaign' : 'Create campaign' ?></h2>

<div class="flex ">
    <div class="flex-column">
        <form action="<?= \Mawiblah\Helpers::generatePluginUrl(['action' => 'save-campaign']); ?>" method="POST" class="create-campaign-form">
            <?php if (isset($campaign) && $campaign->id): ?>
                <input type="hidden" name="campaignPostId" value="<?= $campaign->id ?>">
            <?php endif; ?>
            <label for="title">Title</label>
            <input type="text" name="title" id="title" value="<?= isset($campaign) ? esc_attr($campaign->post_title) : ''; ?>">

            <label for="subject">Subject</label>
            <input type="text" name="subject" id="subject" value="<?= isset($campaign) ? esc_attr($campaign->subject) : ''; ?>">

            <label for="contentTitle">Content Title</label>
            <input type="text" name="contentTitle" id="contentTitle" value="<?= isset($campaign) ? esc_attr($campaign->contentTitle) : ''; ?>" />

            <label for="content">Content</label>
            <textarea name="content" id="content"><?= isset($campaign) ? esc_textarea($campaign->post_content) : ''; ?></textarea>

            <label for="template">Template</label>
            <select name="template" id="template">
                <?php $templates = \Mawiblah\Templates::getArrayOfEmailTemplates(); ?>
                <?php foreach ($templates as $value => $label): ?>
                    <?php $selected = ''; ?>
                    <?php if (isset($campaign) && $campaign->template === $value) {
                        $selected = 'selected';
                    } ?>
                    <option value="<?= esc_attr($value) ?>" <?= $selected ?>>
                        <?= esc_html($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="audiences">Audiences</label>
            <?php
                $audiences = \Mawiblah\Subscribers::getAllAudiences();
            ?>
            <select name="audiences[]" id="audiences" multiple>
                <?php foreach ($audiences as $audience): ?>
                    <?php $selected = ''; ?>
                    <?php if (isset($campaign) && is_array($campaign->audiences) && in_array($audience->term_id, $campaign->audiences)) {
                        $selected = 'selected';
                    } ?>
                    <option <?= $selected ?> value="<?= esc_attr($audience->term_id) ?>">
                        <?= esc_html($audience->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <input type="submit" value="<?= (isset($campaign) && $campaign->id) ? 'Update' : 'Create' ?>">
        </form>
    </div>
    <div class="flex-column flex-grow">
        <div id="mawiblah-preview">

        </div>
    </div>
</div>

<?php if (isset($campaign) && $campaign->id): ?>
    <?php
    \Mawiblah\Templates::loadTemplate('stats/styles.php', []);
    
    $rawStats = \Mawiblah\Campaigns::getStatsForCampaign($campaign);
    $conversionStats = \Mawiblah\Campaigns::getConversionStatsForCampaign($campaign);
    
    $campaignData = [
        'campaign' => $campaign,
        'title' => $campaign->post_title,
        'stats' => $rawStats
    ];
    
    $conversionData = [
        'campaign' => $campaign,
        'title' => $campaign->post_title,
        'stats' => $conversionStats
    ];
    ?>
    
    <div class="wrap mawiblah" style="margin-top: 40px;">
        <h2>Campaign Statistics</h2>
        <?php \Mawiblah\Templates::loadTemplate('stats/campaign-raw.php', $campaignData); ?>
        <?php \Mawiblah\Templates::loadTemplate('stats/campaign-conversion.php', $conversionData); ?>
        <?php \Mawiblah\Templates::loadTemplate('stats/last-links.php', $campaignData); ?>
        <?php \Mawiblah\Templates::loadTemplate('stats/last-delay.php', $campaignData); ?>
        <?php \Mawiblah\Templates::loadTemplate('stats/last-days.php', $campaignData); ?>
        <?php \Mawiblah\Templates::loadTemplate('stats/last-hours.php', $campaignData); ?>
    </div>
<?php endif; ?>
