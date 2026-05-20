<?php
/**
 * Class ReviewFlow_Frontend
 * Handles shortcode registration, asset enqueueing, and frontend layout rendering.
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ReviewFlow_Frontend {

    public function __construct() {
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
        add_shortcode( 'reviewflow_google_reviews', array( $this, 'render_reviews_shortcode' ) );
    }

    /**
     * Enqueue styles and scripts on pages containing the shortcode
     */
    public function enqueue_frontend_assets() {
        // Enqueue styling
        wp_enqueue_style( 'reviewflow-frontend-css', REVIEWFLOW_URL . 'assets/css/frontend.css', array(), REVIEWFLOW_VERSION );

        // Enqueue script
        wp_enqueue_script( 'reviewflow-frontend-js', REVIEWFLOW_URL . 'assets/js/frontend.js', array(), REVIEWFLOW_VERSION, true );
    }

    /**
     * Render review cards markup
     * 
     * @param array $reviews List of reviews to output
     * @return string Generated HTML markup
     */
    private function render_cards_html( $reviews ) {
        if ( empty( $reviews ) ) {
            return '';
        }

        $html = '';
        foreach ( $reviews as $rev ) {
            $initial = ! empty( $rev['author_name'] ) ? esc_html( mb_strtoupper( mb_substr( $rev['author_name'], 0, 1, 'UTF-8' ), 'UTF-8' ) ) : 'G';
            $stars = intval( $rev['rating'] );

            $html .= '<div class="review-card">';
            
            // Header: Avatar, Info, Google Logo
            $html .= '<div class="review-header">';
            $html .= '<div class="review-avatar">';
            if ( ! empty( $rev['author_avatar'] ) ) {
                $html .= '<img src="' . esc_url( $rev['author_avatar'] ) . '" alt="' . esc_attr( $rev['author_name'] ) . '" loading="lazy">';
            } else {
                $html .= $initial;
            }
            $html .= '</div>';
            $html .= '<div class="review-info">';
            $html .= '<div class="review-author">' . esc_html( $rev['author_name'] ) . '</div>';
            $html .= '<div class="review-time">' . esc_html( $rev['review_date'] ) . '</div>';
            $html .= '</div>';
            $html .= '<svg class="google-icon" viewBox="0 0 24 24" fill="none">';
            $html .= '<path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>';
            $html .= '<path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>';
            $html .= '<path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>';
            $html .= '<path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>';
            $html .= '</svg>';
            $html .= '</div>';

            // Meta: Rating Stars & Verified Badge
            $html .= '<div class="review-meta">';
            $html .= '<div class="review-stars">' . str_repeat( '★', $stars ) . '</div>';
            $html .= '<div class="review-badge">';
            $html .= '<svg class="badge-icon" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">';
            $html .= '<circle cx="8" cy="8" r="8" fill="#4285F4"/>';
            $html .= '<path d="M6.5 10.5L4 8L4.7 7.3L6.5 9.1L11.3 4.3L12 5L6.5 10.5Z" fill="white"/>';
            $html .= '</svg>';
            $html .= '</div>';
            $html .= '</div>';

            $html .= '<div class="review-text-wrapper">';
            $html .= '<div class="review-text collapsed">' . esc_html( $rev['review_text'] ) . '</div>';
            $html .= '<button class="read-more-btn" style="display: none; text-align: left; margin: 4px 0 0 0; padding: 0; background: none; border: none; color: #5f6368; font-family: inherit; font-size: 14px; font-weight: inherit; text-transform: none; text-decoration: underline; cursor: pointer;" onclick="toggleReadMore(event)">' . __( 'Show more', 'reviewflow-google-reviews' ) . '</button>';
            $html .= '</div>';

            $html .= '</div>';
        }

        return $html;
    }

    /**
     * Render the shortcode layout
     */
    public function render_reviews_shortcode() {
        $reviews = ReviewFlow_DB::get_reviews();

        if ( empty( $reviews ) ) {
            if ( current_user_can( 'manage_options' ) ) {
                return '<div class="sayyes-no-reviews-warning" style="padding: 20px; background: #fff3cd; color: #856404; border: 1px solid #ffeeba; border-radius: 4px;">' . 
                       __( 'ReviewFlow: No reviews are cached yet. Please configure the plugin and sync reviews in Settings.', 'reviewflow-google-reviews' ) . 
                       '</div>';
            }
            return '';
        }

        // Retrieve display settings options
        $layout        = get_option( 'reviewflow_layout', 'marquee' );
        $sort_order    = get_option( 'reviewflow_sort_order', 'score' );
        $marquee_speed = intval( get_option( 'reviewflow_marquee_speed', 5 ) );

        // Sort reviews in memory
        if ( $sort_order === 'recent' ) {
            // Sort by review_timestamp DESC
            usort( $reviews, function( $a, $b ) {
                return (int)$b['review_timestamp'] <=> (int)$a['review_timestamp'];
            });
        } elseif ( $sort_order === 'score' ) {
            // Sort by review_score DESC
            usort( $reviews, function( $a, $b ) {
                return (int)$b['review_score'] <=> (int)$a['review_score'];
            });
        } elseif ( $sort_order === 'random' ) {
            shuffle( $reviews );
        }

        ob_start();

        if ( $layout === 'marquee' ) {
            // Distribute reviews between row 1 and row 2 sequentially to preserve order layout
            $row1_reviews = array();
            $row2_reviews = array();
            foreach ( $reviews as $index => $rev ) {
                if ( $index % 2 === 0 ) {
                    $row1_reviews[] = $rev;
                } else {
                    $row2_reviews[] = $rev;
                }
            }

            // In first row, show most recent review at the last (reverse array)
            $row1_reviews = array_reverse($row1_reviews);
            // In second row, show most recent review first (already at index 0 of row 2)

            // Map speed 1-10 slider to CSS duration seconds (slower matching): Speed 1 = 300s, Speed 5 = 180s, Speed 10 = 30s
            $duration = ( 11 - $marquee_speed ) * 30;
            ?>
            <div class="reviews-section" style="--sayyes-marquee-speed: <?php echo esc_attr( $duration ); ?>s;">
                <!-- Row 1: Left to Right -->
                <div class="reviews-row reviews-row-1" id="sayyes-row-1">
                    <?php echo $this->render_cards_html( $row1_reviews ); ?>
                </div>

                <!-- Row 2: Right to Left -->
                <div class="reviews-row reviews-row-2" id="sayyes-row-2">
                    <?php echo $this->render_cards_html( $row2_reviews ); ?>
                </div>
            </div>
            <?php
        } elseif ( $layout === 'grid' ) {
            ?>
            <div class="reviews-container-grid">
                <div class="reviewflow-grid-layout">
                    <?php echo $this->render_cards_html( $reviews ); ?>
                </div>
            </div>
            <?php
        } elseif ( $layout === 'masonry' ) {
            ?>
            <div class="reviews-container-masonry">
                <div class="reviewflow-masonry-layout">
                    <?php echo $this->render_cards_html( $reviews ); ?>
                </div>
            </div>
            <?php
        }

        return ob_get_clean();
    }
}
