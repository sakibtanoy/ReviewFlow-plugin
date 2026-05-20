<?php
/**
 * Class ReviewFlow_Admin
 * Handles the wp-admin settings dashboard, form submissions, and AJAX sync requests.
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ReviewFlow_Admin {

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register_settings_menu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
        
        // Clean admin notices on the settings page
        add_action( 'admin_print_styles', array( $this, 'clean_admin_notices' ), 1 );
        
        // AJAX Sync handlers
        add_action( 'wp_ajax_reviewflow_manual_sync', array( $this, 'ajax_handle_sync' ) );
        add_action( 'wp_ajax_reviewflow_clear_cache', array( $this, 'ajax_handle_clear_cache' ) );
    }

    /**
     * Enqueue Admin styling and Javascript
     */
    public function enqueue_admin_assets( $hook ) {
        if ( 'settings_page_reviewflow-google-reviews' !== $hook ) {
            return;
        }

        wp_enqueue_style( 'reviewflow-admin-css', REVIEWFLOW_URL . 'assets/css/admin.css', array(), REVIEWFLOW_VERSION );
    }

    /**
     * Hide all WordPress admin notices on the ReviewFlow page to keep it clean and white-labeled
     */
    public function clean_admin_notices() {
        $screen = get_current_screen();
        if ( $screen && 'settings_page_reviewflow-google-reviews' === $screen->id ) {
            // Remove standard notice actions
            remove_all_actions( 'admin_notices' );
            remove_all_actions( 'all_admin_notices' );
            remove_all_actions( 'user_admin_notices' );
            
            // Inject inline CSS to hide notices injected via third-party plugins or scripts
            echo '<style>
                .settings_page_reviewflow-google-reviews .notice,
                .settings_page_reviewflow-google-reviews .update-nag,
                .settings_page_reviewflow-google-reviews #wpbody-content > .updated,
                .settings_page_reviewflow-google-reviews #wpbody-content > .error,
                .settings_page_reviewflow-google-reviews .is-dismissible,
                .settings_page_reviewflow-google-reviews #setting-error-settings_updated {
                    display: none !important;
                }
            </style>';
        }
    }

    /**
     * Register settings menu page
     */
    public function register_settings_menu() {
        add_options_page(
            __( 'ReviewFlow Settings', 'reviewflow-google-reviews' ),
            __( 'ReviewFlow Reviews', 'reviewflow-google-reviews' ),
            'manage_options',
            'reviewflow-google-reviews',
            array( $this, 'render_settings_page' )
        );
    }

    /**
     * Register individual settings
     */
    public function register_settings() {
        register_setting( 'reviewflow_settings_group', 'reviewflow_license_key' );
        register_setting( 'reviewflow_settings_group', 'reviewflow_marquee_speed' );
        register_setting( 'reviewflow_settings_group', 'reviewflow_layout' );
        register_setting( 'reviewflow_settings_group', 'reviewflow_sort_order' );
    }

    /**
     * AJAX handler to trigger reviews synchronization
     */
    public function ajax_handle_sync() {
        check_ajax_referer( 'reviewflow_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'reviewflow-google-reviews' ) ) );
        }

        // Save submitted details during AJAX sync for optimal convenience
        if ( isset( $_POST['license_key'] ) ) {
            update_option( 'reviewflow_license_key', sanitize_text_field( $_POST['license_key'] ) );
        }
        if ( isset( $_POST['marquee_speed'] ) ) {
            update_option( 'reviewflow_marquee_speed', intval( $_POST['marquee_speed'] ) );
        }
        if ( isset( $_POST['layout'] ) ) {
            update_option( 'reviewflow_layout', sanitize_text_field( $_POST['layout'] ) );
        }
        if ( isset( $_POST['sort_order'] ) ) {
            update_option( 'reviewflow_sort_order', sanitize_text_field( $_POST['sort_order'] ) );
        }

        // Close PHP session to prevent session locking and browser tab freeze during remote API requests
        if ( session_id() ) {
            session_write_close();
        }

        $api = new ReviewFlow_API();
        $result = $api->sync_reviews();

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( array(
            'message' => $result['message'],
            'count'   => $result['count']
        ) );
    }

    /**
     * AJAX handler to clear database cache
     */
    public function ajax_handle_clear_cache() {
        check_ajax_referer( 'reviewflow_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'reviewflow-google-reviews' ) ) );
        }

        ReviewFlow_DB::clear_reviews();
        delete_option( 'reviewflow_last_sync' );

        wp_send_json_success( array(
            'message' => __( 'Review cache cleared successfully!', 'reviewflow-google-reviews' )
        ) );
    }

    /**
     * Render settings page template
     */
    public function render_settings_page() {
        $license_key   = get_option( 'reviewflow_license_key', '' );
        $marquee_speed = get_option( 'reviewflow_marquee_speed', 5 );
        $layout        = get_option( 'reviewflow_layout', 'marquee' );
        $sort_order    = get_option( 'reviewflow_sort_order', 'score' );

        $last_sync = get_option( 'reviewflow_last_sync', array() );
        $cached_count = ReviewFlow_DB::get_reviews_count();
        $nonce = wp_create_nonce( 'reviewflow_admin_nonce' );
        ?>
        <div class="wrap sayyes-reviews-admin-wrap">
            <header class="sayyes-admin-header">
                <h1>ReviewFlow</h1>
                <p class="description">Premium Google Maps reviews fetcher, caching engine, and marquee widget.</p>
            </header>

            <div class="sayyes-admin-grid">
                
                <!-- Main Form Panel -->
                <div class="sayyes-admin-card form-panel">
                    <h2>License & Widget Configuration</h2>
                    
                    <!-- Premium inline notification system instead of alert() popups -->
                    <div id="reviewflow-notification" style="display:none; padding:14px; border-radius:8px; margin-bottom:20px; font-weight:500; font-size:14px; transition: all 0.3s ease;"></div>

                    <form method="post" action="options.php" id="sayyes-reviews-settings-form">
                        <?php settings_fields( 'reviewflow_settings_group' ); ?>

                        <div class="sayyes-field-group">
                            <label for="reviewflow_license_key">Product License Key</label>
                            <input type="text" id="reviewflow_license_key" name="reviewflow_license_key" value="<?php echo esc_attr( $license_key ); ?>" placeholder="Paste your RF-XXXX-XXXX-XXXX key..." class="large-text" required />
                            <p class="field-desc">Contact support to activate and generate key assignments.</p>
                        </div>

                        <div class="sayyes-row-fields">
                            <div class="sayyes-field-group half">
                                <label for="reviewflow_layout">Display Template</label>
                                <select id="reviewflow_layout" name="reviewflow_layout" style="width:100%; height:40px; border-radius:4px; padding:5px 10px;">
                                    <option value="marquee" <?php selected( $layout, 'marquee' ); ?>>Infinite Marquee Carousel</option>
                                    <option value="grid" <?php selected( $layout, 'grid' ); ?>>Responsive Grid</option>
                                    <option value="masonry" <?php selected( $layout, 'masonry' ); ?>>Pinterest Masonry</option>
                                </select>
                                <p class="field-desc">Choose how the reviews layout on the frontend.</p>
                            </div>

                            <div class="sayyes-field-group half">
                                <label for="reviewflow_sort_order">Display Sort Order</label>
                                <select id="reviewflow_sort_order" name="reviewflow_sort_order" style="width:100%; height:40px; border-radius:4px; padding:5px 10px;">
                                    <option value="score" <?php selected( $sort_order, 'score' ); ?>>Good Reviews First (Score)</option>
                                    <option value="recent" <?php selected( $sort_order, 'recent' ); ?>>Recent First (Chrono)</option>
                                    <option value="random" <?php selected( $sort_order, 'random' ); ?>>Random Rotation</option>
                                </select>
                                <p class="field-desc">Choose how the cached reviews are sorted.</p>
                            </div>
                        </div>

                        <div class="sayyes-field-group" id="speed-slider-container" <?php echo $layout !== 'marquee' ? 'style="display:none;"' : ''; ?>>
                            <label for="reviewflow_marquee_speed">Marquee Scroll Speed: <span id="speed-val" style="font-weight:700; color:#4f46e5;"><?php echo esc_html( $marquee_speed ); ?></span> / 10</label>
                            <input type="range" id="reviewflow_marquee_speed" name="reviewflow_marquee_speed" min="1" max="10" step="1" value="<?php echo esc_attr( $marquee_speed ); ?>" class="large-text" style="width:100%; height:6px; background:#ddd; outline:none; margin-top:8px;" />
                            <p class="field-desc">Speed 1 is slow, 10 is fast. (Only applies to Marquee layout).</p>
                        </div>

                        <div class="sayyes-action-buttons" style="margin-top: 25px;">
                            <?php submit_button( __( 'Save Settings', 'reviewflow-google-reviews' ), 'primary', 'submit', false ); ?>
                            <button type="button" id="sayyes-sync-now-btn" class="button button-secondary action-btn sync-btn">
                                <span class="spinner-icon"></span> Sync Reviews Now
                            </button>
                            <button type="button" id="sayyes-clear-cache-btn" class="button action-btn delete-btn">
                                Clear Cache
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Info and Status Panel -->
                <div class="sayyes-admin-sidecards">
                    
                    <!-- Synchronization Status -->
                    <div class="sayyes-admin-card status-card">
                        <h2>Sync Status & Cache</h2>
                        
                        <div class="status-indicator">
                            <?php if ( empty( $last_sync ) ) : ?>
                                <span class="status-light grey"></span>
                                <span class="status-text">No Sync Yet</span>
                            <?php elseif ( $last_sync['success'] ) : ?>
                                <span class="status-light green"></span>
                                <span class="status-text">Healthy & Cached</span>
                            <?php else : ?>
                                <span class="status-light red"></span>
                                <span class="status-text">Sync Issue</span>
                            <?php endif; ?>
                        </div>

                        <div class="sync-metadata">
                            <div class="meta-row">
                                <span class="meta-label">Cached Reviews:</span>
                                <span class="meta-val highlight"><?php echo esc_html( $cached_count ); ?></span>
                            </div>
                            <div class="meta-row">
                                <span class="meta-label">Last Sync Run:</span>
                                <span class="meta-val">
                                    <?php echo ! empty( $last_sync['timestamp'] ) ? esc_html( $last_sync['timestamp'] ) : 'Never'; ?>
                                </span>
                            </div>
                            <div class="meta-row">
                                <span class="meta-label">Sync Schedule:</span>
                                <span class="meta-val">Once Weekly (Cron)</span>
                            </div>
                            <div class="meta-row status-msg-row">
                                <span class="meta-label">Status Details:</span>
                                <p class="status-message">
                                    <?php echo ! empty( $last_sync['message'] ) ? esc_html( $last_sync['message'] ) : 'Waiting for license setup.'; ?>
                                </p>
                            </div>
                        </div>

                        <div id="sync-progress-bar-container" class="progress-bar-container" style="display: none;">
                            <div class="progress-label">Syncing... (Contacting server gateway)</div>
                            <div class="progress-track">
                                <div id="sync-progress-fill" class="progress-fill"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Usage Shortcode Card -->
                    <div class="sayyes-admin-card shortcode-card">
                        <h2>Shortcode Usage</h2>
                        <p>To display the review marquee on your website frontend, paste the following shortcode into any post, page, or widget:</p>
                        <div class="shortcode-copy-box">
                            <code id="sayyes-shortcode">[reviewflow_google_reviews]</code>
                            <button type="button" class="button button-small" onclick="navigator.clipboard.writeText(document.getElementById('sayyes-shortcode').innerText); showInlineNotification('Shortcode copied!', true);">Copy</button>
                        </div>
                        <p class="description">The widget is fully responsive and automatically handles infinite scrolling, pauses on hover, and allows users to expand reviews with "Show more".</p>
                    </div>

                </div>

            </div>
        </div>

        <script>
            // Non-blocking notification helper
            function showInlineNotification(msg, isSuccess) {
                var el = jQuery('#reviewflow-notification');
                el.text(msg);
                if (isSuccess) {
                    el.css({
                        'background': '#ecfdf5',
                        'color': '#065f46',
                        'border': '1px solid #a7f3d0'
                    });
                } else {
                    el.css({
                        'background': '#fef2f2',
                        'color': '#991b1b',
                        'border': '1px solid #fecaca'
                    });
                }
                el.slideDown();
                
                // Auto hide helper for simple copied messages
                if (msg.indexOf('copied') !== -1) {
                    setTimeout(function() {
                        el.slideUp();
                    }, 3000);
                }
            }

            jQuery(document).ready(function($) {
                var isSyncing = false;

                // Toggle speed slider visibility on layout change
                $('#reviewflow_layout').on('change', function() {
                    if ($(this).val() === 'marquee') {
                        $('#speed-slider-container').slideDown();
                    } else {
                        $('#speed-slider-container').slideUp();
                    }
                });

                // Update speed range value output
                $('#reviewflow_marquee_speed').on('input', function() {
                    $('#speed-val').text($(this).val());
                });

                // Sync Now click handler
                $('#sayyes-sync-now-btn').on('click', function(e) {
                    e.preventDefault();
                    if (isSyncing) return;

                    isSyncing = true;
                    var btn = $(this);
                    btn.addClass('loading').prop('disabled', true);
                    
                    // Hide any active notifications
                    $('#reviewflow-notification').slideUp();

                    // Show progress bar
                    $('#sync-progress-bar-container').slideDown();
                    $('#sync-progress-fill').css('width', '10%');

                    var data = {
                        action: 'reviewflow_manual_sync',
                        nonce: '<?php echo esc_js( $nonce ); ?>',
                        license_key: $('#reviewflow_license_key').val(),
                        marquee_speed: $('#reviewflow_marquee_speed').val(),
                        layout: $('#reviewflow_layout').val(),
                        sort_order: $('#reviewflow_sort_order').val()
                    };

                    // Simulate intermediate progress
                    var progressTimer = setInterval(function() {
                        var currentWidth = parseFloat($('#sync-progress-fill')[0].style.width);
                        if (currentWidth < 90) {
                            $('#sync-progress-fill').css('width', (currentWidth + 10) + '%');
                        }
                    }, 1000);

                    $.post(ajaxurl, data, function(response) {
                        clearInterval(progressTimer);
                        $('#sync-progress-fill').css('width', '100%');

                        if (response.success) {
                            // Force immediate reload on success to update cached views counts without browser alerts
                            location.reload();
                        } else {
                            showInlineNotification('Sync Failed: ' + response.data.message, false);
                            isSyncing = false;
                            btn.removeClass('loading').prop('disabled', false);
                            $('#sync-progress-bar-container').slideUp();
                        }
                    }).fail(function() {
                        clearInterval(progressTimer);
                        showInlineNotification('Sync connection error occurred. Check connection or license status.', false);
                        isSyncing = false;
                        btn.removeClass('loading').prop('disabled', false);
                        $('#sync-progress-bar-container').slideUp();
                    });
                });

                // Clear Cache handler
                $('#sayyes-clear-cache-btn').on('click', function(e) {
                    e.preventDefault();
                    if (!confirm('Are you sure you want to delete all cached Google reviews from the database?')) {
                        return;
                    }

                    var btn = $(this);
                    btn.prop('disabled', true);

                    var data = {
                        action: 'reviewflow_clear_cache',
                        nonce: '<?php echo esc_js( $nonce ); ?>'
                    };

                    $.post(ajaxurl, data, function(response) {
                        if (response.success) {
                            showInlineNotification(response.data.message, true);
                            setTimeout(function() {
                                location.reload();
                            }, 1000);
                        } else {
                            showInlineNotification('Failed to clear cache: ' + response.data.message, false);
                            btn.prop('disabled', false);
                        }
                    }).fail(function() {
                        showInlineNotification('Connection error clearing cache.', false);
                        btn.prop('disabled', false);
                    });
                });
            });
        </script>
        <?php
    }
}
