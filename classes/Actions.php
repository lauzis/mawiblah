<?php

namespace Mawiblah;

use Mawiblah\Campaigns;
use Mawiblah\Templates;

class Actions
{

    /** Registers WordPress dashboard widgets via the wp_dashboard_setup action. */
    public static function init()
    {
        add_action('wp_dashboard_setup', [self::class, 'registerDashboardWidget']);
    }

    /** Registers the campaign stats and activity rating widgets on the WordPress dashboard. */
    public static function registerDashboardWidget()
    {
        wp_add_dashboard_widget(
            'mawiblah_dashboard_widget',
            esc_html__('Mawiblah - Campaign stats', 'mawiblah'),
            [self::class, 'renderDashboardWidget']
        );

        wp_add_dashboard_widget(
            'mawiblah_activity_rating_widget',
            esc_html__('Mawiblah - Clicks by send day', 'mawiblah'),
            [self::class, 'renderActivityRatingWidget']
        );
    }

    /** Renders the campaign stats bar chart (sent, unique visitors, links opened) for the last 3 campaigns. */
    public static function renderDashboardWidget()
    {
        $data = Campaigns::getDataForDashBoard(3);

        $dataForDisplay = [
            __('Emails sent', 'mawiblah') => $data[Campaigns::STAT_SENT],
            __('Unique visitors', 'mawiblah') => $data[Campaigns::STAT_UNIQUE_USERS],
            __('Links opened', 'mawiblah') => $data[Campaigns::STAT_LINKS_CLICKED],
        ];
        $dataForDisplay['__labels'] = Campaigns::getLastCampaignLabels(3);
        $dataForDisplay['__caption'] = __('Each column is one campaign, by its send date; the newest is on the left.', 'mawiblah');
        Templates::loadTemplate('campaign/bar-graph.php', $dataForDisplay);
    }

    /**
     * Clicks per 100 e-mails, by the weekday the campaign was sent (last 12).
     *
     * It used to divide all clicks on a weekday by the campaigns started on
     * it. Most clicks come within a day of the send, so that measured the send
     * day, and one large campaign made its weekday look best.
     */
    public static function renderActivityRatingWidget()
    {
        $series = __('Clicks per 100 e-mails', 'mawiblah');
        $dataForBarGraph = [$series => [], '__labels' => []];

        foreach (Campaigns::getClickRateBySendWeekday(12) as $day => $row) {
            $dataForBarGraph[$series][] = $row['rate'];
            $dataForBarGraph['__labels'][] = Templates::getDayTranslation($day) . ' (' . $row['campaigns'] . ')';
        }
        $dataForBarGraph['__caption'] = __('By the weekday the campaign was sent; in brackets, how many campaigns.', 'mawiblah');

        Templates::loadTemplate('campaign/bar-graph.php', $dataForBarGraph);
    }
}
