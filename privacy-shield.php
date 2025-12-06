<?php
/**
 * Plugin Name: Privacy Shield: Website Data Leak Monitor
 * Plugin URI: https://privacyshield.com
 * Description: Advanced security monitoring plugin that tracks login attempts, detects suspicious behavior, and provides real-time alerts to protect small businesses from cyber threats.
 * Version: 1.0.0
 * Author: Privacy Shield Team
 * Author URI: https://privacyshield.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: privacy-shield
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('PRIVACY_SHIELD_VERSION', '1.0.0');
define('PRIVACY_SHIELD_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PRIVACY_SHIELD_PLUGIN_URL', plugin_dir_url(__FILE__));
define('PRIVACY_SHIELD_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Main Privacy Shield Class
 * 
 * This is the core class that initializes the plugin and loads all components
 */
class Privacy_Shield {
    
    /**
     * Single instance of the class
     */
    private static $instance = null;
    
    /**
     * Get single instance of the class
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor - Initialize the plugin
     */
    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }
    
    /**
     * Load required dependencies
     */
    private function load_dependencies() {
        // Core classes
        require_once PRIVACY_SHIELD_PLUGIN_DIR . 'includes/class-security-monitor.php';
        require_once PRIVACY_SHIELD_PLUGIN_DIR . 'includes/class-scoring-system.php';
        require_once PRIVACY_SHIELD_PLUGIN_DIR . 'includes/class-lockout-manager.php';
        require_once PRIVACY_SHIELD_PLUGIN_DIR . 'includes/class-alert-system.php';
        
        // Admin classes
        if (is_admin()) {
            require_once PRIVACY_SHIELD_PLUGIN_DIR . 'admin/class-admin-dashboard.php';
            require_once PRIVACY_SHIELD_PLUGIN_DIR . 'admin/class-admin-settings.php';
            require_once PRIVACY_SHIELD_PLUGIN_DIR . 'admin/ajax-handlers.php';
        }
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        // Activation and deactivation hooks
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        
        // Initialize components
        add_action('plugins_loaded', array($this, 'init_components'));
        
        // Enqueue admin assets
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
    }
    
    /**
     * Plugin activation
     * Creates database tables and sets default options
     */
    public function activate() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Table for security logs
        $table_logs = $wpdb->prefix . 'privacy_shield_logs';
        $sql_logs = "CREATE TABLE IF NOT EXISTS $table_logs (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            event_type varchar(50) NOT NULL,
            username varchar(100) DEFAULT NULL,
            ip_address varchar(45) NOT NULL,
            country varchar(100) DEFAULT NULL,
            city varchar(100) DEFAULT NULL,
            user_agent text DEFAULT NULL,
            threat_score int(3) DEFAULT 0,
            status varchar(20) NOT NULL,
            message text DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY ip_address (ip_address),
            KEY event_type (event_type),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        // Table for lockouts
        $table_lockouts = $wpdb->prefix . 'privacy_shield_lockouts';
        $sql_lockouts = "CREATE TABLE IF NOT EXISTS $table_lockouts (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            ip_address varchar(45) NOT NULL,
            username varchar(100) DEFAULT NULL,
            reason text NOT NULL,
            locked_at datetime DEFAULT CURRENT_TIMESTAMP,
            unlock_at datetime NOT NULL,
            is_active tinyint(1) DEFAULT 1,
            PRIMARY KEY (id),
            UNIQUE KEY ip_address (ip_address),
            KEY is_active (is_active)
        ) $charset_collate;";
        
        // Table for user scores
        $table_scores = $wpdb->prefix . 'privacy_shield_scores';
        $sql_scores = "CREATE TABLE IF NOT EXISTS $table_scores (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            ip_address varchar(45) NOT NULL,
            username varchar(100) DEFAULT NULL,
            failed_attempts int(5) DEFAULT 0,
            successful_logins int(5) DEFAULT 0,
            last_failed datetime DEFAULT NULL,
            last_success datetime DEFAULT NULL,
            threat_score int(3) DEFAULT 0,
            threat_level varchar(20) DEFAULT 'safe',
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY ip_address (ip_address),
            KEY threat_level (threat_level)
        ) $charset_collate;";
        
        // Table for alerts
        $table_alerts = $wpdb->prefix . 'privacy_shield_alerts';
        $sql_alerts = "CREATE TABLE IF NOT EXISTS $table_alerts (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            alert_type varchar(50) NOT NULL,
            channel varchar(20) NOT NULL,
            message text NOT NULL,
            status varchar(20) DEFAULT 'pending',
            sent_at datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql_logs);
        dbDelta($sql_lockouts);
        dbDelta($sql_scores);
        dbDelta($sql_alerts);
        
        // Set default options
        $default_options = array(
            'lockout_threshold' => 5,           // Failed attempts before lockout
            'lockout_duration' => 30,           // Minutes
            'rate_limit_window' => 5,           // Minutes
            'rate_limit_attempts' => 10,        // Max attempts in window
            'danger_score_threshold' => 60,     // Score that triggers danger level
            'enable_telegram' => false,
            'telegram_bot_token' => '',
            'telegram_chat_id' => '',
            'enable_whatsapp' => false,
            'whatsapp_api_key' => '',
            'whatsapp_phone' => '',
            'alert_on_danger' => true,
            'alert_on_lockout' => true,
            'ip_whitelist' => array(),
            'ip_blacklist' => array()
        );
        
        add_option('privacy_shield_settings', $default_options);
        add_option('privacy_shield_version', PRIVACY_SHIELD_VERSION);
        
        // Set activation flag
        set_transient('privacy_shield_activated', true, 60);
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clear scheduled events if any
        wp_clear_scheduled_hook('privacy_shield_cleanup');
    }
    
    /**
     * Initialize plugin components
     */
    public function init_components() {
        // Initialize security monitor
        Privacy_Shield_Security_Monitor::get_instance();
        
        // Initialize scoring system
        Privacy_Shield_Scoring_System::get_instance();
        
        // Initialize lockout manager
        Privacy_Shield_Lockout_Manager::get_instance();
        
        // Initialize alert system
        Privacy_Shield_Alert_System::get_instance();
        
        // Initialize admin components
        if (is_admin()) {
            Privacy_Shield_Admin_Dashboard::get_instance();
            Privacy_Shield_Admin_Settings::get_instance();
            Privacy_Shield_Ajax_Handlers::get_instance();
        }
    }
    
    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook) {
        // Only load on our plugin pages
        if (strpos($hook, 'privacy-shield') === false) {
            return;
        }
        
        // Enqueue CSS
        wp_enqueue_style(
            'privacy-shield-admin',
            PRIVACY_SHIELD_PLUGIN_URL . 'assets/css/admin-styles.css',
            array(),
            PRIVACY_SHIELD_VERSION
        );
        
        // Enqueue JavaScript
        wp_enqueue_script(
            'privacy-shield-live-feed',
            PRIVACY_SHIELD_PLUGIN_URL . 'assets/js/live-feed.js',
            array('jquery'),
            PRIVACY_SHIELD_VERSION,
            true
        );
        
        wp_enqueue_script(
            'privacy-shield-settings',
            PRIVACY_SHIELD_PLUGIN_URL . 'assets/js/admin-settings.js',
            array('jquery'),
            PRIVACY_SHIELD_VERSION,
            true
        );
        
        // Localize script with AJAX URL and nonce
        wp_localize_script('privacy-shield-live-feed', 'privacyShield', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('privacy_shield_nonce'),
            'refreshInterval' => 10000 // 10 seconds
        ));
    }
}

/**
 * Initialize the plugin
 */
function privacy_shield_init() {
    return Privacy_Shield::get_instance();
}

// Start the plugin
privacy_shield_init();
