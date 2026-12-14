<?php

namespace Mawiblah\Tests\Integration;

use Lauzis\WpPackages\Testing\LanguageFixture as F;
use Mawiblah\Campaigns;
use Mawiblah\ShortCodes;
use WP_UnitTestCase;

/**
 * A campaign's language and the "new posts in this language" send condition,
 * the same on a site with WPML, with Polylang or with neither.
 * Run per translation plugin: LANG_BACKEND=wpml|polylang|none.
 */
class LanguageTest extends WP_UnitTestCase
{
    private bool $multilingual;

    private int $campaignId;

    public function setUp(): void
    {
        parent::setUp();

        F::reset(['lv' => 'lv', 'en' => 'en_US', 'ru' => 'ru_RU'], 'lv');
        $this->multilingual = 'none' !== (getenv('LANG_BACKEND') ?: 'none');

        $this->campaignId = Campaigns::addCampaign('PHPUnit Language Campaign', 'Subject', 'Title', 'Content', [], 'test-template');
        F::post($this->campaignId, 'ru', Campaigns::postType());
    }

    public function testACampaignHasItsLanguage(): void
    {
        $this->assertSame($this->multilingual ? 'ru' : '', Campaigns::language($this->campaignId));
    }

    public function testNotTheLanguageBeingViewed(): void
    {
        F::$current = 'en';

        $this->assertSame($this->multilingual ? 'ru' : '', Campaigns::language($this->campaignId));
    }

    public function testACampaignTheTranslationPluginDoesNotKnowHasNone(): void
    {
        $other = Campaigns::addCampaign('PHPUnit Unknown Language', 'Subject', 'Title', 'Content', [], 'test-template');

        $this->assertSame('', Campaigns::language($other));
    }

    public function testOnlyANewPostInTheCampaignLanguageCounts(): void
    {
        update_post_meta($this->campaignId, 'campaignFinished', time() - 2 * DAY_IN_SECONDS);
        F::post($this->publishPostAgo(DAY_IN_SECONDS), 'en');

        $this->assertSame(
            $this->multilingual ? '' : 'yes',
            ShortCodes::weHaveNewPostsSinceLastSentOut(['campaign_id' => $this->campaignId, 'lang' => 'ru']),
            'An English post is not news for a Russian campaign.'
        );

        F::post($this->publishPostAgo(HOUR_IN_SECONDS), 'ru');

        $this->assertSame('yes', ShortCodes::weHaveNewPostsSinceLastSentOut(['campaign_id' => $this->campaignId, 'lang' => 'ru']));
    }

    public function testAnyLanguageCountsWithoutLang(): void
    {
        update_post_meta($this->campaignId, 'campaignFinished', time() - 2 * DAY_IN_SECONDS);
        F::post($this->publishPostAgo(DAY_IN_SECONDS), 'en');

        $this->assertSame('yes', ShortCodes::weHaveNewPostsSinceLastSentOut(['campaign_id' => $this->campaignId, 'lang' => 'all']));
    }

    public function testNothingNewIsNothing(): void
    {
        F::post($this->publishPostAgo(3 * DAY_IN_SECONDS), 'ru');
        update_post_meta($this->campaignId, 'campaignFinished', time() - 2 * DAY_IN_SECONDS);

        $this->assertSame('', ShortCodes::weHaveNewPostsSinceLastSentOut(['campaign_id' => $this->campaignId, 'lang' => 'ru']));
    }

    public function testARunCopySpeaksItsSourceCampaignsLanguage(): void
    {
        $run = Campaigns::addCampaign('PHPUnit Run Copy', 'Subject', 'Title', 'Content', [], 'test-template');
        update_post_meta($run, Campaigns::RUN_SOURCE_META, $this->campaignId);

        $this->assertSame($this->multilingual ? 'ru' : '', Campaigns::language($run));
    }

    public function testALetterIsBuiltInItsCampaignsLanguage(): void
    {
        F::$current = 'en';
        add_shortcode('phpunit_lang', static fn() => \Lauzis\WpPackages\I18n\Language::current());

        $html = \Mawiblah\Templates::renderWithCampaign('[phpunit_lang]', $this->campaignId);

        if ($this->multilingual) {
            $this->assertSame('ru', $html, 'Built from an English admin screen, a Russian letter is still Russian.');
            $this->assertSame('en', \Lauzis\WpPackages\I18n\Language::current(), 'The screen is back in its own language.');
        } else {
            $this->assertSame(\Lauzis\WpPackages\I18n\Language::current(), $html);
        }

        remove_shortcode('phpunit_lang');
    }

    private function publishPostAgo(int $seconds): int
    {
        return self::factory()->post->create([
            'post_status' => 'publish',
            'post_date'   => gmdate('Y-m-d H:i:s', time() - $seconds + (int) (get_option('gmt_offset') * HOUR_IN_SECONDS)),
        ]);
    }
}
