<?php
/**
 * Scoring System Class
 * 
 * Calculates threat scores based on user behavior, IP reputation, and login patterns
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Privacy_Shield_Scoring_System {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Constructor
    }
    
    /**
     * Calculate threat score for IP/username combination
     * Score range: 0-100
     * 0-30: Safe (green)
     * 31-60: Warning (yellow)
     * 61-100: Danger (red)
     */
    public function calculate_threat_score($ip_address, $username = null) {
        global $wpdb;
        
        $score = 0;
        $table = $wpdb->prefix . 'privacy_shield_scores';
        
        // Get user data
        $user_data = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE ip_address = %s",
            $ip_address
        ));
        
        if (!$user_data) {
            // New IP, low initial score
            return 10;
        }
        
        // Factor 1: Failed login attempts (0-40 points)
        $failed_attempts = intval($user_data->failed_attempts);
        $failed_score = min(40, $failed_attempts * 8);
        $score += $failed_score;
        
        // Factor 2: Recent failed attempts (0-25 points)
        if ($user_data->last_failed) {
            $minutes_since_failed = $this->get_minutes_since($user_data->last_failed);
            
            // More recent failures = higher score
            if ($minutes_since_failed < 5) {
                $score += 25;
            } elseif ($minutes_since_failed < 15) {
                $score += 15;
            } elseif ($minutes_since_failed < 60) {
                $score += 5;
            }
        }
        
        // Factor 3: Success/Failure ratio (0-20 points)
        $total_attempts = $failed_attempts + intval($user_data->successful_logins);
        if ($total_attempts > 0) {
            $failure_rate = $failed_attempts / $total_attempts;
            $ratio_score = $failure_rate * 20;
            $score += $ratio_score;
        }
        
        // Factor 4: Login frequency (0-15 points)
        $frequency_score = $this->calculate_frequency_score($ip_address);
        $score += $frequency_score;
        
        // Cap at 100
        $score = min(100, $score);
        
        return round($score);
    }
    
    /**
     * Update threat score in database
     */
    public function update_threat_score($ip_address, $username = null) {
        global $wpdb;
        
        $score = $this->calculate_threat_score($ip_address, $username);
        $level = $this->get_threat_level($score);
        
        $wpdb->update(
            $wpdb->prefix . 'privacy_shield_scores',
            array(
                'threat_score' => $score,
                'threat_level' => $level
            ),
            array('ip_address' => $ip_address),
            array('%d', '%s'),
            array('%s')
        );
        
        // Trigger alert if danger level
        if ($level === 'danger') {
            $this->trigger_danger_alert($ip_address, $username, $score);
        }
        
        return array('score' => $score, 'level' => $level);
    }
    
    /**
     * Get threat level based on score
     */
    public function get_threat_level($score) {
        if ($score <= 30) {
            return 'safe';
        } elseif ($score <= 60) {
            return 'warning';
        } else {
            return 'danger';
        }
    }
    
    /**
     * Get color code for threat level
     */
    public function get_threat_color($level) {
        $colors = array(
            'safe' => '#10b981',    // Green
            'warning' => '#f59e0b', // Yellow/Orange
            'danger' => '#ef4444'   // Red
        );
        
        return isset($colors[$level]) ? $colors[$level] : '#6b7280';
    }
    
    /**
     * Calculate frequency score based on login attempts
     */
    private function calculate_frequency_score($ip_address) {
        global $wpdb;
        
        // Count attempts in last hour
        $one_hour_ago = date('Y-m-d H:i:s', strtotime('-1 hour'));
        
        $recent_attempts = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}privacy_shield_logs 
            WHERE ip_address = %s 
            AND created_at > %s",
            $ip_address,
            $one_hour_ago
        ));
        
        // More attempts = higher score
        if ($recent_attempts > 20) {
            return 15;
        } elseif ($recent_attempts > 10) {
            return 10;
        } elseif ($recent_attempts > 5) {
            return 5;
        }
        
        return 0;
    }
    
    /**
     * Get minutes since a timestamp
     */
    private function get_minutes_since($timestamp) {
        $now = current_time('timestamp');
        $then = strtotime($timestamp);
        return round(($now - $then) / 60);
    }
    
    /**
     * Trigger danger level alert
     */
    private function trigger_danger_alert($ip_address, $username, $score) {
        $settings = get_option('privacy_shield_settings');
        
        if (!isset($settings['alert_on_danger']) || !$settings['alert_on_danger']) {
            return;
        }
        
        $alert_system = Privacy_Shield_Alert_System::get_instance();
        
        $message = sprintf(
            "⚠️ DANGER ALERT\n\nIP: %s\nUsername: %s\nThreat Score: %d/100\n\nImmediate action may be required.",
            $ip_address,
            $username ?: 'Unknown',
            $score
        );
        
        $alert_system->send_alert('danger_score', $message);
    }
    
    /**
     * Get all high-risk IPs
     */
    public function get_high_risk_ips($limit = 10) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}privacy_shield_scores 
            WHERE threat_level IN ('warning', 'danger')
            ORDER BY threat_score DESC, updated_at DESC
            LIMIT %d",
            $limit
        ));
    }
    
    /**
     * Get score statistics
     */
    public function get_score_statistics() {
        global $wpdb;
        
        $stats = $wpdb->get_row(
            "SELECT 
                COUNT(*) as total_ips,
                SUM(CASE WHEN threat_level = 'safe' THEN 1 ELSE 0 END) as safe_count,
                SUM(CASE WHEN threat_level = 'warning' THEN 1 ELSE 0 END) as warning_count,
                SUM(CASE WHEN threat_level = 'danger' THEN 1 ELSE 0 END) as danger_count,
                AVG(threat_score) as avg_score
            FROM {$wpdb->prefix}privacy_shield_scores"
        );
        
        return $stats;
    }
    
    /**
     * Reset score for an IP
     */
    public function reset_score($ip_address) {
        global $wpdb;
        
        return $wpdb->update(
            $wpdb->prefix . 'privacy_shield_scores',
            array(
                'failed_attempts' => 0,
                'threat_score' => 0,
                'threat_level' => 'safe'
            ),
            array('ip_address' => $ip_address),
            array('%d', '%d', '%s'),
            array('%s')
        );
    }
}
