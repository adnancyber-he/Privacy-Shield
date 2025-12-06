<?php
/**
 * Alert System Class
 * 
 * Sends alerts via Telegram and WhatsApp when security events occur
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Privacy_Shield_Alert_System {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Schedule alert processing
        add_action('privacy_shield_process_alerts', array($this, 'process_pending_alerts'));
        
        if (!wp_next_scheduled('privacy_shield_process_alerts')) {
            wp_schedule_event(time(), 'hourly', 'privacy_shield_process_alerts');
        }
    }
    
    /**
     * Send alert through configured channels
     */
    public function send_alert($alert_type, $message) {
        global $wpdb;
        
        $settings = get_option('privacy_shield_settings');
        
        // Queue alert for Telegram
        if (!empty($settings['enable_telegram']) && !empty($settings['telegram_bot_token'])) {
            $this->queue_alert($alert_type, 'telegram', $message);
            $this->send_telegram($message);
        }
        
        // Queue alert for WhatsApp
        if (!empty($settings['enable_whatsapp']) && !empty($settings['whatsapp_api_key'])) {
            $this->queue_alert($alert_type, 'whatsapp', $message);
            $this->send_whatsapp($message);
        }
    }
    
    /**
     * Queue alert in database
     */
    private function queue_alert($alert_type, $channel, $message) {
        global $wpdb;
        
        $wpdb->insert(
            $wpdb->prefix . 'privacy_shield_alerts',
            array(
                'alert_type' => $alert_type,
                'channel' => $channel,
                'message' => $message,
                'status' => 'pending',
                'created_at' => current_time('mysql')
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );
    }
    
    /**
     * Send Telegram notification
     */
    private function send_telegram($message) {
        $settings = get_option('privacy_shield_settings');
        
        $bot_token = $settings['telegram_bot_token'];
        $chat_id = $settings['telegram_chat_id'];
        
        if (empty($bot_token) || empty($chat_id)) {
            return false;
        }
        
        $url = "https://api.telegram.org/bot{$bot_token}/sendMessage";
        
        $data = array(
            'chat_id' => $chat_id,
            'text' => $message,
            'parse_mode' => 'HTML'
        );
        
        $response = wp_remote_post($url, array(
            'body' => $data,
            'timeout' => 10
        ));
        
        if (is_wp_error($response)) {
            $this->log_alert_error('telegram', $response->get_error_message());
            return false;
        }
        
        $body = wp_remote_retrieve_body($response);
        $result = json_decode($body, true);
        
        if (isset($result['ok']) && $result['ok']) {
            $this->update_alert_status('telegram', 'sent');
            return true;
        }
        
        $this->log_alert_error('telegram', 'Failed to send message');
        return false;
    }
    
    /**
     * Send WhatsApp notification
     * Note: This uses a generic API format. Adjust based on your WhatsApp provider (Twilio, etc.)
     */
    private function send_whatsapp($message) {
        $settings = get_option('privacy_shield_settings');
        
        $api_key = $settings['whatsapp_api_key'];
        $phone = $settings['whatsapp_phone'];
        
        if (empty($api_key) || empty($phone)) {
            return false;
        }
        
        // Example using Twilio-like API
        // Adjust this based on your actual WhatsApp API provider
        $url = "https://api.whatsapp.com/send"; // Replace with actual API endpoint
        
        $data = array(
            'phone' => $phone,
            'message' => $message,
            'api_key' => $api_key
        );
        
        $response = wp_remote_post($url, array(
            'body' => json_encode($data),
            'headers' => array(
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $api_key
            ),
            'timeout' => 10
        ));
        
        if (is_wp_error($response)) {
            $this->log_alert_error('whatsapp', $response->get_error_message());
            return false;
        }
        
        $code = wp_remote_retrieve_response_code($response);
        
        if ($code >= 200 && $code < 300) {
            $this->update_alert_status('whatsapp', 'sent');
            return true;
        }
        
        $this->log_alert_error('whatsapp', 'Failed to send message');
        return false;
    }
    
    /**
     * Update alert status
     */
    private function update_alert_status($channel, $status) {
        global $wpdb;
        
        $wpdb->update(
            $wpdb->prefix . 'privacy_shield_alerts',
            array(
                'status' => $status,
                'sent_at' => current_time('mysql')
            ),
            array(
                'channel' => $channel,
                'status' => 'pending'
            ),
            array('%s', '%s'),
            array('%s', '%s')
        );
    }
    
    /**
     * Log alert error
     */
    private function log_alert_error($channel, $error_message) {
        global $wpdb;
        
        $wpdb->insert(
            $wpdb->prefix . 'privacy_shield_logs',
            array(
                'event_type' => 'alert_error',
                'ip_address' => '0.0.0.0',
                'status' => 'error',
                'message' => "Alert failed ({$channel}): {$error_message}",
                'created_at' => current_time('mysql')
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );
    }
    
    /**
     * Process pending alerts (scheduled task)
     */
    public function process_pending_alerts() {
        global $wpdb;
        
        // Get pending alerts older than 5 minutes
        $pending_alerts = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}privacy_shield_alerts 
            WHERE status = 'pending' 
            AND created_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
            LIMIT 10"
        );
        
        foreach ($pending_alerts as $alert) {
            if ($alert->channel === 'telegram') {
                $this->send_telegram($alert->message);
            } elseif ($alert->channel === 'whatsapp') {
                $this->send_whatsapp($alert->message);
            }
        }
    }
    
    /**
     * Test alert configuration
     */
    public function test_alert($channel) {
        $message = "🔔 Test Alert from Privacy Shield\n\nThis is a test message to verify your alert configuration is working correctly.\n\nTime: " . current_time('mysql');
        
        if ($channel === 'telegram') {
            return $this->send_telegram($message);
        } elseif ($channel === 'whatsapp') {
            return $this->send_whatsapp($message);
        }
        
        return false;
    }
    
    /**
     * Get alert history
     */
    public function get_alert_history($limit = 50) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}privacy_shield_alerts 
            ORDER BY created_at DESC 
            LIMIT %d",
            $limit
        ));
    }
    
    /**
     * Get alert statistics
     */
    public function get_alert_stats() {
        global $wpdb;
        
        return $wpdb->get_row(
            "SELECT 
                COUNT(*) as total_alerts,
                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent_count,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN channel = 'telegram' THEN 1 ELSE 0 END) as telegram_count,
                SUM(CASE WHEN channel = 'whatsapp' THEN 1 ELSE 0 END) as whatsapp_count
            FROM {$wpdb->prefix}privacy_shield_alerts"
        );
    }
}
