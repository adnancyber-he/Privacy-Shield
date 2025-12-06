<?php
/**
 * Admin Dashboard Class
 * 
 * Creates the live security feed dashboard in WordPress admin
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Privacy_Shield_Admin_Dashboard {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('admin_menu', array($this, 'add_menu_pages'));
    }
    
    /**
     * Add admin menu pages
     */
    public function add_menu_pages() {
        // Main dashboard page
        add_menu_page(
            __('Privacy Shield', 'privacy-shield'),
            __('Privacy Shield', 'privacy-shield'),
            'manage_options',
            'privacy-shield',
            array($this, 'render_dashboard'),
            'dashicons-shield',
            30
        );
        
        // Dashboard submenu
        add_submenu_page(
            'privacy-shield',
            __('Security Feed', 'privacy-shield'),
            __('Security Feed', 'privacy-shield'),
            'manage_options',
            'privacy-shield',
            array($this, 'render_dashboard')
        );
        
        // Lockouts submenu
        add_submenu_page(
            'privacy-shield',
            __('Active Lockouts', 'privacy-shield'),
            __('Active Lockouts', 'privacy-shield'),
            'manage_options',
            'privacy-shield-lockouts',
            array($this, 'render_lockouts')
        );
    }
    
    /**
     * Render main dashboard page
     */
    public function render_dashboard() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        global $wpdb;
        
        // Get statistics
        $scoring_system = Privacy_Shield_Scoring_System::get_instance();
        $stats = $scoring_system->get_score_statistics();
        
        $total_logs = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}privacy_shield_logs");
        $failed_today = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}privacy_shield_logs 
            WHERE event_type = 'login_failed' 
            AND created_at > %s",
            date('Y-m-d 00:00:00')
        ));
        
        $lockout_manager = Privacy_Shield_Lockout_Manager::get_instance();
        $active_lockouts = count($lockout_manager->get_active_lockouts());
        
        ?>
        <div class="wrap privacy-shield-dashboard">
            <h1><?php echo esc_html__('Privacy Shield - Live Security Feed', 'privacy-shield'); ?></h1>
            
            <!-- Statistics Cards -->
            <div class="ps-stats-grid">
                <div class="ps-stat-card">
                    <div class="ps-stat-icon ps-icon-total">
                        <span class="dashicons dashicons-chart-line"></span>
                    </div>
                    <div class="ps-stat-content">
                        <h3><?php echo number_format($total_logs); ?></h3>
                        <p><?php esc_html_e('Total Events', 'privacy-shield'); ?></p>
                    </div>
                </div>
                
                <div class="ps-stat-card">
                    <div class="ps-stat-icon ps-icon-failed">
                        <span class="dashicons dashicons-warning"></span>
                    </div>
                    <div class="ps-stat-content">
                        <h3><?php echo number_format($failed_today); ?></h3>
                        <p><?php esc_html_e('Failed Logins Today', 'privacy-shield'); ?></p>
                    </div>
                </div>
                
                <div class="ps-stat-card">
                    <div class="ps-stat-icon ps-icon-lockout">
                        <span class="dashicons dashicons-lock"></span>
                    </div>
                    <div class="ps-stat-content">
                        <h3><?php echo number_format($active_lockouts); ?></h3>
                        <p><?php esc_html_e('Active Lockouts', 'privacy-shield'); ?></p>
                    </div>
                </div>
                
                <div class="ps-stat-card">
                    <div class="ps-stat-icon ps-icon-danger">
                        <span class="dashicons dashicons-shield-alt"></span>
                    </div>
                    <div class="ps-stat-content">
                        <h3><?php echo number_format($stats->danger_count ?? 0); ?></h3>
                        <p><?php esc_html_e('High Risk IPs', 'privacy-shield'); ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Threat Level Distribution -->
            <div class="ps-section">
                <h2><?php esc_html_e('Threat Level Distribution', 'privacy-shield'); ?></h2>
                <div class="ps-threat-distribution">
                    <div class="ps-threat-item ps-safe">
                        <span class="ps-threat-label"><?php esc_html_e('Safe', 'privacy-shield'); ?></span>
                        <span class="ps-threat-count"><?php echo number_format($stats->safe_count ?? 0); ?></span>
                    </div>
                    <div class="ps-threat-item ps-warning">
                        <span class="ps-threat-label"><?php esc_html_e('Warning', 'privacy-shield'); ?></span>
                        <span class="ps-threat-count"><?php echo number_format($stats->warning_count ?? 0); ?></span>
                    </div>
                    <div class="ps-threat-item ps-danger">
                        <span class="ps-threat-label"><?php esc_html_e('Danger', 'privacy-shield'); ?></span>
                        <span class="ps-threat-count"><?php echo number_format($stats->danger_count ?? 0); ?></span>
                    </div>
                </div>
            </div>
            
            <!-- Live Security Feed -->
            <div class="ps-section">
                <div class="ps-section-header">
                    <h2><?php esc_html_e('Live Security Feed', 'privacy-shield'); ?></h2>
                    <div class="ps-feed-controls">
                        <select id="ps-filter-type">
                            <option value="all"><?php esc_html_e('All Events', 'privacy-shield'); ?></option>
                            <option value="login_failed"><?php esc_html_e('Failed Logins', 'privacy-shield'); ?></option>
                            <option value="login_success"><?php esc_html_e('Successful Logins', 'privacy-shield'); ?></option>
                            <option value="lockout"><?php esc_html_e('Lockouts', 'privacy-shield'); ?></option>
                            <option value="rate_limit"><?php esc_html_e('Rate Limits', 'privacy-shield'); ?></option>
                        </select>
                        <button id="ps-refresh-feed" class="button">
                            <span class="dashicons dashicons-update"></span>
                            <?php esc_html_e('Refresh', 'privacy-shield'); ?>
                        </button>
                    </div>
                </div>
                
                <div id="ps-live-feed" class="ps-live-feed">
                    <?php $this->render_feed_items(); ?>
                </div>
                
                <div id="ps-feed-loading" class="ps-loading" style="display: none;">
                    <span class="spinner is-active"></span>
                    <?php esc_html_e('Loading...', 'privacy-shield'); ?>
                </div>
            </div>
            
            <!-- High Risk IPs -->
            <div class="ps-section">
                <h2><?php esc_html_e('High Risk IP Addresses', 'privacy-shield'); ?></h2>
                <div class="ps-high-risk-table">
                    <?php $this->render_high_risk_ips(); ?>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render feed items
     */
    private function render_feed_items($limit = 50) {
        global $wpdb;
        
        $logs = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}privacy_shield_logs 
            ORDER BY created_at DESC 
            LIMIT %d",
            $limit
        ));
        
        if (empty($logs)) {
            echo '<div class="ps-no-data">' . esc_html__('No security events yet.', 'privacy-shield') . '</div>';
            return;
        }
        
        echo '<div class="ps-feed-timeline">';
        
        foreach ($logs as $log) {
            $this->render_feed_item($log);
        }
        
        echo '</div>';
    }
    
    /**
     * Render single feed item
     */
    private function render_feed_item($log) {
        $event_class = 'ps-event-' . esc_attr($log->event_type);
        $status_class = 'ps-status-' . esc_attr($log->status);
        
        $scoring_system = Privacy_Shield_Scoring_System::get_instance();
        $threat_level = $scoring_system->get_threat_level($log->threat_score);
        $threat_color = $scoring_system->get_threat_color($threat_level);
        
        ?>
        <div class="ps-feed-item <?php echo $event_class; ?> <?php echo $status_class; ?>">
            <div class="ps-feed-icon">
                <?php echo $this->get_event_icon($log->event_type); ?>
            </div>
            <div class="ps-feed-content">
                <div class="ps-feed-header">
                    <strong><?php echo esc_html($this->get_event_title($log->event_type)); ?></strong>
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
    }
    
    /**
     * Get event icon
     */
    private function get_event_icon($event_type) {
        $icons = array(
            'login_success' => '<span class="dashicons dashicons-yes-alt"></span>',
            'login_failed' => '<span class="dashicons dashicons-dismiss"></span>',
            'lockout' => '<span class="dashicons dashicons-lock"></span>',
            'rate_limit' => '<span class="dashicons dashicons-warning"></span>',
            'unlock' => '<span class="dashicons dashicons-unlock"></span>'
        );
        
        return isset($icons[$event_type]) ? $icons[$event_type] : '<span class="dashicons dashicons-info"></span>';
    }
    
    /**
     * Get event title
     */
    private function get_event_title($event_type) {
        $titles = array(
            'login_success' => __('Successful Login', 'privacy-shield'),
            'login_failed' => __('Failed Login Attempt', 'privacy-shield'),
            'lockout' => __('IP Locked Out', 'privacy-shield'),
            'rate_limit' => __('Rate Limit Triggered', 'privacy-shield'),
            'unlock' => __('IP Unlocked', 'privacy-shield')
        );
        
        return isset($titles[$event_type]) ? $titles[$event_type] : ucfirst(str_replace('_', ' ', $event_type));
    }
    
    /**
     * Render high risk IPs table
     */
    private function render_high_risk_ips() {
        $scoring_system = Privacy_Shield_Scoring_System::get_instance();
        $high_risk_ips = $scoring_system->get_high_risk_ips(10);
        
        if (empty($high_risk_ips)) {
            echo '<div class="ps-no-data">' . esc_html__('No high-risk IPs detected.', 'privacy-shield') . '</div>';
            return;
        }
        
        ?>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e('IP Address', 'privacy-shield'); ?></th>
                    <th><?php esc_html_e('Username', 'privacy-shield'); ?></th>
                    <th><?php esc_html_e('Failed Attempts', 'privacy-shield'); ?></th>
                    <th><?php esc_html_e('Threat Score', 'privacy-shield'); ?></th>
                    <th><?php esc_html_e('Threat Level', 'privacy-shield'); ?></th>
                    <th><?php esc_html_e('Last Activity', 'privacy-shield'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($high_risk_ips as $ip_data): ?>
                    <?php
                    $threat_color = $scoring_system->get_threat_color($ip_data->threat_level);
                    ?>
                    <tr>
                        <td><code><?php echo esc_html($ip_data->ip_address); ?></code></td>
                        <td><?php echo esc_html($ip_data->username ?: '-'); ?></td>
                        <td><?php echo esc_html($ip_data->failed_attempts); ?></td>
                        <td>
                            <span class="ps-threat-badge" style="background-color: <?php echo esc_attr($threat_color); ?>">
                                <?php echo esc_html($ip_data->threat_score); ?>/100
                            </span>
                        </td>
                        <td>
                            <span class="ps-level-badge ps-level-<?php echo esc_attr($ip_data->threat_level); ?>">
                                <?php echo esc_html(ucfirst($ip_data->threat_level)); ?>
                            </span>
                        </td>
                        <td><?php echo esc_html(human_time_diff(strtotime($ip_data->updated_at), current_time('timestamp')) . ' ago'); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }
    
    /**
     * Render lockouts page
     */
    public function render_lockouts() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $lockout_manager = Privacy_Shield_Lockout_Manager::get_instance();
        $lockouts = $lockout_manager->get_active_lockouts();
        
        ?>
        <div class="wrap privacy-shield-lockouts">
            <h1><?php echo esc_html__('Active Lockouts', 'privacy-shield'); ?></h1>
            
            <?php if (empty($lockouts)): ?>
                <div class="notice notice-success">
                    <p><?php esc_html_e('No active lockouts at this time.', 'privacy-shield'); ?></p>
                </div>
            <?php else: ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('IP Address', 'privacy-shield'); ?></th>
                            <th><?php esc_html_e('Username', 'privacy-shield'); ?></th>
                            <th><?php esc_html_e('Reason', 'privacy-shield'); ?></th>
                            <th><?php esc_html_e('Locked At', 'privacy-shield'); ?></th>
                            <th><?php esc_html_e('Unlock At', 'privacy-shield'); ?></th>
                            <th><?php esc_html_e('Actions', 'privacy-shield'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lockouts as $lockout): ?>
                            <tr>
                                <td><code><?php echo esc_html($lockout->ip_address); ?></code></td>
                                <td><?php echo esc_html($lockout->username ?: '-'); ?></td>
                                <td><?php echo esc_html($lockout->reason); ?></td>
                                <td><?php echo esc_html(date('Y-m-d H:i:s', strtotime($lockout->locked_at))); ?></td>
                                <td><?php echo esc_html(date('Y-m-d H:i:s', strtotime($lockout->unlock_at))); ?></td>
                                <td>
                                    <button class="button ps-unlock-ip" data-ip="<?php echo esc_attr($lockout->ip_address); ?>">
                                        <?php esc_html_e('Unlock', 'privacy-shield'); ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
}
