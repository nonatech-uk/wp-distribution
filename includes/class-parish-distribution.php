<?php
/**
 * Parish Distribution - Main Class
 *
 * Manages destination registry and orchestrates distribution on publish.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Parish_Distribution {

    private static $instance = null;
    private $destinations = array();

    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {}

    public function init() {
        add_action('init', array($this, 'register_meta'));
        add_action('init', array($this, 'allow_destination_registration'), 5);
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_assets'));
        add_action('rest_api_init', array($this, 'register_rest_routes'));
        add_action('transition_post_status', array($this, 'handle_publish'), 10, 3);
    }

    /**
     * Fire action for destinations to register themselves
     */
    public function allow_destination_registration() {
        do_action('parish_dist_register_destinations', $this);
    }

    /**
     * Register a distribution destination
     *
     * @param string $id Unique identifier for the destination
     * @param array $args {
     *     @type string   $label            Display name
     *     @type callable $settings_callback Callback to render settings tab
     *     @type callable $publish_callback  Callback to handle publishing
     *     @type bool     $has_options      Whether destination has sub-options (e.g., list selection)
     *     @type callable $options_callback  Callback to render sub-options in editor
     *     @type callable $get_options_callback Callback to get available options (for REST API)
     * }
     */
    public function register($id, $args) {
        $defaults = array(
            'label' => $id,
            'settings_callback' => null,
            'publish_callback' => null,
            'has_options' => false,
            'options_callback' => null,
            'get_options_callback' => null,
        );
        $this->destinations[$id] = wp_parse_args($args, $defaults);
    }

    /**
     * Get all registered destinations
     */
    public function get_destinations() {
        return $this->destinations;
    }

    /**
     * Get a specific destination
     */
    public function get_destination($id) {
        return isset($this->destinations[$id]) ? $this->destinations[$id] : null;
    }

    /**
     * Register post meta for distribution settings
     */
    public function register_meta() {
        // Website toggle (built-in destination)
        register_post_meta('post', '_parish_dist_website', array(
            'show_in_rest' => true,
            'single' => true,
            'type' => 'boolean',
            'default' => true,
            'auth_callback' => function() {
                return current_user_can('edit_posts');
            },
        ));

        // Dynamic meta for each destination will be registered by destination plugins
    }

    /**
     * Enqueue Gutenberg editor assets
     */
    public function enqueue_editor_assets() {
        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== 'post') {
            return;
        }

        wp_enqueue_script(
            'parish-dist-editor',
            PARISH_DIST_PLUGIN_URL . 'assets/js/editor/distribution-panel.js',
            array('wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch'),
            PARISH_DIST_VERSION,
            true
        );

        wp_localize_script('parish-dist-editor', 'parishDistData', array(
            'destinations' => $this->get_destinations_for_js(),
            'nonce' => wp_create_nonce('wp_rest'),
        ));

        wp_enqueue_style(
            'parish-dist-editor',
            PARISH_DIST_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            PARISH_DIST_VERSION
        );
    }

    /**
     * Get destinations data formatted for JavaScript
     */
    private function get_destinations_for_js() {
        $js_destinations = array();

        // Built-in website destination
        $js_destinations['website'] = array(
            'id' => 'website',
            'label' => __('Website', 'parish-distribution'),
            'hasOptions' => false,
            'enabled' => true,
        );

        foreach ($this->destinations as $id => $dest) {
            $js_destinations[$id] = array(
                'id' => $id,
                'label' => $dest['label'],
                'hasOptions' => $dest['has_options'],
                'enabled' => true,
            );
        }

        return $js_destinations;
    }

    /**
     * Register REST API routes
     */
    public function register_rest_routes() {
        register_rest_route('parish-dist/v1', '/destinations', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_destinations'),
            'permission_callback' => function() {
                return current_user_can('edit_posts');
            },
        ));

        register_rest_route('parish-dist/v1', '/destinations/(?P<id>[a-z_]+)/options', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_destination_options'),
            'permission_callback' => function() {
                return current_user_can('edit_posts');
            },
        ));
    }

    /**
     * REST: Get all destinations
     */
    public function rest_get_destinations() {
        return rest_ensure_response($this->get_destinations_for_js());
    }

    /**
     * REST: Get options for a specific destination
     */
    public function rest_get_destination_options($request) {
        $id = $request->get_param('id');
        $dest = $this->get_destination($id);

        if (!$dest || !$dest['has_options'] || !is_callable($dest['get_options_callback'])) {
            return rest_ensure_response(array());
        }

        $options = call_user_func($dest['get_options_callback']);
        return rest_ensure_response($options);
    }

    /**
     * Handle post publish transition
     */
    public function handle_publish($new_status, $old_status, $post) {
        // Only handle posts
        if ($post->post_type !== 'post') {
            return;
        }

        // Only on publish
        if ($new_status !== 'publish') {
            return;
        }

        // Check website toggle - if disabled, set to draft
        $publish_website = get_post_meta($post->ID, '_parish_dist_website', true);
        if ($publish_website === '0' || $publish_website === false) {
            // Remove hook to prevent infinite loop
            remove_action('transition_post_status', array($this, 'handle_publish'), 10);

            wp_update_post(array(
                'ID' => $post->ID,
                'post_status' => 'draft',
            ));

            add_action('transition_post_status', array($this, 'handle_publish'), 10, 3);
        }

        // Collect enabled destinations
        $enabled_destinations = array();
        foreach ($this->destinations as $id => $dest) {
            $enabled = get_post_meta($post->ID, '_parish_dist_' . $id, true);
            if ($enabled) {
                $options = get_post_meta($post->ID, '_parish_dist_' . $id . '_opts', true);
                $enabled_destinations[$id] = array(
                    'destination' => $dest,
                    'options' => $options ? $options : array(),
                );
            }
        }

        if (empty($enabled_destinations)) {
            return;
        }

        // Fire distribution action
        do_action('parish_dist_publish', $post->ID, $enabled_destinations);

        // Call individual destination handlers
        foreach ($enabled_destinations as $id => $data) {
            $dest = $data['destination'];
            if (is_callable($dest['publish_callback'])) {
                $result = call_user_func($dest['publish_callback'], $post->ID, $data['options']);

                // Store result if returned
                if (is_array($result)) {
                    if (isset($result['external_id'])) {
                        update_post_meta($post->ID, '_parish_dist_' . $id . '_id', $result['external_id']);
                    }
                    update_post_meta($post->ID, '_parish_dist_' . $id . '_at', current_time('mysql'));
                }
            }
        }
    }

    /**
     * Filter content before distribution
     */
    public function filter_content($content, $post_id, $destination) {
        return apply_filters('parish_dist_content', $content, $post_id, $destination);
    }
}
