<?php
/**
 * Parish Distribution Settings Page
 *
 * Provides settings framework with tabs for core settings and destination plugins.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Parish_Dist_Settings {

    private $option_name = 'parish_dist_settings';
    private $tabs = array();

    public function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_init', array($this, 'collect_tabs'), 15);
    }

    /**
     * Add settings page to admin menu
     */
    public function add_settings_page() {
        add_options_page(
            'Parish Distribution Settings',
            'Parish Distribution',
            'manage_options',
            'parish-distribution-settings',
            array($this, 'render_settings_page')
        );
    }

    /**
     * Collect tabs from destinations
     */
    public function collect_tabs() {
        // Core General tab
        $this->tabs['general'] = array(
            'label' => __('General', 'parish-distribution'),
            'callback' => array($this, 'render_general_tab'),
        );

        // Allow destinations to register tabs
        $this->tabs = apply_filters('parish_dist_settings_tabs', $this->tabs);
    }

    /**
     * Get default settings
     */
    public function get_defaults() {
        return array(
            'default_website' => true,
            'post_types' => array('post'),
        );
    }

    /**
     * Get settings with defaults
     */
    public function get_settings() {
        $settings = get_option($this->option_name, array());
        return wp_parse_args($settings, $this->get_defaults());
    }

    /**
     * Get a specific setting
     */
    public function get_setting($key) {
        $settings = $this->get_settings();
        return isset($settings[$key]) ? $settings[$key] : null;
    }

    /**
     * Register settings
     */
    public function register_settings() {
        register_setting(
            'parish_dist_settings_group',
            $this->option_name,
            array($this, 'sanitize_settings')
        );

        // General section
        add_settings_section(
            'parish_dist_general',
            __('General Settings', 'parish-distribution'),
            array($this, 'render_general_section'),
            'parish-distribution-settings-general'
        );

        add_settings_field(
            'default_website',
            __('Default Website Toggle', 'parish-distribution'),
            array($this, 'render_checkbox_field'),
            'parish-distribution-settings-general',
            'parish_dist_general',
            array(
                'field' => 'default_website',
                'description' => __('Enable website publishing by default for new posts', 'parish-distribution'),
            )
        );
    }

    /**
     * Sanitize settings
     */
    public function sanitize_settings($input) {
        $sanitized = array();

        $sanitized['default_website'] = !empty($input['default_website']);

        // Allow destinations to sanitize their settings
        $sanitized = apply_filters('parish_dist_sanitize_settings', $sanitized, $input);

        return $sanitized;
    }

    /**
     * Render general section description
     */
    public function render_general_section() {
        echo '<p>' . esc_html__('Configure default distribution behavior.', 'parish-distribution') . '</p>';
    }

    /**
     * Render checkbox field
     */
    public function render_checkbox_field($args) {
        $settings = $this->get_settings();
        $field = $args['field'];
        $value = isset($settings[$field]) ? $settings[$field] : false;

        printf(
            '<label><input type="checkbox" id="%s" name="%s[%s]" value="1" %s> %s</label>',
            esc_attr($field),
            esc_attr($this->option_name),
            esc_attr($field),
            checked($value, true, false),
            isset($args['description']) ? esc_html($args['description']) : ''
        );
    }

    /**
     * Render text field
     */
    public function render_text_field($args) {
        $settings = $this->get_settings();
        $field = $args['field'];
        $value = isset($settings[$field]) ? $settings[$field] : '';
        $class = isset($args['class']) ? $args['class'] : 'regular-text';
        $type = isset($args['type']) ? $args['type'] : 'text';

        printf(
            '<input type="%s" id="%s" name="%s[%s]" value="%s" class="%s">',
            esc_attr($type),
            esc_attr($field),
            esc_attr($this->option_name),
            esc_attr($field),
            esc_attr($value),
            esc_attr($class)
        );

        if (isset($args['description'])) {
            printf('<p class="description">%s</p>', esc_html($args['description']));
        }
    }

    /**
     * Render settings page with tabs
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $current_tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'general';

        if (!isset($this->tabs[$current_tab])) {
            $current_tab = 'general';
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>

            <?php if (count($this->tabs) > 1): ?>
            <nav class="nav-tab-wrapper">
                <?php foreach ($this->tabs as $tab_id => $tab): ?>
                    <a href="<?php echo esc_url(add_query_arg('tab', $tab_id, admin_url('options-general.php?page=parish-distribution-settings'))); ?>"
                       class="nav-tab <?php echo $current_tab === $tab_id ? 'nav-tab-active' : ''; ?>">
                        <?php echo esc_html($tab['label']); ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <?php endif; ?>

            <form action="options.php" method="post">
                <?php
                if (isset($this->tabs[$current_tab]['callback']) && is_callable($this->tabs[$current_tab]['callback'])) {
                    call_user_func($this->tabs[$current_tab]['callback']);
                }

                submit_button(__('Save Settings', 'parish-distribution'));
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render general tab content
     */
    public function render_general_tab() {
        settings_fields('parish_dist_settings_group');
        do_settings_sections('parish-distribution-settings-general');
    }

    /**
     * Get option name for use by destination plugins
     */
    public function get_option_name() {
        return $this->option_name;
    }
}
