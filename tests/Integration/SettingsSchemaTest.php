<?php

namespace Mawiblah\Tests\Integration;

use Mawiblah\Settings;
use WP_UnitTestCase;

/**
 * The settings page offers what the getters read.
 *
 * A select only offers the values in config/settings.json, and a stored value that is not
 * among them reads back as the field's default. When the reCAPTCHA choices were copied onto
 * the open-tracking field (1.0.40), "enabled" stopped being one of its options and open
 * tracking could no longer be switched on.
 */
class SettingsSchemaTest extends WP_UnitTestCase
{
    public function tearDown(): void
    {
        delete_option('_mawiblah-open-tracking-enabled');
        parent::tearDown();
    }

    public function testOpenTrackingOffersEnabled(): void
    {
        $this->assertSame(['disabled', 'enabled'], array_keys($this->options('open-tracking-enabled')));
    }

    public function testOpenTrackingCanBeSwitchedOn(): void
    {
        update_option('_mawiblah-open-tracking-enabled', 'enabled');
        $this->assertTrue(Settings::openTrackingEnabled());

        update_option('_mawiblah-open-tracking-enabled', 'disabled');
        $this->assertFalse(Settings::openTrackingEnabled());
    }

    /** The options of a field in config/settings.json, by field id. */
    private function options(string $fieldId): array
    {
        $schema = json_decode((string) file_get_contents(MAWIBLAH_PLUGIN_DIR . '/config/settings.json'), true);

        foreach ($schema['sections'] as $section) {
            foreach ($section['fields'] ?? [] as $field) {
                if (($field['id'] ?? '') === $fieldId) {
                    return (array) ($field['options'] ?? []);
                }
            }
        }

        $this->fail("No field {$fieldId} in config/settings.json.");
    }
}
