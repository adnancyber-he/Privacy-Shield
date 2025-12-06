<?php
/**
 * Admin Settings Class
 * 
 * Creates the settings page for Privacy Shield configuration
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Privacy_Shield_Admin_Settings {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
    }
    
    /**
     * Add settings page to menu
     */
    public function add_settings_page() {
        add_submenu_page(
            'privacy-shield',
            __('Settings', 'privacy-shield'),
            __('Settings', 'privacy-shield'),
            'manage_options',
            'privacy-shield-settings',
            array($this, 'render_settings_page')
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        register_setting('privacy_shield_settings', 'privacy_shield_settings', array(
            'sanitize_callback' => array($this, 'sanitize_settings')
        ));
    }
    
    /**
     * Sanitize settings
     */
    public function sanitize_settings($input) {
        $sanitized = array();
        
        // Lockout settings
        $sanitized['lockout_threshold'] = absint($input['lockout_threshold'] ?? 5);
        $sanitized['lockout_duration'] = absint($input['lockout_duration'] ?? 30);
        $sanitized['rate_limit_window'] = absint($input['rate_limit_window'] ?? 5);
        $sanitized['rate_limit_attempts'] = absint($input['rate_limit_attempts'] ?? 10);
        $sanitized['danger_score_threshold'] = absint($input['danger_score_threshold'] ?? 60);
        
        // Telegram settings
        $sanitized['enable_telegram'] = isset($input['enable_telegram']) ? true : false;
        $sanitized['telegram_bot_token'] = sanitize_text_field($input['telegram_bot_token'] ?? '');
        $sanitized['telegram_chat_id'] = sanitize_text_field($input['telegram_chat_id'] ?? '');
        
        // WhatsApp settings
        $sanitized['enable_whatsapp'] = isset($input['enable_whatsapp']) ? true : false;
        $sanitized['whatsapp_api_key'] = sanitize_text_field($input['whatsapp_api_key'] ?? '');
        $sanitized['whatsapp_phone'] = sanitize_text_field($input['whatsapp_phone'] ?? '');
        
        // Alert settings
        $sanitized['alert_on_danger'] = isset($input['alert_on_danger']) ? true : false;
        $sanitized['alert_on_lockout'] = isset($input['alert_on_lockout']) ? true : false;
        
        // IP lists
        $sanitized['ip_whitelist'] = $this->sanitize_ip_list($input['ip_whitelist'] ?? '');
        $sanitized['ip_blacklist'] = $this->sanitize_ip_list($input['ip_blacklist'] ?? '');
        
        return $sanitized;
    }
    
    /**
     * Sanitize IP list
     */
    private function sanitize_ip_list($input) {
        if (is_array($input)) {
            return array_map('sanitize_text_field', $input);
        }
        
        $ips = explode("\n", $input);
        $sanitized = array();
        
        foreach ($ips as $ip) {
            $ip = trim($ip);
            if (!empty($ip) && filter_var($ip, FILTER_VALIDATE_IP)) {
                $sanitized[] = $ip;
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Handle form submission
        if (isset($_POST['privacy_shield_settings_submit'])) {
            check_admin_referer('privacy_shield_settings_nonce');
            
            $settings = $this->sanitize_settings($_POST['privacy_shield_settings']);
            update_option('privacy_shield_settings', $settings);
            
            echo '<div class="notice notice-success"><p>' . esc_html__('Settings saved successfully!', 'privacy-shield') . '</p></div>';
        }
        
        $settings = get_option('privacy_shield_settings');
        
        ?>
        <div class="wrap privacy-shield-settings">
            <h1><?php echo esc_html__('Privacy Shield Settings', 'privacy-shield'); ?></h1>
            
            <form method="post" action="">
                <?php wp_nonce_field('privacy_shield_settings_nonce'); ?>
                
                <div class="ps-settings-tabs">
                    <nav class="nav-tab-wrapper">
                        <a href="#general" class="nav-tab nav-tab-active"><?php esc_html_e('General', 'privacy-shield'); ?></a>
                        <a href="#alerts" class="nav-tab"><?php esc_html_e('Alerts', 'privacy-shield'); ?></a>
                        <a href="#ip-lists" class="nav-tab"><?php esc_html_e('IP Lists', 'privacy-shield'); ?></a>
                        <a href="#advanced" class="nav-tab"><?php esc_html_e('Advanced', 'privacy-shield'); ?></a>
                    </nav>
                    
                    <!-- General Settings Tab -->
                    <div id="general" class="ps-tab-content ps-tab-active">
                        <h2><?php esc_html_e('General Security Settings', 'privacy-shield'); ?></h2>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="lockout_threshold"><?php esc_html_e('Failed Login Threshold', 'privacy-shield'); ?></label>
                                </th>
                                <td>
                                    <input type="number" id="lockout_threshold" name="privacy_shield_settings[lockout_threshold]" 
                                           value="<?php echo esc_attr($settings['lockout_threshold']); ?>" min="1" max="20" />
                                    <p class="description"><?php esc_html_e('Number of failed login attempts before lockout', 'privacy-shield'); ?></p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="lockout_duration"><?php esc_html_e('Lockout Duration (minutes)', 'privacy-shield'); ?></label>
                                </th>
                                <td>
                                    <input type="number" id="lockout_duration" name="privacy_shield_settings[lockout_duration]" 
                                           value="<?php echo esc_attr($settings['lockout_duration']); ?>" min="5" max="1440" />
                                    <p class="description"><?php esc_html_e('How long to block an IP address', 'privacy-shield'); ?></p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="danger_score_threshold"><?php esc_html_e('Danger Score Threshold', 'privacy-shield'); ?></label>
                                </th>
                                <td>
                                    <input type="number" id="danger_score_threshold" name="privacy_shield_settings[danger_score_threshold]" 
                                           value="<?php echo esc_attr($settings['danger_score_threshold']); ?>" min="30" max="100" />
                                    <p class="description"><?php esc_html_e('Threat score that triggers automatic lockout (0-100)', 'privacy-shield'); ?></p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="rate_limit_window"><?php esc_html_e('Rate Limit Window (minutes)', 'privacy-shield'); ?></label>
                                </th>
                                <td>
                                    <input type="number" id="rate_limit_window" name="privacy_shield_settings[rate_limit_window]" 
                                           value="<?php echo esc_attr($settings['rate_limit_window']); ?>" min="1" max="60" />
                                    <p class="description"><?php esc_html_e('Time window for rate limiting', 'privacy-shield'); ?></p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="rate_limit_attempts"><?php esc_html_e('Rate Limit Max Attempts', 'privacy-shield'); ?></label>
                                </th>
                                <td>
                                    <input type="number" id="rate_limit_attempts" name="privacy_shield_settings[rate_limit_attempts]" 
                                           value="<?php echo esc_attr($settings['rate_limit_attempts']); ?>" min="5" max="100" />
                                    <p class="description"><?php esc_html_e('Maximum login attempts within the time window', 'privacy-shield'); ?></p>
                                </td>
                            </tr>
                        </table>
                    </div>
                    
                    <!-- Alerts Tab -->
                    <div id="alerts" class="ps-tab-content">
                        <h2><?php esc_html_e('Alert Configuration', 'privacy-shield'); ?></h2>
                        
                        <h3><?php esc_html_e('Alert Triggers', 'privacy-shield'); ?></h3>
                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e('Alert Conditions', 'privacy-shield'); ?></th>
                                <td>
                                    <label>
                                        <input type="checkbox" name="privacy_shield_settings[alert_on_danger]" 
                                               <?php checked($settings['alert_on_danger'], true); ?> />
                                        <?php esc_html_e('Send alert when threat score reaches danger level', 'privacy-shield'); ?>
                                    </label><br>
                                    <label>
                                        <input type="checkbox" name="privacy_shield_settings[alert_on_lockout]" 
                                               <?php checked($settings['alert_on_lockout'], true); ?> />
                                        <?php esc_html_e('Send alert when IP is locked out', 'privacy-shield'); ?>
                                    </label>
                                </td>
                            </tr>
                        </table>
                        
                        <h3><?php esc_html_e('Telegram Configuration', 'privacy-shield'); ?></h3>
                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e('Enable Telegram', 'privacy-shield'); ?></th>
                                <td>
                                    <label>
                                        <input type="checkbox" name="privacy_shield_settings[enable_telegram]" 
                                               <?php checked($settings['enable_telegram'], true); ?> />
                                        <?php esc_html_e('Send alerts via Telegram', 'privacy-shield'); ?>
                                    </label>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="telegram_bot_token"><?php esc_html_e('Bot Token', 'privacy-shield'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="telegram_bot_token" name="privacy_shield_settings[telegram_bot_token]" 
                                           value="<?php echo esc_attr($settings['telegram_bot_token']); ?>" class="regular-text" />
                                    <p class="description"><?php esc_html_e('Get your bot token from @BotFather on Telegram', 'privacy-shield'); ?></p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="telegram_chat_id"><?php esc_html_e('Chat ID', 'privacy-shield'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="telegram_chat_id" name="privacy_shield_settings[telegram_chat_id]" 
                                           value="<?php echo esc_attr($settings['telegram_chat_id']); ?>" class="regular-text" />
                                    <p class="description"><?php esc_html_e('Your Telegram chat ID', 'privacy-shield'); ?></p>
                                    <button type="button" class="button ps-test-alert" data-channel="telegram">
                                        <?php esc_html_e('Test Telegram Alert', 'privacy-shield'); ?>
                                    </button>
                                </td>
                            </tr>
                        </table>
                        
                        <h3><?php esc_html_e('WhatsApp Configuration', 'privacy-shield'); ?></h3>
                        <table class="form-table">
                            <tr>
                                <th scope="row"><?php esc_html_e('Enable WhatsApp', 'privacy-shield'); ?></th>
                                <td>
                                    <label>
                                        <input type="checkbox" name="privacy_shield_settings[enable_whatsapp]" 
                                               <?php checked($settings['enable_whatsapp'], true); ?> />
                                        <?php esc_html_e('Send alerts via WhatsApp', 'privacy-shield'); ?>
                                    </label>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="whatsapp_api_key"><?php esc_html_e('API Key', 'privacy-shield'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="whatsapp_api_key" name="privacy_shield_settings[whatsapp_api_key]" 
                                           value="<?php echo esc_attr($settings['whatsapp_api_key']); ?>" class="regular-text" />
                                    <p class="description"><?php esc_html_e('WhatsApp Business API key or Twilio credentials', 'privacy-shield'); ?></p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="whatsapp_phone"><?php esc_html_e('Phone Number', 'privacy-shield'); ?></label>
                                </th>
                                <td>
                                    <input type="text" id="whatsapp_phone" name="privacy_shield_settings[whatsapp_phone]" 
                                           value="<?php echo esc_attr($settings['whatsapp_phone']); ?>" class="regular-text" />
                                    <p class="description"><?php esc_html_e('Phone number to receive alerts (with country code)', 'privacy-shield'); ?></p>
                                    <button type="button" class="button ps-test-alert" data-channel="whatsapp">
                                        <?php esc_html_e('Test WhatsApp Alert', 'privacy-shield'); ?>
                                    </button>
                                </td>
                            </tr>
                        </table>
                    </div>
                    
                    <!-- IP Lists Tab -->
                    <div id="ip-lists" class="ps-tab-content">
                        <h2><?php esc_html_e('IP Whitelist & Blacklist', 'privacy-shield'); ?></h2>
                        
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="ip_whitelist"><?php esc_html_e('IP Whitelist', 'privacy-shield'); ?></label>
                                </th>
                                <td>
                                    <textarea id="ip_whitelist" name="privacy_shield_settings[ip_whitelist]" 
                                              rows="5" class="large-text"><?php echo esc_textarea(implode("\n", $settings['ip_whitelist'])); ?></textarea>
                                    <p class="description"><?php esc_html_e('IPs that will never be blocked (one per line)', 'privacy-shield'); ?></p>
                                </td>
                            </tr>
                            
                            <tr>
                                <th scope="row">
                                    <label for="ip_blacklist"><?php esc_html_e('IP Blacklist', 'privacy-shield'); ?></label>
                                </th>
                                <td>
                                    <textarea id="ip_blacklist" name="privacy_shield_settings[ip_blacklist]" 
                                              rows="5" class="large-text"><?php echo esc_textarea(implode("\n", $settings['ip_blacklist'])); ?></textarea>
                                    <p class="description"><?php esc_html_e('IPs that will be permanently blocked (one per line)', 'privacy-shield'); ?></p>
                                </td>
                            </tr>
                        </table>
                    </div>
                    
                    <!-- Advanced Tab -->
                    <div id="advanced" class="ps-tab-content">
                        <h2><?php esc_html_e('Advanced Options', 'privacy-shield'); ?></h2>
                        
                        <div class="ps-danger-zone">
                            <h3><?php esc_html_e('Danger Zone', 'privacy-shield'); ?></h3>
                            <p><?php esc_html_e('These actions cannot be undone.', 'privacy-shield'); ?></p>
                            
                            <button type="button" class="button button-secondary ps-clear-logs">
                                <?php esc_html_e('Clear All Logs', 'privacy-shield'); ?>
                            </button>
                            
                            <button type="button" class="button button-secondary ps-reset-scores">
                                <?php esc_html_e('Reset All Threat Scores', 'privacy-shield'); ?>
                            </button>
                            
                            <button type="button" class="button button-secondary ps-unlock-all">
                                <?php esc_html_e('Unlock All IPs', 'privacy-shield'); ?>
                            </button>
                        </div>
                    </div>
                </div>
                
                <p class="submit">
                    <input type="submit" name="privacy_shield_settings_submit" class="button button-primary" 
                           value="<?php esc_attr_e('Save Settings', 'privacy-shield'); ?>" />
                </p>
            </form>
        </div>
        <?php
    }
}
