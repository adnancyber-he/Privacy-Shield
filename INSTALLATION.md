# Privacy Shield Installation Guide

Complete step-by-step installation and configuration guide for Privacy Shield WordPress plugin.

## Table of Contents

1. [Pre-Installation Checklist](#pre-installation-checklist)
2. [Installation Methods](#installation-methods)
3. [First-Time Configuration](#first-time-configuration)
4. [API Setup](#api-setup)
5. [Testing](#testing)
6. [Troubleshooting](#troubleshooting)

## Pre-Installation Checklist

Before installing Privacy Shield, ensure you have:

- [ ] WordPress 5.8 or higher
- [ ] PHP 7.4 or higher
- [ ] MySQL 5.6 or higher
- [ ] Administrator access to WordPress
- [ ] FTP access (for manual installation)
- [ ] Backup of your WordPress site

## Installation Methods

### Method 1: WordPress Admin Upload (Recommended)

**Step 1:** Prepare the plugin
```
1. Download the privacy-shield folder
2. Create a ZIP file of the entire folder
   - On Windows: Right-click → Send to → Compressed folder
   - On Mac: Right-click → Compress
```

**Step 2:** Upload to WordPress
```
1. Log in to WordPress Admin
2. Navigate to Plugins → Add New
3. Click "Upload Plugin" button
4. Click "Choose File" and select privacy-shield.zip
5. Click "Install Now"
6. Wait for installation to complete
```

**Step 3:** Activate
```
1. Click "Activate Plugin" button
2. You'll see "Privacy Shield" in the admin menu
```

### Method 2: FTP Upload

**Step 1:** Connect via FTP
```
1. Open your FTP client (FileZilla, Cyberduck, etc.)
2. Connect to your server:
   - Host: your-domain.com
   - Username: your-ftp-username
   - Password: your-ftp-password
   - Port: 21 (or 22 for SFTP)
```

**Step 2:** Upload plugin
```
1. Navigate to: /public_html/wp-content/plugins/
2. Upload the entire "privacy-shield" folder
3. Wait for upload to complete
```

**Step 3:** Activate
```
1. Go to WordPress Admin → Plugins
2. Find "Privacy Shield: Website Data Leak Monitor"
3. Click "Activate"
```

### Method 3: cPanel File Manager

**Step 1:** Access cPanel
```
1. Log in to your hosting cPanel
2. Open "File Manager"
3. Navigate to: public_html/wp-content/plugins/
```

**Step 2:** Upload
```
1. Click "Upload" button
2. Select privacy-shield.zip
3. Wait for upload to complete
4. Go back to File Manager
5. Right-click privacy-shield.zip
6. Click "Extract"
```

**Step 3:** Activate
```
1. Go to WordPress Admin → Plugins
2. Find "Privacy Shield"
3. Click "Activate"
```

## First-Time Configuration

### Step 1: Access Settings

After activation:
```
1. Go to WordPress Admin
2. Click "Privacy Shield" in the left menu
3. Click "Settings" submenu
```

### Step 2: Configure General Settings

**Security Thresholds:**
```
Failed Login Threshold: 5
  → Number of failed attempts before lockout
  → Recommended: 3-5 for high security, 5-10 for normal

Lockout Duration: 30 minutes
  → How long to block an IP
  → Recommended: 30-60 minutes

Danger Score Threshold: 60
  → Score that triggers auto-lockout
  → Recommended: 60-70 (out of 100)
```

**Rate Limiting:**
```
Rate Limit Window: 5 minutes
  → Time window for counting attempts
  → Recommended: 5-10 minutes

Rate Limit Max Attempts: 10
  → Maximum attempts in the window
  → Recommended: 10-15 attempts
```

### Step 3: Save Settings

```
1. Review all settings
2. Click "Save Settings" button
3. You'll see a success message
```

## API Setup

### Telegram Configuration

**Step 1: Create Telegram Bot**

1. Open Telegram app
2. Search for `@BotFather`
3. Start a chat and send: `/newbot`
4. Follow the prompts:
   ```
   BotFather: Alright, a new bot. How are we going to call it?
   You: Privacy Shield Bot
   
   BotFather: Good. Now let's choose a username for your bot.
   You: YourSitePrivacyBot
   ```
5. Copy the Bot Token (looks like: `123456789:ABCdefGHIjklMNOpqrsTUVwxyz`)

**Step 2: Get Chat ID**

1. Search for `@userinfobot` on Telegram
2. Start a chat
3. Bot will send your Chat ID (looks like: `123456789`)
4. Copy this number

**Step 3: Configure in Privacy Shield**

```
1. Go to Privacy Shield → Settings → Alerts tab
2. Check "Enable Telegram"
3. Paste Bot Token in "Bot Token" field
4. Paste Chat ID in "Chat ID" field
5. Click "Save Settings"
```

**Step 4: Test**

```
1. Click "Test Telegram Alert" button
2. Check your Telegram for test message
3. If received, configuration is successful!
```

### WhatsApp Configuration (Using Twilio)

**Step 1: Create Twilio Account**

1. Go to https://www.twilio.com
2. Sign up for a free account
3. Verify your phone number
4. Get $15 free credit

**Step 2: Get WhatsApp Sandbox**

```
1. In Twilio Console, go to Messaging → Try it out → Send a WhatsApp message
2. Follow instructions to join sandbox:
   - Send "join <your-code>" to Twilio WhatsApp number
3. Note your Twilio WhatsApp number
```

**Step 3: Get API Credentials**

```
1. Go to Twilio Console Dashboard
2. Copy "Account SID" (this is your API key)
3. Copy "Auth Token"
4. Note your WhatsApp-enabled phone number
```

**Step 4: Configure in Privacy Shield**

```
1. Go to Privacy Shield → Settings → Alerts tab
2. Check "Enable WhatsApp"
3. Paste Account SID in "API Key" field
4. Enter your phone number with country code (e.g., +1234567890)
5. Click "Save Settings"
```

**Note:** For production use, you'll need to upgrade to a paid Twilio account and get WhatsApp Business API approval.

## Testing

### Test 1: Failed Login Detection

```
1. Open an incognito browser window
2. Go to your WordPress login page
3. Enter a wrong password 3 times
4. Go to Privacy Shield → Security Feed
5. You should see failed login attempts logged
```

### Test 2: Lockout Functionality

```
1. Continue failed login attempts until threshold
2. You should see a lockout message
3. Check Privacy Shield → Active Lockouts
4. Your IP should be listed
5. Click "Unlock" to remove lockout
```

### Test 3: Alert System

```
1. Go to Settings → Alerts
2. Click "Test Telegram Alert"
3. Check Telegram for message
4. Click "Test WhatsApp Alert"
5. Check WhatsApp for message
```

### Test 4: Threat Scoring

```
1. After failed attempts, go to Security Feed
2. Check the threat score displayed
3. It should increase with each failed attempt
4. Color should change: Green → Yellow → Red
```

## Troubleshooting

### Issue: Plugin won't activate

**Solution:**
```
1. Check PHP version (must be 7.4+)
2. Check WordPress version (must be 5.8+)
3. Disable other security plugins temporarily
4. Check error logs in wp-content/debug.log
```

### Issue: Database tables not created

**Solution:**
```
1. Deactivate plugin
2. Delete plugin
3. Reinstall and reactivate
4. Check database for tables with prefix: wp_privacy_shield_
```

### Issue: Telegram alerts not working

**Solution:**
```
1. Verify Bot Token is correct (no extra spaces)
2. Ensure you started a chat with the bot
3. Check Chat ID is correct
4. Test bot with @BotFather
5. Check if bot is blocked
```

### Issue: Feed not updating

**Solution:**
```
1. Clear browser cache
2. Check browser console for errors (F12)
3. Ensure JavaScript is enabled
4. Try different browser
5. Check if jQuery is loaded
```

### Issue: Locked out of own site

**Solution:**
```
1. Access via FTP
2. Rename plugin folder to disable it
3. Log in to WordPress
4. Rename folder back
5. Add your IP to whitelist
```

## Post-Installation Checklist

After successful installation:

- [ ] Configure general settings
- [ ] Set up Telegram alerts
- [ ] Set up WhatsApp alerts (optional)
- [ ] Add your IP to whitelist
- [ ] Test failed login detection
- [ ] Test lockout functionality
- [ ] Test alert system
- [ ] Review security feed
- [ ] Bookmark dashboard for regular monitoring

## Next Steps

1. **Monitor Daily**: Check the security feed daily for the first week
2. **Adjust Settings**: Fine-tune thresholds based on your traffic
3. **Add Trusted IPs**: Whitelist your office, home, and trusted locations
4. **Set Up Alerts**: Ensure alerts are working for critical events
5. **Regular Reviews**: Weekly review of high-risk IPs

## Support

If you encounter issues not covered in this guide:

- Check the main README.md file
- Review WordPress error logs
- Contact support: support@privacyshield.com

---

**Installation Complete!** 🎉

Your WordPress site is now protected by Privacy Shield.
