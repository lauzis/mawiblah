<?php

namespace Mawiblah;

class Subscribers
{

    // exampel http://gudlenieks.test/?utm_source=email&utm_medium=email&utm_campaign=monthly-email&mawiblahId=%7BmawiblahId%7D&unsubscribe=%7Bemail%7D
    /** Registers the subscriber post type, ensures default audiences exist, and adds admin meta boxes. */
    public static function init()
    {
        self::registerPostType();
        self::ensureDefaultAudiences();
        add_action('add_meta_boxes', [self::class, 'addMetaBoxes']);
    }

    /** Creates the Unsubed and Testers audiences if they do not already exist. */
    public static function ensureDefaultAudiences(): void
    {
        self::unsubedAudience();
        self::testerAudience();
        self::failingEmailAudience();
    }

    /** Registers the subscriber metadata meta box on the subscriber edit screen. */
    public static function addMetaBoxes()
    {

        add_meta_box(
            'mawiblahMetadata', // Unique ID for the meta box
            'Metadata',               // Title of the meta box
            [self::class, 'renderMetaData'], // Callback function to render the content
            self::postType(),         // Post type where the meta box will appear
            'normal',                 // Context (normal, side, advanced)
            'default'                 // Priority
        );
    }

    /**
     * Renders the subscriber metadata meta box content in the WP admin.
     *
     * @param \WP_Post $post The subscriber post being edited.
     */
    public static function renderMetaData($post)
    {
        $metadata = self::getMetaData($post->ID);
        echo '<div>';
        echo '<h3>Meta data</h3>';
        foreach ($metadata as $key => $value) {
            echo '<p><strong>' . esc_html($key) . ':</strong> ' . esc_html($value) . '</p>';
        }
        echo '</div>';

        // Opens section: total opens and per-campaign open timestamps.
        $allMeta = get_post_meta($post->ID);
        $openEntries = [];
        foreach ($allMeta as $key => $values) {
            if (strncmp($key, 'opened_', 7) === 0) {
                $campaignPostId = (int) substr($key, 7);
                $timestamp      = (int) ($values[0] ?? 0);
                $campaign       = \Mawiblah\Campaigns::getCampaignById($campaignPostId);
                $campaignLabel  = $campaign ? esc_html($campaign->post_title) . ' (#' . $campaignPostId . ')' : '#' . $campaignPostId;
                $openEntries[]  = ['label' => $campaignLabel, 'time' => $timestamp];
            }
        }

        $totalOpens = count($openEntries);
        echo '<div>';
        echo '<h3>' . esc_html__('Opens', 'mawiblah') . '</h3>';
        echo '<p><strong>' . esc_html__('Total opens (unique campaigns)', 'mawiblah') . ':</strong> ' . esc_html($totalOpens) . '</p>';
        if ($openEntries) {
            echo '<table><thead><tr><th>' . esc_html__('Campaign', 'mawiblah') . '</th><th>' . esc_html__('Opened at', 'mawiblah') . '</th></tr></thead><tbody>';
            foreach ($openEntries as $entry) {
                $formattedTime = $entry['time'] ? esc_html(date_i18n('Y-m-d H:i:s', $entry['time'])) : '—';
                echo '<tr><td>' . esc_html($entry['label']) . '</td><td>' . $formattedTime . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }

    /** Returns the custom post type slug for subscribers. */
    public static function postType()
    {
        return MAWIBLAH_POST_TYPE_PREFIX . 'subscriber';
    }

    /** Registers the subscriber custom post type and its audience taxonomy with WordPress. */
    public static function registerPostType()
    {

        $labels = [
            'name' => _x('Subscribers', 'Post type general name', 'mawiblah'),
            'singular_name' => _x('Subscriber', 'Post type singular name', 'mawiblah'),
            'menu_name' => _x('Subscribers', 'Admin Menu text', 'mawiblah'),
            'name_admin_bar' => _x('Subscriber', 'Add New on Toolbar', 'mawiblah'),
            'add_new' => __('Add New', 'mawiblah'),
            'add_new_item' => __('Add New Subscriber', 'mawiblah'),
            'new_item' => __('New Subscriber', 'mawiblah'),
            'edit_item' => __('Edit Subscriber', 'mawiblah'),
            'view_item' => __('View Subscriber', 'mawiblah'),
            'all_items' => __('All Subscribers', 'mawiblah'),
            'search_items' => __('Search Subscribers', 'mawiblah'),
            'parent_item_colon' => __('Parent Subscribers:', 'mawiblah'),
            'not_found' => __('No subscribers found.', 'mawiblah'),
            'not_found_in_trash' => __('No subscribers found in Trash.', 'mawiblah'),
            'featured_image' => _x('Subscriber Cover Image', 'Overrides the “Featured Image” phrase for this post type. Added in 4.3', 'mawiblah'),
            'set_featured_image' => _x('Set cover image', 'Overrides the “Set featured image” phrase for this post type. Added in 4.3', 'mawiblah'),
            'remove_featured_image' => _x('Remove cover image', 'Overrides the “Remove featured image” phrase for this post type. Added in 4.3', 'mawiblah'),
            'use_featured_image' => _x('Use as cover image', 'Overrides the “Use as featured image” phrase for this post type. Added in 4.3', 'mawiblah'),
            'archives' => _x('Subscriber archives', 'The post type archive label used in nav menus. Default “Post Archives”. Added in 4.4', 'mawiblah'),
            'insert_into_item' => _x('Insert into subscriber', 'Overrides the “Insert into post”/“Insert into page” phrase (used when inserting media into a post). Added in 4.4', 'mawiblah'),
            'uploaded_to_this_item' => _x('Uploaded to this subscriber', 'Overrides the “Uploaded to this post”/“Uploaded to this page” phrase (used when viewing media attached to a post). Added in 4.4', 'mawiblah'),
            'filter_items_list' => _x('Filter subscribers list', 'Screen reader text for the filter links heading on the post type listing screen. Default “Filter posts list”/“Filter pages list”. Added in 4.4', 'mawiblah'),
            'items_list_navigation' => _x('Subscribers list navigation', 'Screen reader text for the pagination heading on the post type listing screen. Default “Posts list navigation”/“Pages list navigation”. Added in 4.4', 'mawiblah'),
            'items_list' => _x('Subscribers list', 'Screen reader text for the items list heading on the post type listing screen. Default “Posts list”/“Pages list”. Added in 4.4', 'mawiblah'),
        ];

        $args = [
            'labels'          => $labels,
            'public'          => false,
            'publicly_queryable' => false,
            'show_ui'         => true,
            'show_in_menu'    => false,
            'query_var'       => true,
            'rewrite'         => ['slug' => 'mawiblah-subscriber'],
            'capability_type' => 'post',
            'has_archive'     => false,
            'hierarchical'    => false,
            'menu_position'   => null,
            'menu_icon'       => 'dashicons-groups',
            'supports'        => ['title'],
        ];

        register_post_type(Subscribers::postType(), $args);

        // Register custom taxonomy
        $taxonomy_labels = [
            'name' => _x('Subscriber Audiences', 'taxonomy general name', 'mawiblah'),
            'singular_name' => _x('Subscriber Audience', 'taxonomy singular name', 'mawiblah'),
            'search_items' => __('Search Subscriber Audiences', 'mawiblah'),
            'all_items' => __('All Subscriber Audiences', 'mawiblah'),
            'parent_item' => __('Parent Subscriber Audience', 'mawiblah'),
            'parent_item_colon' => __('Parent Subscriber Audience:', 'mawiblah'),
            'edit_item' => __('Edit Subscriber Audience', 'mawiblah'),
            'update_item' => __('Update Subscriber Audience', 'mawiblah'),
            'add_new_item' => __('Add New Subscriber Audience', 'mawiblah'),
            'new_item_name' => __('New Subscriber Category Name', 'mawiblah'),
            'menu_name' => __('Subscriber Audiences', 'mawiblah'),
        ];

        // Not public, and said explicitly: register_taxonomy() defaults public
        // to true, which gave every audience a front-end archive at
        // /subscriber-category/<slug>/ — a page listing how this site segments
        // the people who signed up to it, and one an SEO plugin will happily
        // put in the sitemap. Audiences are an admin-side grouping of a post
        // type that is itself not public.
        $taxonomy_args = [
            'hierarchical' => true,
            'labels' => $taxonomy_labels,
            'public' => false,
            'publicly_queryable' => false,
            'show_in_nav_menus' => false,
            'show_ui' => true,
            'show_admin_column' => true,
            'query_var' => false,
            'rewrite' => false,
        ];

        register_taxonomy(Subscribers::postType() . '_category', [Subscribers::postType()], $taxonomy_args);
    }

    /** Returns the map of subscriber meta keys and their default values. */
    public static function getMetaKeys()
    {
        return [
            'email' => [
                'key' => 'email',
                'default_value' => ''
            ],
            'subscriberHash' => [
                'key' => 'subscriberHash',
                'default_value' => ''
            ],
            'unsubToken' => [
                'key' => 'unsubToken',
                'default_value' => ''
            ],
            'unsubed' => [
                'key' => 'unsubed',
                'default_value' => ''
            ],
            'activity' => [
                'key' => 'activity',
                'default_value' => ''
            ],
            'activityTotal' => [
                'key' => 'activityTotal',
                'default_value' => ''
            ],
            'lastInteraction' => [
                'key' => 'lastInteraction',
                'default_value' => ''
            ],
            'firstInteraction' => [
                'key' => 'firstInteraction',
                'default_value' => null
            ]
        ];
    }

    /**
     * Attaches all subscriber meta fields to a WP_Post object.
     *
     * Lazily generates and persists a subscriberHash if one is not yet stored.
     *
     * @param object|null $post WP_Post instance to decorate.
     * @return object|null The decorated post, or null if $post was null.
     */
    public static function appendMeta($post)
    {
        if (!$post) {
            return null;
        }

        $post->id = $post->ID ?? $post->id;
        $post->email = get_post_meta($post->id, 'email', true);
        $post->subscriberHash = get_post_meta($post->id, 'subscriberHash', true);
        $post->unsubToken = get_post_meta($post->id, 'unsubToken', true);
        $post->unsubed        = get_post_meta($post->id, 'unsubed', true);
        $post->emailFailCount = (int) get_post_meta($post->id, 'email_fail_count', true);
        $post->activity = get_post_meta($post->id, 'activity', true) ?? 0;
        $post->activityTotal = get_post_meta($post->id, 'activityTotal', true) ?? 0;
        $post->lastInteraction = get_post_meta($post->id, 'lastInteraction', true) ?? date("Y-m-d H:i:s", 0);
        $post->firstInteraction = get_post_meta($post->id, 'firstInteraction', true) ?? null;

        if (!$post->subscriberHash) {
            $post->subscriberHash = Helpers::generateSubscriberHash($post->id);
            update_post_meta($post->id, 'subscriberHash', $post->subscriberHash);
        }

        // get_the_terms() answers false for a subscriber in no audience and a WP_Error
        // when the taxonomy is missing; isTester() iterates this, so it is always a list.
        $audiences = get_the_terms($post->id, Subscribers::postType() . '_category');
        $post->audiences = is_array($audiences) ? $audiences : [];

        return $post;
    }

    /**
     * Returns a flat map of all subscriber meta key-value pairs for a given post ID.
     *
     * @param int $postId Subscriber post ID.
     * @return array Map of meta key to meta value.
     */
    public static function getMetaData($postId)
    {
        $metaKeys = self::getMetaKeys();
        $metaData = [];
        foreach ($metaKeys as $key => $value) {
            $metaData[$key] = get_post_meta($postId, $key, true);
        }
        return $metaData;
    }

    /**
     * Finds a subscriber by email address.
     *
     * @param string $email Email address to look up.
     * @return object|null Subscriber object with meta attached, or null if not found.
     */
    public static function getSubscriber($email): object|null
    {
        $subscriber = get_posts([
            'post_type' => self::postType(),
            'meta_query' => [
                [
                    'key' => 'email',
                    'value' => $email,
                    'compare' => '='
                ]
            ]
        ]);;

        if (count($subscriber) > 0) {
            return self::appendMeta($subscriber[0]);
        }

        return null;
    }

    /**
     * Attaches meta fields to an audience term object.
     *
     * Lazily generates and stores the audienceHash (MD5 of term_id) if not yet present.
     *
     * @param object $audience WP_Term object to decorate.
     * @return object The decorated term with gravityFormsId, lastSyncDate, id, and audienceHash.
     */
    static function appendAudienceMeta($audience)
    {
        $audience->gravityFormsId = get_term_meta($audience->term_id, 'gravityFormsId', true);
        $audience->lastSyncDate = get_term_meta($audience->term_id, 'lastSyncDate', true);
        $audience->id = $audience->term_id;

        $audienceHash = get_term_meta($audience->term_id, 'audienceHash', true);
        if (!$audienceHash) {
            $audienceHash = Helpers::randomHash();
            add_term_meta($audience->term_id, 'audienceHash', $audienceHash, true);
        }
        $audience->audienceHash = $audienceHash;

        return $audience;
    }

    /**
     * Finds an audience term by its audienceHash.
     *
     * @param string $audienceHash MD5 audience hash.
     * @return object|null Audience term with meta, or null if not found.
     */
    public static function getAudienceByHash(string $audienceHash): ?object
    {
        $audiences = self::getAllAudiences();
        foreach ($audiences as $audience) {
            if ($audience->audienceHash === $audienceHash) {
                return $audience;
            }
        }
        return null;
    }

    /**
     * Returns a single audience term with meta attached, looked up by its term ID.
     *
     * @param int $audienceId Taxonomy term ID.
     * @return object|null Audience term with meta, or null if not found.
     */
    public static function getAudience($audienceId)
    {
        $audience = get_term($audienceId, Subscribers::postType() . '_category');

        if ($audience) {
            $audience = self::appendAudienceMeta((object)$audience);
            return $audience;
        }
        return null;
    }

    /**
     * Returns all subscriber audience terms, each decorated with meta (including audienceHash).
     *
     * System audiences (Unsubed, Testers) are included; callers that need only user-facing
     * audiences should filter them out.
     *
     * @return array Array of decorated audience term objects.
     */
    public static function getAllAudiences(): array
    {
        $audiences = get_terms([
            'taxonomy' => Subscribers::postType() . '_category',
            'hide_empty' => false,
        ]);

        if (is_wp_error($audiences) || empty($audiences)) {
            return [];
        }

        $result = [];
        foreach ($audiences as $audience) {
            $result[] = self::appendAudienceMeta((object)$audience);
        }

        return $result;
    }

    /**
     * Returns all subscribers belonging to a specific audience.
     *
     * @param int $audienceId Audience taxonomy term ID.
     * @return array Array of subscriber objects with meta attached.
     */
    public static function getSubscribersByAudience(int $audienceId): array
    {
        $args = [
            'post_type' => self::postType(),
            'posts_per_page' => -1,
            'tax_query' => [
                [
                    'taxonomy' => self::postType() . '_category',
                    'field' => 'term_id',
                    'terms' => $audienceId,
                ],
            ],
        ];

        $query = new \WP_Query($args);
        $subscribers = [];

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $subscriber = (object)[
                    'id' => get_the_ID(),
                    'post_title' => get_the_title(),
                ];
                $subscribers[] = self::appendMeta($subscriber);
            }
            wp_reset_postdata();
        }

        return $subscribers;
    }

    /**
     * Creates a new subscriber with the given email, or returns the existing one if the email already exists.
     *
     * @param string $email          Email address of the subscriber.
     * @param string $subscriberHash Optional pre-computed hash; auto-generated if empty.
     * @return object Subscriber object with meta attached.
     */
    public static function addSubscriber(string $email, string $subscriberHash = ""): object
    {
        $existing = self::getSubscriber($email);
        if ($existing) {
            return $existing;
        }

        $post_data = [
            'post_title'   => $email,
            'post_content' => '',
            'post_status'  => 'publish',
            'post_type'    => self::postType(),
        ];

        $post_id = wp_insert_post($post_data);

        if (!is_wp_error($post_id)) {
            // Save the email as a meta field
            update_post_meta($post_id, 'email', $email);
            
            if (empty($subscriberHash)) {
                $subscriberHash = Helpers::generateSubscriberHash($post_id);
            }
            update_post_meta($post_id, 'subscriberHash', $subscriberHash);
        }

        return self::getSubscriber($email);
    }

    /**
     * Returns the unsubscribe token for a subscriber, generating and persisting it if not yet set.
     *
     * The token is an MD5 of the subscriber's post ID and email address.
     *
     * @param string|int $subId    Subscriber post ID (or email if ID is unknown).
     * @param string     $subEmail Subscriber email, used for lookup when ID is unavailable.
     * @return string Unsubscribe token.
     */
    public static function getUnsubToken(string|int $subId, string $subEmail = "")
    {
        $id = $subId;
        if (!$id) {
            $sub = self::getSubscriber($subEmail);
            if ($sub) {
                $id = $sub->id;
            }
        }
        $unsubToken = get_post_meta($id, 'unsubToken', true);
        if (!$unsubToken) {
            $unsubToken = Helpers::randomHash();
            add_post_meta($id, 'unsubToken', $unsubToken);
        }
        return $unsubToken;

    }

    /**
     * Marks a subscriber as unsubscribed after validating their token.
     *
     * Sets the unsubed flag, stores the feedback, adds them to the Unsubed audience,
     * and records the unsubscribe timestamp.
     *
     * @param string $email      Subscriber email address.
     * @param string $unsubToken Token from the confirmation URL.
     * @param string $feedback   Optional feedback reason provided by the subscriber.
     * @return bool True on success, false if the token does not match.
     */
    public static function unsub($email, $unsubToken, $feedback)
    {
        $subscriber = self::getSubscriber($email);
        if ($subscriber->unsubToken === $unsubToken) {
            update_post_meta($subscriber->id, 'unsubed', true);
            update_post_meta($subscriber->id, 'unsubed_feedback', $feedback);
            update_post_meta($subscriber->id, 'unsub_time', time());
            
            // Add to Unsubed audience
            $audience = self::unsubedAudience();
            if ($audience && isset($audience->term_id)) {
                self::addSubscriberToAudience($subscriber->id, $audience->term_id);
            }
            
            return true;
        } else {
            return false;
        }
    }

    /**
     * Returns true if all given audience IDs exist as valid taxonomy terms.
     *
     * @param int[] $audiences Array of audience term IDs to validate.
     * @return bool False if the array is empty or any ID is not a valid term.
     */
    public static function validateAudiences(array $audiences): bool
    {
        if (empty($audiences)) {
            return false;
        }

        $allAudiences = self::getAllAudiences();
        $validAudienceIds = array_map(function($aud) {
            return $aud->term_id;
        }, $allAudiences);

        foreach ($audiences as $audienceId) {
            if (!in_array((int)$audienceId, $validAudienceIds)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Returns the audience term linked to a Gravity Forms form ID, creating it if needed.
     *
     * @param int    $gravityFormId The Gravity Forms form ID.
     * @param string $title         Title for a new audience if one needs to be created.
     * @param string $description   Description for a new audience.
     * @return object|null Audience term with meta, or null if not found and no title was provided.
     */
    public static function getGFAudience($gravityFormId, $title = "", $description = ""): object|null
    {
        $listOfTaxanomies = get_terms([
            'taxonomy' => Subscribers::postType() . '_category',
            'hide_empty' => false,
        ]);

        if (!empty($listOfTaxanomies)) {
            foreach ($listOfTaxanomies as $taxanomy) {
                $gfId = get_term_meta($taxanomy->term_id, 'gravityFormsId', true);
                if ((int)$gfId === (int)$gravityFormId) {
                    return self::appendAudienceMeta((object)$taxanomy);
                }
            }
        }

        if (!empty($title)) {

            return (object)self::createAudience($title, $description, $gravityFormId);
        }

        return null;
    }

    // to do check this return types...
    /**
     * Creates a new audience taxonomy term and optionally links it to a Gravity Forms form.
     *
     * @param string $title         Audience name.
     * @param string $description   Audience description.
     * @param int    $gravityFormsId Gravity Forms form ID to link (0 for none).
     * @return array|object|null New term data with meta, or null on failure.
     */
    public static function createAudience($title, $description, $gravityFormsId): array|object|null
    {
        $term = wp_insert_term($title, Subscribers::postType() . '_category', ['description' => $description]);
        if (!is_wp_error($term)) {
            add_term_meta($term['term_id'], 'gravityFormsId', $gravityFormsId);
        }
        return self::appendAudienceMeta((object)$term);
    }

    /**
     * Assigns a subscriber to an audience and syncs the unsubed meta flag when appropriate.
     *
     * Adding to the Unsubed audience also sets unsubed=true on the subscriber post.
     *
     * @param int $subscriberId Subscriber post ID.
     * @param int $audienceId   Audience taxonomy term ID.
     */
    public static function addSubscriberToAudience(int $subscriberId, int $audienceId): void
    {
        wp_set_post_terms($subscriberId, $audienceId, Subscribers::postType() . '_category', true);
        
        // Sync with unsubed meta
        $unsubedAudience = self::unsubedAudience();
        if ($unsubedAudience && $audienceId === $unsubedAudience->term_id) {
             update_post_meta($subscriberId, 'unsubed', true);
             if (!get_post_meta($subscriberId, 'unsub_time', true)) {
                 $lastInteraction = get_post_meta($subscriberId, 'lastInteraction', true);
                 $time = !empty($lastInteraction) ? (is_numeric($lastInteraction) ? $lastInteraction : strtotime($lastInteraction)) : time();
                 update_post_meta($subscriberId, 'unsub_time', $time);
             }
        }
    }

    /**
     * Returns true if the given email appears in the Mailchimp unsubscribed CSV import file.
     *
     * @param string $email Email address to check.
     * @return bool True if the email is in the Mailchimp unsub list, false otherwise.
     */
    public static function checkMailchimpUnsubedAudience($email): bool
    {
        // load file
        $mailchimpUnsubFile = MAWIBLAH_PLUGIN_DIR . '/mailchimp_audience/unsubed.csv';

        if (!file_exists($mailchimpUnsubFile)) {
            return false;
        }

        $file = fopen($mailchimpUnsubFile, "r");

        while (($data = fgetcsv($file)) !== FALSE) {
            if ($data[0] === $email) {
                return true;
            }
        }
        return false;
    }

    /** Returns the "Unsubed" system audience term, creating it if it does not exist. */
    public static function unsubedAudience()
    {
        $term = get_term_by('name', 'Unsubed', Subscribers::postType() . '_category');
        if (!$term) {
            $result = wp_insert_term('Unsubed', Subscribers::postType() . '_category');
            if (is_wp_error($result)) {
                return null;
            }
            $term = get_term($result['term_id'], Subscribers::postType() . '_category');
        }
        return $term;
    }

    /**
     * Returns true if a campaign email has already been sent to this subscriber.
     *
     * @param int $subscriberId   Subscriber post ID.
     * @param int $campaignPostId Campaign post ID.
     * @return bool
     */
    public static function isEmailSent(int $subscriberId, int $campaignPostId, bool $testMode = false): bool
    {
        $key  = $testMode ? 'sent_test_' . $campaignPostId : 'sent_' . $campaignPostId;
        $sent = get_post_meta($subscriberId, $key, true);

        return (bool) $sent;
    }

    /**
     * Returns true if the subscriber is flagged as a tester (either via meta or Testers audience membership).
     *
     * @param object $subscriber Subscriber object with meta and audiences attached.
     * @return bool
     */
    public static function isTester($subscriber): bool
    {
        $testerFlag = get_post_meta($subscriber->id, 'tester', true);
        $testerCategory = self::testerAudience();
        $audiences = $subscriber->audiences;

        $inTesterAudience = false;

        foreach ($audiences as $audience) {
            if ($audience->term_id === $testerCategory->term_id) {
                $inTesterAudience = true;
            }
        }
        return $testerFlag || $inTesterAudience;
    }

    /**
     * Builds the subscriber list for a test-mode send: all testers first, then up to
     * $randomNonTesterLimit randomly-sampled non-testers. Deduplicates by email address.
     *
     * @param int[] $audienceIds          Audience term IDs to draw subscribers from.
     * @param int   $randomNonTesterLimit Maximum number of non-tester subscribers to include (default 100).
     * @return array Ordered subscriber objects: testers first, then random non-testers.
     */
    public static function getTestModeSubscribers(array $audienceIds, int $randomNonTesterLimit = 100): array
    {
        $selectedByEmail = [];

        foreach ($audienceIds as $audienceId) {
            $subscribers = self::getSubscribersByAudience((int) $audienceId);
            foreach ($subscribers as $subscriber) {
                $email    = trim(strtolower($subscriber->email));
                $isTester = self::isTester($subscriber);

                // Prefer tester records: replace a non-tester entry when a tester with the same email is found.
                if (!isset($selectedByEmail[$email]) || ($isTester && !$selectedByEmail[$email]['isTester'])) {
                    $selectedByEmail[$email] = ['subscriber' => $subscriber, 'isTester' => $isTester];
                }
            }
        }

        $testers    = [];
        $nonTesters = [];
        foreach ($selectedByEmail as $entry) {
            if ($entry['isTester']) {
                $testers[] = $entry['subscriber'];
            } else {
                $nonTesters[] = $entry['subscriber'];
            }
        }

        shuffle($nonTesters);
        $nonTesters = array_slice($nonTesters, 0, $randomNonTesterLimit);

        return array_merge($testers, $nonTesters);
    }

    /**
     * Returns true if at least one subscriber in any of the given audience IDs is a tester.
     *
     * @param int[] $audienceIds Array of audience term IDs to search.
     * @return bool
     */
    public static function hasTestersInAudiences(array $audienceIds): bool
    {
        foreach ($audienceIds as $audienceId) {
            $subscribers = self::getSubscribersByAudience((int) $audienceId);
            foreach ($subscribers as $subscriber) {
                if (self::isTester($subscriber)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Returns the "Testers" system audience term, creating it if it does not exist. */
    public static function testerAudience()
    {
        $term = get_term_by('name', 'Testers', Subscribers::postType() . '_category');
        if (!$term) {
            $result = wp_insert_term('Testers', Subscribers::postType() . '_category');
            if (is_wp_error($result)) {
                return null;
            }
            $term = get_term($result['term_id'], Subscribers::postType() . '_category');
        }
        return $term;
    }

    /**
     * Updates the subscriber's last interaction timestamp, setting first interaction if not yet recorded.
     *
     * @param int      $subscriberId    Subscriber post ID.
     * @param int|null $interactionDate Unix timestamp; defaults to now.
     */
    public static function updateLastInteraction(int $subscriberId, int|null $interactionDate = null): void
    {
        $interactionDate = $interactionDate ?? time();
        $currentFirstInteraction = get_post_meta($subscriberId, 'firstInteraction', true);

        //converting old value to timestamp, there could be old data in date format
        if (!is_numeric($currentFirstInteraction) && $currentFirstInteraction!==false) {
            $currentFirstInteraction = strtotime($currentFirstInteraction);
            self::updateFirstInteraction($subscriberId, $currentFirstInteraction);
        }

        // if there is no interaction, then current interaction is first interaction
        if(!$currentFirstInteraction){
            self::updateFirstInteraction($subscriberId, $interactionDate);
        }

        update_post_meta($subscriberId, 'lastInteraction', $interactionDate);
    }

    /**
     * Marks an email send as in-progress for a subscriber/campaign pair.
     *
     * @param int $subscriberId   Subscriber post ID.
     * @param int $campaignPostId Campaign post ID.
     */
    public static function sendingEmail(int $subscriberId, int $campaignPostId): void
    {
        update_post_meta($subscriberId, 'sent_' . $campaignPostId, 'sending');
    }

    /**
     * Marks an email as successfully sent and, for a real send, updates the last
     * interaction timestamp.
     *
     * A test e-mail is not a disturbance: it goes to the testers ahead of the real
     * send, and stamping lastInteraction made the do-not-disturb rule skip them for
     * the real send it was a preview of. The scheduled test run already leaves the
     * timestamp alone (CronSend::sendTestRun()); this covers the manual test send.
     *
     * @param int  $subscriberId   Subscriber post ID.
     * @param int  $campaignPostId Campaign post ID.
     * @param bool $testMode       Whether this was a test e-mail.
     */
    public static function sentEmail(int $subscriberId, int $campaignPostId, bool $testMode = false): void
    {
        self::markCampaignProcessed($subscriberId, $campaignPostId, $testMode);
        if (!$testMode) {
            self::updateLastInteraction($subscriberId);
        }
    }

    /**
     * Records that a campaign is finished with this subscriber, without claiming
     * an email reached them.
     *
     * Every skip path used to call sentEmail(), which stamps lastInteraction --
     * the very field the do-not-disturb rule reads. A subscriber skipped for
     * being inside the quiet window therefore had that window restarted from the
     * moment of the skip, so any further campaign kept pushing it forward and
     * they could never come out of it.
     *
     * @param int  $subscriberId   Subscriber post ID.
     * @param int  $campaignPostId Campaign post ID.
     * @param bool $testMode       Whether this is the test phase of the campaign.
     * @return void
     */
    public static function markCampaignProcessed(int $subscriberId, int $campaignPostId, bool $testMode = false): void
    {
        $key = $testMode ? 'sent_test_' . $campaignPostId : 'sent_' . $campaignPostId;
        update_post_meta($subscriberId, $key, 'sent');
    }

    /** Clears the test-send flag for all subscribers for a given campaign. Called by testReset(). */
    public static function resetTestSent(int $campaignPostId): void
    {
        delete_metadata('post', 0, 'sent_test_' . $campaignPostId, '', true);
    }

    /**
     * Marks an email send as failed for a subscriber/campaign pair.
     *
     * Increments the lifetime failure counter and, once it reaches the
     * configured threshold, adds the subscriber to the "Failing Email"
     * audience so future sends are skipped automatically.
     *
     * @param int    $subscriberId   Subscriber post ID.
     * @param int    $campaignPostId Campaign post ID.
     * @param string $reason         Optional error message from the mailer.
     */
    public static function sentEmailFailed(int $subscriberId, int $campaignPostId, string $reason = ''): void
    {
        update_post_meta($subscriberId, 'sent_' . $campaignPostId, 'failed');
        if ($reason !== '') {
            update_post_meta($subscriberId, 'sent_' . $campaignPostId . '_error', $reason);
        }

        self::countFailure($subscriberId);
    }

    /**
     * Adds one to the subscriber's lifetime failure count, and moves them into
     * the "Failing Email" audience once it reaches the configured threshold.
     *
     * Shared by a send that failed on the spot and a bounce counted as a
     * failure, so both reach Failing Email by the same rule.
     *
     * @param int $subscriberId Subscriber post ID.
     * @return bool True when this failure moved the subscriber into Failing Email.
     */
    public static function countFailure(int $subscriberId): bool
    {
        $failCount = (int) get_post_meta($subscriberId, 'email_fail_count', true) + 1;
        update_post_meta($subscriberId, 'email_fail_count', $failCount);

        if ($failCount < Settings::failingEmailThreshold()) {
            return false;
        }

        return self::moveToFailingEmail($subscriberId);
    }

    /**
     * Puts a subscriber into the "Failing Email" audience, which every send skips.
     *
     * @param int $subscriberId Subscriber post ID.
     * @return bool True when they were not in it already.
     */
    public static function moveToFailingEmail(int $subscriberId): bool
    {
        $audience = self::failingEmailAudience();

        if (!$audience || has_term($audience->term_id, self::postType() . '_category', $subscriberId)) {
            return false;
        }

        self::addSubscriberToAudience($subscriberId, (int) $audience->term_id);

        return true;
    }

    /** Returns the "Failing Email" system audience term, creating it if it does not exist. */
    public static function failingEmailAudience()
    {
        $term = get_term_by('name', 'Failing Email', self::postType() . '_category');
        if (!$term) {
            $result = wp_insert_term('Failing Email', self::postType() . '_category');
            if (is_wp_error($result)) {
                return null;
            }
            $term = get_term($result['term_id'], self::postType() . '_category');
        }
        return $term;
    }

    /**
     * Retrieves a subscriber by their WordPress post ID.
     *
     * @param int $id Subscriber post ID.
     * @return object|null Subscriber with meta, or null if not found.
     */
    public static function getSubscriberById(int $id): object|null
    {

        $postData = get_post($id);
        if ($postData) {
            return self::appendMeta($postData);
        }
        return null;
    }

    /**
     * Retrieves a subscriber by their public subscriberHash identifier.
     *
     * @param string $subscriberHash MD5 hash stored in the subscriberHash meta field.
     * @return object|null Subscriber with meta, or null if not found.
     */
    public static function getSubscriberBySubscriberHash(string $subscriberHash)
    {

        $postsByMeta = get_posts([
            'post_type' => self::postType(),
            'meta_query' => [
                [
                    'key' => 'subscriberHash',
                    'value' => $subscriberHash,
                    'compare' => '='
                ]
            ]
        ]);

        if (empty($postsByMeta)) {
            return null;
        }

        return self::appendMeta($postsByMeta[0]);
    }

    /**
     * Records a link click for a subscriber.
     *
     * Always increments activityTotal; activity only for the subscriber's first click in a
     * campaign, as Campaigns::linkCLicked() reports it.
     *
     * @param string $subscriberHash  Subscriber identifier hash.
     * @param bool   $firstInCampaign Whether this is their first click in the campaign.
     * @return int|null Updated activity count, or null if subscriber not found.
     */
    public static function linksClicked($subscriberHash, bool $firstInCampaign = true)
    {
        $subscriber = self::getSubscriberBySubscriberHash($subscriberHash);

        if (!$subscriber) {
            Logs::addLog('Subscriber not found', '', ['subscriberHash' => $subscriberHash]);
            return;
        }

        $subscriber->activityTotal++;
        update_post_meta($subscriber->id, 'activityTotal', $subscriber->activityTotal);

        if (!$firstInCampaign) {
            return $subscriber->activity;
        }

        $subscriber->activity++;
        update_post_meta($subscriber->id, 'activity', $subscriber->activity);
        return $subscriber->activity;
    }

    /**
     * Get the last synchronization date for an audience
     *
     * @param int $audienceId The audience term ID
     * @param string|null $date Optional date to set if no last sync date exists
     * @return string|false The last sync date or false if not found and no date was provided
     */
    /**
     * Returns the Unix timestamp of the last sync for an audience, initialising it to now if absent.
     *
     * @param int $audienceId Audience taxonomy term ID.
     * @return int|false Unix timestamp, or false on failure.
     */
    public static function getLastSyncDate(int $audienceId): int|false
    {
        $lastSyncDate = get_term_meta($audienceId, 'lastSyncDate', true);
        if (!is_numeric($lastSyncDate) && $lastSyncDate!==false) {
            $lastSyncDate = strtotime($lastSyncDate);
        }
        if ($lastSyncDate===false) {
            $lastSyncDate = time();
            update_term_meta($audienceId, 'lastSyncDate', $lastSyncDate);
        }
        return $lastSyncDate;
    }

    /**
     * Persists the last sync date for a Gravity Forms-linked audience.
     *
     * @param int $audienceId Audience taxonomy term ID.
     * @param int $date       Unix timestamp of the most recent Gravity Forms entry.
     */
    public static function updateLastSyncDate(int $audienceId, int $date):void
    {
        update_term_meta($audienceId, 'lastSyncDate', $date);
    }

    /**
     * Sets the first interaction timestamp for a subscriber.
     *
     * @param int $subscriberId Subscriber post ID.
     * @param int $time         Unix timestamp.
     */
    public static function updateFirstInteraction(int $subscriberId, int $time):void
    {
        update_post_meta($subscriberId, 'firstInteraction', $time);
    }

    /**
     * Returns monthly subscriber growth counts for the given number of past months.
     *
     * @param int $months Number of months to look back (default 12).
     * @return array Map of "Mon YYYY" label to new subscriber count.
     */
    public static function getSubscriberGrowthStats(int $months = 12): array
    {
        global $wpdb;
        
        $stats = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $date = date('Y-m', strtotime("-$i months"));
            $stats[$date] = 0;
        }

        $query = "
            SELECT DATE_FORMAT(post_date, '%Y-%m') as month, COUNT(ID) as count
            FROM {$wpdb->posts}
            WHERE post_type = %s
            AND post_status = 'publish'
            AND post_date >= DATE_SUB(NOW(), INTERVAL %d MONTH)
            GROUP BY month
            ORDER BY month ASC
        ";

        $results = $wpdb->get_results($wpdb->prepare($query, self::postType(), $months));

        foreach ($results as $row) {
            if (isset($stats[$row->month])) {
                $stats[$row->month] = (int)$row->count;
            }
        }

        // Format keys for display (e.g., "Jan 2023")
        $formattedStats = [];
        foreach ($stats as $ym => $count) {
            $timestamp = strtotime($ym . '-01');
            $label = date_i18n('M Y', $timestamp);
            $formattedStats[$label] = $count;
        }

        return $formattedStats;
    }

    /**
     * Bidirectionally synchronises the unsubed meta flag and the Unsubed audience membership.
     *
     * Subscribers in the Unsubed audience get unsubed=true; subscribers with unsubed=true
     * get added to the Unsubed audience. Runs as a maintenance utility.
     */
    public static function syncUnsubscribeStatus(): void
    {
        $unsubedAudience = self::unsubedAudience();
        if (!$unsubedAudience) {
            return;
        }

        global $wpdb;

        // 1. Subscribers in 'Unsubed' category -> set 'unsubed' meta to true
        // Use custom query to find only those that need updating (missing meta or not set to 1)
        // This avoids loading full subscriber objects and extra meta calls
        $query = "
            SELECT p.ID 
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
            INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
            LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = 'unsubed'
            WHERE p.post_type = %s
            AND tt.term_id = %d
            AND (pm.meta_value IS NULL OR pm.meta_value != '1')
        ";

        $idsToUpdate = $wpdb->get_col($wpdb->prepare($query, self::postType(), $unsubedAudience->term_id));

        foreach ($idsToUpdate as $id) {
            update_post_meta($id, 'unsubed', true);
            // Only set unsub_time if it doesn't exist
            if (!get_post_meta($id, 'unsub_time', true)) {
                $lastInteraction = get_post_meta($id, 'lastInteraction', true);
                $time = !empty($lastInteraction) ? (is_numeric($lastInteraction) ? $lastInteraction : strtotime($lastInteraction)) : time();
                update_post_meta($id, 'unsub_time', $time);
            }
        }

        // 2. Subscribers with 'unsubed' meta = true -> add to 'Unsubed' category
        $subscribersWithMeta = get_posts([
            'post_type' => self::postType(),
            'posts_per_page' => -1,
            'meta_query' => [
                [
                    'key' => 'unsubed',
                    'value' => '1',
                    'compare' => '='
                ]
            ],
            'fields' => 'ids'
        ]);

        foreach ($subscribersWithMeta as $subscriberId) {
            // Check if already in audience
            if (!has_term($unsubedAudience->term_id, self::postType() . '_category', $subscriberId)) {
                self::addSubscriberToAudience($subscriberId, $unsubedAudience->term_id);
            }
        }
    }

    /**
     * Returns the most recent unsubscribe feedback entries.
     *
     * @param int $limit Maximum number of entries to return (default 20).
     * @return array Array of ['feedback' => string, 'date' => string] maps, newest first.
     */
    public static function getUnsubscribeReasons(int $limit = 20): array
    {
        global $wpdb;
        $subscriberPostType = self::postType();
        
        $query = "
            SELECT 
                p.ID,
                pm_feedback.meta_value as feedback,
                pm_time.meta_value as unsub_time,
                pm_last.meta_value as last_interaction
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm_unsub ON p.ID = pm_unsub.post_id
            INNER JOIN {$wpdb->postmeta} pm_feedback ON p.ID = pm_feedback.post_id
            LEFT JOIN {$wpdb->postmeta} pm_time ON p.ID = pm_time.post_id AND pm_time.meta_key = 'unsub_time'
            LEFT JOIN {$wpdb->postmeta} pm_last ON p.ID = pm_last.post_id AND pm_last.meta_key = 'lastInteraction'
            WHERE p.post_type = %s
            AND pm_unsub.meta_key = 'unsubed' 
            AND pm_unsub.meta_value = '1'
            AND pm_feedback.meta_key = 'unsubed_feedback'
            AND pm_feedback.meta_value != ''
            ORDER BY 
                CASE 
                    WHEN pm_time.meta_value IS NOT NULL THEN pm_time.meta_value 
                    ELSE pm_last.meta_value 
                END DESC
            LIMIT %d
        ";
        
        $results = $wpdb->get_results($wpdb->prepare($query, $subscriberPostType, $limit));
        
        $reasons = [];
        foreach ($results as $row) {
            $timestamp = $row->unsub_time;
            if (empty($timestamp)) {
                $timestamp = $row->last_interaction;
            }
            
            $date = '';
            if (!empty($timestamp)) {
                if (!is_numeric($timestamp)) {
                    $timestamp = strtotime($timestamp);
                }
                $date = date_i18n('Y-m-d H:i', (int)$timestamp);
            }
            
            $reasons[] = [
                'feedback' => $row->feedback,
                'date' => $date
            ];
        }
        
        return $reasons;
    }
}
