<?php
/**
 * Lockout Manager Class
 * 
 * Manages automatic IP blocking and cooldown timers
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Privacy_Shield_Lockout_Manager {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Schedule cleanup of expired lockouts
        add_action('init', array($this, 'cleanup_expired_lockouts'));
    }
    
    /**
     * Check if lockout is needed and apply it
     */
    public function check_and_lockout($ip_address, $username, $threat_score) {
        $settings = get_option('privacy_shield_settings');
        
        // Check whitelist
        if (in_array($ip_address, $settings['ip_whitelist'])) {
            return false;
        }
        
        // Check blacklist - immediate lockout
        if (in_array($ip_address, $settings['ip_blacklist'])) {
            $this->apply_lockout($ip_address, $username, 'IP is blacklisted', 999999);
            return true;
        }
        
        // Check threat score threshold
        $danger_threshold = intval($settings['danger_score_threshold']);
        if ($threat_score >= $danger_threshold) {
            $duration = intval($settings['lockout_duration']);
            $this->apply_lockout($ip_address, $username, "Threat score exceeded threshold ({$threat_score}/100)", $duration);
            return true;
        }
        
        // Check failed attempts threshold
        $lockout_threshold = intval($settings['lockout_threshold']);
        $failed_count = $this->get_failed_attempts_count($ip_address);
        
        if ($failed_count >= $lockout_threshold) {
            $duration = intval($settings['lockout_duration']);
            $this->apply_lockout($ip_address, $username, "Too many failed login attempts ({$failed_count})", $duration);
            return true;
        }
        
        return false;
    }
    
    /**
     * Apply lockout to an IP address
     */
    public function apply_lockout($ip_address, $username, $reason, $duration_minutes) {
        global $wpdb;
        
        $unlock_at = date('Y-m-d H:i:s', strtotime("+{$duration_minutes} minutes"));
        
        // Check if already locked
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}privacy_shield_lockouts 
            WHERE ip_address = %s AND is_active = 1",
            $ip_address
        ));
        
        if ($existing) {
            // Update existing lockout
            $wpdb->update(
                $wpdb->prefix . 'privacy_shield_lockouts',
                array(
                    'reason' => $reason,
                    'unlock_at' => $unlock_at,
                    'locked_at' => current_time('mysql')
                ),
                array('ip_address' => $ip_address),
                array('%s', '%s', '%s'),
                array('%s')
            );
        } else {
            // Create new lockout
            $wpdb->insert(
                $wpdb->prefix . 'privacy_shield_lockouts',
                array(
                    'ip_address' => $ip_address,
                    'username' => $username,
                    'reason' => $reason,
                    'locked_at' => current_time('mysql'),
                    'unlock_at' => $unlock_at,
                    'is_active' => 1
                ),
                array('%s', '%s', '%s', '%s', '%s', '%d')
            );
        }
        
        // Log the lockout event
        $wpdb->insert(
            $wpdb->prefix . 'privacy_shield_logs',
            array(
                'event_type' => 'lockout',
                'username' => $username,
                'ip_address' => $ip_address,
                'status' => 'locked',
                'message' => "IP locked out: {$reason}. Unlock at: {$unlock_at}",
                'created_at' => current_time('mysql')
            ),
            array('%s', '%s', '%s', '%s', '%s', '%s')
        );
        
        // Send alert
        $this->send_lockout_alert($ip_address, $username, $reason, $unlock_at);
    }
    
    /**
     * Check if IP is currently locked out
     */
    public function is_locked_out($ip_address) {
        global $wpdb;
        
        $lockout = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}privacy_shield_lockouts 
            WHERE ip_address = %s 
            AND is_active = 1 
            AND unlock_at > %s",
            $ip_address,
            current_time('mysql')
        ));
        
        return !empty($lockout);
    }
    
    /**
     * Get unlock time for locked IP
     */
    public function get_unlock_time($ip_address) {
        global $wpdb;
        
        $lockout = $wpdb->get_row($wpdb->prepare(
            "SELECT unlock_at FROM {$wpdb->prefix}privacy_shield_lockouts 
            WHERE ip_address = %s AND is_active = 1",
            $ip_address
        ));
        
        if ($lockout) {
            return human_time_diff(current_time('timestamp'), strtotime($lockout->unlock_at));
        }
        
        return '';
    }
    
    /**
     * Manually unlock an IP address
     */
    public function unlock_ip($ip_address) {
        global $wpdb;
        
        $result = $wpdb->update(
            $wpdb->prefix . 'privacy_shield_lockouts',
            array('is_active' => 0),
            array('ip_address' => $ip_address),
            array('%d'),
            array('%s')
        );
        
        if ($result) {
            // Log the unlock
            $wpdb->insert(
                $wpdb->prefix . 'privacy_shield_logs',
                array(
                    'event_type' => 'unlock',
                    'ip_address' => $ip_address,
                    'status' => 'unlocked',
                    'message' => 'IP manually unlocked by administrator',
                    'created_at' => current_time('mysql')
                ),
                array('%s', '%s', '%s', '%s', '%s')
            );
            
            // Reset score
            $scoring_system = Privacy_Shield_Scoring_System::get_instance();
            $scoring_system->reset_score($ip_address);
        }
        
        return $result;
    }
    
    /**
     * Get all active lockouts
     */
    public function get_active_lockouts() {
        global $wpdb;
        
        return $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}privacy_shield_lockouts 
            WHERE is_active = 1 
            ORDER BY locked_at DESC"
        );
    }
    
    /**
     * Cleanup expired lockouts
     */
    public function cleanup_expired_lockouts() {
        global $wpdb;
        
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}privacy_shield_lockouts 
            SET is_active = 0 
            WHERE unlock_at < %s AND is_active = 1",
            current_time('mysql')
        ));
    }
    
    /**
     * Get failed attempts count for IP
     */
    private function get_failed_attempts_count($ip_address) {
        global $wpdb;
        
        $user_data = $wpdb->get_row($wpdb->prepare(
            "SELECT failed_attempts FROM {$wpdb->prefix}privacy_shield_scores 
            WHERE ip_address = %s",
            $ip_address
        ));
        
        return $user_data ? intval($user_data->failed_attempts) : 0;
    }
    
    /**
     * Send lockout alert
     */
    private function send_lockout_alert($ip_address, $username, $reason, $unlock_at) {
        $settings = get_option('privacy_shield_settings');
        
        if (!isset($settings['alert_on_lockout']) || !$settings['alert_on_lockout']) {
            return;
        }
        
        $alert_system = Privacy_Shield_Alert_System::get_instance();
        
        $message = sprintf(
            "🔒 LOCKOUT ALERT\n\nIP: %s\nUsername: %s\nReason: %s\nUnlock Time: %s",
            $ip_address,
            $username ?: 'Unknown',
            $reason,
            date('Y-m-d H:i:s', strtotime($unlock_at))
        );
        
        $alert_system->send_alert('lockout', $message);
    }
}
