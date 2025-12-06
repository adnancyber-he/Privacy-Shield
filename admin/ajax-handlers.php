<?php
/**
 * AJAX Handlers
 * 
 * Handles all AJAX requests for the Privacy Shield plugin
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Privacy_Shield_Ajax_Handlers {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Register AJAX handlers
        add_action('wp_ajax_ps_get_live_feed', array($this, 'get_live_feed'));
        add_action('wp_ajax_ps_unlock_ip', array($this, 'unlock_ip'));
        add_action('wp_ajax_ps_test_alert', array($this, 'test_alert'));
        add_action('wp_ajax_ps_clear_logs', array($this, 'clear_logs'));
        add_action('wp_ajax_ps_reset_scores', array($this, 'reset_scores'));
        add_action('wp_ajax_ps_unlock_all', array($this, 'unlock_all'));
    }
    
    /**
     * Get live feed data
     */
    public function get_live_feed() {
        check_ajax_referer('privacy_shield_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        
        global $wpdb;
        
        $event_type = isset($_POST['event_type']) ? sanitize_text_field($_POST['event_type']) : 'all';
        $limit = isset($_POST['limit']) ? absint($_POST['limit']) : 50;
        
        $where = '';
        if ($event_type !== 'all') {
            $where = $wpdb->prepare(' WHERE event_type = %s', $event_type);
        }
        
        $logs = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}privacy_shield_logs 
            {$where}
            ORDER BY created_at DESC 
            LIMIT {$limit}"
        );
        
        $html = '';
        if (!empty($logs)) {
            foreach ($logs as $log) {
                $html .= $this->render_feed_item_html($log);
            }
        } else {
            $html = '<div class="ps-no-data">No security events found.</div>';
        }
        
        wp_send_json_success(array(
            'html' => $html,
            'count' => count($logs)
        ));
    }
    
    /**
     * Render feed item HTML
     */
    private function render_feed_item_html($log) {
        $event_class = 'ps-event-' . esc_attr($log->event_type);
        $status_class = 'ps-status-' . esc_attr($log->status);
        
        $scoring_system = Privacy_Shield_Scoring_System::get_instance();
        $threat_level = $scoring_system->get_threat_level($log->threat_score);
        $threat_color = $scoring_system->get_threat_color($threat_level);
        
        $icons = array(
            'login_success' => 'yes-alt',
            'login_failed' => 'dismiss',
            'lockout' => 'lock',
            'rate_limit' => 'warning',
            'unlock' => 'unlock'
        );
        
        $icon = isset($icons[$log->event_type]) ? $icons[$log->event_type] : 'info';
        
        $titles = array(
            'login_success' => 'Successful Login',
            'login_failed' => 'Failed Login Attempt',
            'lockout' => 'IP Locked Out',
            'rate_limit' => 'Rate Limit Triggered',
            'unlock' => 'IP Unlocked'
        );
        
        $title = isset($titles[$log->event_type]) ? $titles[$log->event_type] : ucfirst(str_replace('_', ' ', $log->event_type));
        
        ob_start();
        ?>
        <div class="ps-feed-item <?php echo $event_class; ?> <?php echo $status_class; ?>">
            <div class="ps-feed-icon">
                <span class="dashicons dashicons-<?php echo esc_attr($icon); ?>"></span>
            </div>
            <div class="ps-feed-content">
                <div class="ps-feed-header">
                    <strong><?php echo esc_html($title); ?></strong>
                    <span class="ps-feed-time"><?php echo human_time_diff(strtotime($log->created_at), current_time('timestamp')) . ' ago'; ?></span>
                </div>
                <div class="ps-feed-details">
                    <?php if ($log->username): ?>
                        <span class="ps-detail"><strong>User:</strong> <?php echo esc_html($log->username); ?></span>
                    <?php endif; ?>
                    <span class="ps-detail"><strong>IP:</strong> <?php echo esc_html($log->ip_address); ?></span>
                    <?php if ($log->country && $log->country !== 'Unknown'): ?>
                        <span class="ps-detail"><strong>Location:</strong> <?php echo esc_html($log->city . ', ' . $log->country); ?></span>
                    <?php endif; ?>
                    <?php if ($log->threat_score > 0): ?>
                        <span class="ps-detail">
                            <strong>Threat Score:</strong> 
                            <span class="ps-threat-badge" style="background-color: <?php echo esc_attr($threat_color); ?>">
                                <?php echo esc_html($log->threat_score); ?>/100
                            </span>
                        </span>
                    <?php endif; ?>
                </div>
                <?php if ($log->message): ?>
                    <div class="ps-feed-message"><?php echo esc_html($log->message); ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Unlock IP address
     */
    public function unlock_ip() {
        check_ajax_referer('privacy_shield_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        
        $ip_address = isset($_POST['ip_address']) ? sanitize_text_field($_POST['ip_address']) : '';
        
        if (empty($ip_address)) {
            wp_send_json_error('Invalid IP address');
        }
        
        $lockout_manager = Privacy_Shield_Lockout_Manager::get_instance();
        $result = $lockout_manager->unlock_ip($ip_address);
        
        if ($result) {
            wp_send_json_success('IP unlocked successfully');
        } else {
            wp_send_json_error('Failed to unlock IP');
        }
    }
    
    /**
     * Test alert
     */
    public function test_alert() {
        check_ajax_referer('privacy_shield_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        
        $channel = isset($_POST['channel']) ? sanitize_text_field($_POST['channel']) : '';
        
        if (!in_array($channel, array('telegram', 'whatsapp'))) {
            wp_send_json_error('Invalid channel');
        }
        
        $alert_system = Privacy_Shield_Alert_System::get_instance();
        $result = $alert_system->test_alert($channel);
        
        if ($result) {
            wp_send_json_success('Test alert sent successfully');
        } else {
            wp_send_json_error('Failed to send test alert. Please check your configuration.');
        }
    }
    
    /**
     * Clear all logs
     */
    public function clear_logs() {
        check_ajax_referer('privacy_shield_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        
        global $wpdb;
        
        $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}privacy_shield_logs");
        
        wp_send_json_success('All logs cleared successfully');
    }
    
    /**
     * Reset all threat scores
     */
    public function reset_scores() {
        check_ajax_referer('privacy_shield_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        
        global $wpdb;
        
        $wpdb->query(
            "UPDATE {$wpdb->prefix}privacy_shield_scores 
            SET failed_attempts = 0, threat_score = 0, threat_level = 'safe'"
        );
        
        wp_send_json_success('All threat scores reset successfully');
    }
    
    /**
     * Unlock all IPs
     */
    public function unlock_all() {
        check_ajax_referer('privacy_shield_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        
        global $wpdb;
        
        $wpdb->query(
            "UPDATE {$wpdb->prefix}privacy_shield_lockouts 
            SET is_active = 0"
        );
        
        wp_send_json_success('All IPs unlocked successfully');
    }
}
