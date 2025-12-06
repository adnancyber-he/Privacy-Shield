/**
 * Live Feed JavaScript
 * Handles real-time updates and interactions for the security feed
 */

(function($) {
    'use strict';
    
    // Auto-refresh interval (10 seconds)
    let refreshInterval;
    let currentFilter = 'all';
    
    $(document).ready(function() {
        initLiveFeed();
        initRefreshButton();
        initFilterDropdown();
        initUnlockButtons();
    });
    
    /**
     * Initialize live feed auto-refresh
     */
    function initLiveFeed() {
        // Start auto-refresh
        startAutoRefresh();
        
        // Pause on hover
        $('#ps-live-feed').hover(
            function() {
                stopAutoRefresh();
            },
            function() {
                startAutoRefresh();
            }
        );
    }
    
    /**
     * Start auto-refresh
     */
    function startAutoRefresh() {
        if (typeof privacyShield === 'undefined') {
            return;
        }
        
        refreshInterval = setInterval(function() {
            refreshFeed();
        }, privacyShield.refreshInterval);
    }
    
    /**
     * Stop auto-refresh
     */
    function stopAutoRefresh() {
        if (refreshInterval) {
            clearInterval(refreshInterval);
        }
    }
    
    /**
     * Refresh feed data
     */
    function refreshFeed(showLoading = false) {
        if (showLoading) {
            $('#ps-feed-loading').show();
        }
        
        $.ajax({
            url: privacyShield.ajaxUrl,
            type: 'POST',
            data: {
                action: 'ps_get_live_feed',
                nonce: privacyShield.nonce,
                event_type: currentFilter,
                limit: 50
            },
            success: function(response) {
                if (response.success) {
                    $('#ps-live-feed').html(response.data.html);
                    
                    // Add fade-in animation
                    $('.ps-feed-item').hide().fadeIn(300);
                }
            },
            error: function() {
                console.error('Failed to refresh feed');
            },
            complete: function() {
                $('#ps-feed-loading').hide();
            }
        });
    }
    
    /**
     * Initialize refresh button
     */
    function initRefreshButton() {
        $('#ps-refresh-feed').on('click', function(e) {
            e.preventDefault();
            
            const $button = $(this);
            const $icon = $button.find('.dashicons');
            
            // Rotate icon
            $icon.addClass('dashicons-update-spin');
            
            refreshFeed(true);
            
            // Remove spin after 1 second
            setTimeout(function() {
                $icon.removeClass('dashicons-update-spin');
            }, 1000);
        });
    }
    
    /**
     * Initialize filter dropdown
     */
    function initFilterDropdown() {
        $('#ps-filter-type').on('change', function() {
            currentFilter = $(this).val();
            refreshFeed(true);
        });
    }
    
    /**
     * Initialize unlock buttons
     */
    function initUnlockButtons() {
        $(document).on('click', '.ps-unlock-ip', function(e) {
            e.preventDefault();
            
            const $button = $(this);
            const ipAddress = $button.data('ip');
            
            if (!confirm('Are you sure you want to unlock this IP address?')) {
                return;
            }
            
            $button.prop('disabled', true).text('Unlocking...');
            
            $.ajax({
                url: privacyShield.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ps_unlock_ip',
                    nonce: privacyShield.nonce,
                    ip_address: ipAddress
                },
                success: function(response) {
                    if (response.success) {
                        showNotice('success', 'IP unlocked successfully!');
                        
                        // Remove row or reload page
                        $button.closest('tr').fadeOut(300, function() {
                            $(this).remove();
                        });
                    } else {
                        showNotice('error', response.data || 'Failed to unlock IP');
                        $button.prop('disabled', false).text('Unlock');
                    }
                },
                error: function() {
                    showNotice('error', 'An error occurred');
                    $button.prop('disabled', false).text('Unlock');
                }
            });
        });
    }
    
    /**
     * Show admin notice
     */
    function showNotice(type, message) {
        const noticeClass = type === 'success' ? 'notice-success' : 'notice-error';
        const $notice = $('<div class="notice ' + noticeClass + ' is-dismissible"><p>' + message + '</p></div>');
        
        $('.wrap h1').after($notice);
        
        // Auto-dismiss after 3 seconds
        setTimeout(function() {
            $notice.fadeOut(300, function() {
                $(this).remove();
            });
        }, 3000);
    }
    
    /**
     * Add spin animation class
     */
    const style = document.createElement('style');
    style.textContent = `
        .dashicons-update-spin {
            animation: rotation 1s linear infinite;
        }
        @keyframes rotation {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
    `;
    document.head.appendChild(style);
    
})(jQuery);
