/**
 * Admin Settings JavaScript
 * Handles settings page interactions
 */

(function ($) {
    'use strict';

    $(document).ready(function () {
        initTabs();
        initTestAlerts();
        initDangerZone();
    });

    /**
     * Initialize tab switching
     */
    function initTabs() {
        $('.nav-tab').on('click', function (e) {
            e.preventDefault();

            const target = $(this).attr('href');

            // Update active tab
            $('.nav-tab').removeClass('nav-tab-active');
            $(this).addClass('nav-tab-active');

            // Show corresponding content
            $('.ps-tab-content').removeClass('ps-tab-active');
            $(target).addClass('ps-tab-active');
        });
    }

    /**
     * Initialize test alert buttons
     */
    function initTestAlerts() {
        $('.ps-test-alert').on('click', function (e) {
            e.preventDefault();

            const $button = $(this);
            const channel = $button.data('channel');
            const originalText = $button.text();

            $button.prop('disabled', true).text('Sending...');

            $.ajax({
                url: privacyShield.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ps_test_alert',
                    nonce: privacyShield.nonce,
                    channel: channel
                },
                success: function (response) {
                    if (response.success) {
                        showNotice('success', response.data);
                    } else {
                        showNotice('error', response.data);
                    }
                },
                error: function () {
                    showNotice('error', 'An error occurred while sending the test alert');
                },
                complete: function () {
                    $button.prop('disabled', false).text(originalText);
                }
            });
        });
    }

    /**
     * Initialize danger zone actions
     */
    function initDangerZone() {
        // Clear logs
        $('.ps-clear-logs').on('click', function (e) {
            e.preventDefault();

            if (!confirm('Are you sure you want to clear all security logs? This action cannot be undone.')) {
                return;
            }

            performDangerAction('ps_clear_logs', 'All logs have been cleared', $(this));
        });

        // Reset scores
        $('.ps-reset-scores').on('click', function (e) {
            e.preventDefault();

            if (!confirm('Are you sure you want to reset all threat scores? This action cannot be undone.')) {
                return;
            }

            performDangerAction('ps_reset_scores', 'All threat scores have been reset', $(this));
        });

        // Unlock all
        $('.ps-unlock-all').on('click', function (e) {
            e.preventDefault();

            if (!confirm('Are you sure you want to unlock all IP addresses?')) {
                return;
            }

            performDangerAction('ps_unlock_all', 'All IP addresses have been unlocked', $(this));
        });
    }

    /**
     * Perform danger zone action
     */
    function performDangerAction(action, successMessage, $button) {
        const originalText = $button.text();
        $button.prop('disabled', true).text('Processing...');

        $.ajax({
            url: privacyShield.ajaxUrl,
            type: 'POST',
            data: {
                action: action,
                nonce: privacyShield.nonce
            },
            success: function (response) {
                if (response.success) {
                    showNotice('success', successMessage);
                } else {
                    showNotice('error', response.data || 'Action failed');
                }
            },
            error: function () {
                showNotice('error', 'An error occurred');
            },
            complete: function () {
                $button.prop('disabled', false).text(originalText);
            }
        });
    }

    /**
     * Show admin notice
     */
    function showNotice(type, message) {
        const noticeClass = type === 'success' ? 'notice-success' : 'notice-error';
        const $notice = $('<div class="notice ' + noticeClass + ' is-dismissible"><p>' + message + '</p></div>');

        $('.wrap h1').after($notice);

        // Make dismissible
        $notice.find('.notice-dismiss').on('click', function () {
            $notice.fadeOut(300, function () {
                $(this).remove();
            });
        });

        // Auto-dismiss after 5 seconds
        setTimeout(function () {
            $notice.fadeOut(300, function () {
                $(this).remove();
            });
        }, 5000);
    }

})(jQuery);
