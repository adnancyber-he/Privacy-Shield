<?php
/**
 * Security Monitor Class
 * 
 * Monitors login attempts, tracks IP addresses, and detects suspicious activity
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Privacy_Shield_Security_Monitor {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->init_hooks();
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        // Monitor login attempts
        add_action('wp_login', array($this, 'log_successful_login'), 10, 2);
        add_action('wp_login_failed', array($this, 'log_failed_login'), 10, 2);
        
        // Monitor authentication
        add_filter('authenticate', array($this, 'check_lockout'), 30, 3);
        
        // Rate limiting
        add_action('login_form', array($this, 'check_rate_limit'));
    }
    
    /**
     * Log successful login
     */
    public function log_successful_login($user_login, $user) {
        global $wpdb;
        
        $ip_address = $this->get_client_ip();
        $user_agent = $this->get_user_agent();
        $geo_data = $this->get_geolocation($ip_address);
        
        // Insert log entry
        $wpdb->insert(
            $wpdb->prefix . 'privacy_shield_logs',
            array(
                'event_type' => 'login_success',
                'username' => $user_login,
                'ip_address' => $ip_address,
                'country' => $geo_data['country'],
                'city' => $geo_data['city'],
                'user_agent' => $user_agent,
                'status' => 'success',
                'message' => 'User logged in successfully',
                'created_at' => current_time('mysql')
            ),
            array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s')
        );
        
        // Update user score
        $this->update_user_score($ip_address, $user_login, 'success');
    }
    
    /**
     * Log failed login attempt
     */
    public function log_failed_login($username, $error) {
        global $wpdb;
        
        $ip_address = $this->get_client_ip();
        $user_agent = $this->get_user_agent();
        $geo_data = $this->get_geolocation($ip_address);
        
        // Calculate threat score
        $scoring_system = Privacy_Shield_Scoring_System::get_instance();
        $threat_score = $scoring_system->calculate_threat_score($ip_address, $username);
        
        // Insert log entry
        $wpdb->insert(
            $wpdb->prefix . 'privacy_shield_logs',
            array(
                'event_type' => 'login_failed',
                'username' => $username,
                'ip_address' => $ip_address,
                'country' => $geo_data['country'],
                'city' => $geo_data['city'],
                'user_agent' => $user_agent,
                'threat_score' => $threat_score,
                'status' => 'failed',
                'message' => 'Failed login attempt',
                'created_at' => current_time('mysql')
            ),
            array('%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s')
        );
        
        // Update user score
        $this->update_user_score($ip_address, $username, 'failed');
        
        // Check if lockout is needed
        $lockout_manager = Privacy_Shield_Lockout_Manager::get_instance();
        $lockout_manager->check_and_lockout($ip_address, $username, $threat_score);
    }
    
    /**
     * Check if IP is locked out
     */
    public function check_lockout($user, $username, $password) {
        // Skip if empty username or password
        if (empty($username) || empty($password)) {
            return $user;
        }
        
        $ip_address = $this->get_client_ip();
        $lockout_manager = Privacy_Shield_Lockout_Manager::get_instance();
        
        if ($lockout_manager->is_locked_out($ip_address)) {
            $unlock_time = $lockout_manager->get_unlock_time($ip_address);
            
            return new WP_Error(
                'privacy_shield_locked',
                sprintf(
                    __('Your IP address has been temporarily blocked due to suspicious activity. Please try again after %s.', 'privacy-shield'),
                    $unlock_time
                )
            );
        }
        
        return $user;
    }
    
    /**
     * Check rate limiting
     */
    public function check_rate_limit() {
        global $wpdb;
        
        $settings = get_option('privacy_shield_settings');
        $ip_address = $this->get_client_ip();
        
        $window = intval($settings['rate_limit_window']);
        $max_attempts = intval($settings['rate_limit_attempts']);
        
        // Count recent attempts
        $time_threshold = date('Y-m-d H:i:s', strtotime("-{$window} minutes"));
        
        $attempt_count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}privacy_shield_logs 
            WHERE ip_address = %s 
            AND created_at > %s",
            $ip_address,
            $time_threshold
        ));
        
        if ($attempt_count >= $max_attempts) {
            // Log rate limit trigger
            $wpdb->insert(
                $wpdb->prefix . 'privacy_shield_logs',
                array(
                    'event_type' => 'rate_limit',
                    'ip_address' => $ip_address,
                    'status' => 'blocked',
                    'message' => "Rate limit exceeded: {$attempt_count} attempts in {$window} minutes",
                    'created_at' => current_time('mysql')
                ),
                array('%s', '%s', '%s', '%s', '%s')
            );
            
            wp_die(
                sprintf(
                    __('Too many login attempts. Please wait %d minutes before trying again.', 'privacy-shield'),
                    $window
                ),
                __('Rate Limit Exceeded', 'privacy-shield'),
                array('response' => 429)
            );
        }
    }
    
    /**
     * Update user score
     */
    private function update_user_score($ip_address, $username, $result) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'privacy_shield_scores';
        
        // Check if record exists
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE ip_address = %s",
            $ip_address
        ));
        
        if ($existing) {
            // Update existing record
            if ($result === 'success') {
                $wpdb->query($wpdb->prepare(
                    "UPDATE $table SET 
                    successful_logins = successful_logins + 1,
                    last_success = %s,
                    username = %s
                    WHERE ip_address = %s",
                    current_time('mysql'),
                    $username,
                    $ip_address
                ));
            } else {
                $wpdb->query($wpdb->prepare(
                    "UPDATE $table SET 
                    failed_attempts = failed_attempts + 1,
                    last_failed = %s,
                    username = %s
                    WHERE ip_address = %s",
                    current_time('mysql'),
                    $username,
                    $ip_address
                ));
            }
        } else {
            // Insert new record
            $wpdb->insert(
                $table,
                array(
                    'ip_address' => $ip_address,
                    'username' => $username,
                    'failed_attempts' => ($result === 'failed') ? 1 : 0,
                    'successful_logins' => ($result === 'success') ? 1 : 0,
                    'last_failed' => ($result === 'failed') ? current_time('mysql') : null,
                    'last_success' => ($result === 'success') ? current_time('mysql') : null
                ),
                array('%s', '%s', '%d', '%d', '%s', '%s')
            );
        }
        
        // Recalculate threat score
        $scoring_system = Privacy_Shield_Scoring_System::get_instance();
        $scoring_system->update_threat_score($ip_address, $username);
    }
    
    /**
     * Get client IP address
     */
    public function get_client_ip() {
        $ip_keys = array(
            'HTTP_CF_CONNECTING_IP',  // CloudFlare
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'HTTP_CLIENT_IP',
            'REMOTE_ADDR'
        );
        
        foreach ($ip_keys as $key) {
            if (array_key_exists($key, $_SERVER)) {
                $ip = explode(',', $_SERVER[$key]);
                $ip = trim($ip[0]);
                
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        
        return '0.0.0.0';
    }
    
    /**
     * Get user agent
     */
    private function get_user_agent() {
        return isset($_SERVER['HTTP_USER_AGENT']) ? 
            sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : 
            'Unknown';
    }
    
    /**
     * Get geolocation data for IP
     */
    private function get_geolocation($ip_address) {
        // Skip for local IPs
        if ($ip_address === '127.0.0.1' || $ip_address === '::1' || $ip_address === '0.0.0.0') {
            return array('country' => 'Local', 'city' => 'Local');
        }
        
        // Check cache first
        $cache_key = 'privacy_shield_geo_' . md5($ip_address);
        $cached = get_transient($cache_key);
        
        if ($cached !== false) {
            return $cached;
        }
        
        // Fetch from API
        $response = wp_remote_get("http://ip-api.com/json/{$ip_address}?fields=status,country,city", array(
            'timeout' => 5
        ));
        
        if (is_wp_error($response)) {
            return array('country' => 'Unknown', 'city' => 'Unknown');
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (isset($data['status']) && $data['status'] === 'success') {
            $geo_data = array(
                'country' => $data['country'] ?? 'Unknown',
                'city' => $data['city'] ?? 'Unknown'
            );
            
            // Cache for 24 hours
            set_transient($cache_key, $geo_data, DAY_IN_SECONDS);
            
            return $geo_data;
        }
        
        return array('country' => 'Unknown', 'city' => 'Unknown');
    }
}
