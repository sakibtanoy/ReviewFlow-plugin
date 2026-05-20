<?php
/**
 * Class ReviewFlow_DB
 * Handles custom database table operations for cached reviews.
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ReviewFlow_DB {

    /**
     * Get the custom database table name with prefix
     */
    public static function get_table_name() {
        global $wpdb;
        return $wpdb->prefix . 'reviewflow_google_reviews';
    }

    /**
     * Create the custom table using dbDelta
     */
    public static function create_tables() {
        global $wpdb;
        $table_name = self::get_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            author_name varchar(100) NOT NULL,
            author_avatar text DEFAULT '',
            rating tinyint(1) NOT NULL,
            review_date varchar(50) DEFAULT '',
            review_text text DEFAULT '',
            review_score int(11) DEFAULT 0,
            row_assignment tinyint(1) DEFAULT 1,
            review_timestamp bigint(20) DEFAULT 0,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        // Robust check: Check if review_timestamp column exists using SHOW COLUMNS (works even if table is empty)
        $column = $wpdb->get_results( $wpdb->prepare(
            "SHOW COLUMNS FROM $table_name LIKE %s",
            'review_timestamp'
        ) );
        
        if ( empty( $column ) ) {
            $wpdb->query( "ALTER TABLE $table_name ADD COLUMN review_timestamp bigint(20) DEFAULT 0" );
        }

        update_option( 'reviewflow_db_version', REVIEWFLOW_DB_VERSION );
    }

    /**
     * Truncate the reviews table
     */
    public static function clear_reviews() {
        global $wpdb;
        $table_name = self::get_table_name();
        return $wpdb->query( "TRUNCATE TABLE $table_name" );
    }

    /**
     * Insert a batch of reviews
     * 
     * @param array $reviews List of reviews to insert
     */
    public static function save_reviews( $reviews ) {
        global $wpdb;
        $table_name = self::get_table_name();

        // Start by clearing old reviews
        self::clear_reviews();

        if ( empty( $reviews ) ) {
            return 0;
        }

        $inserted = 0;
        foreach ( $reviews as $review ) {
            $timestamp = isset( $review['timestamp'] ) ? (int) $review['timestamp'] : time();
            
            $result = $wpdb->insert(
                $table_name,
                array(
                    'author_name'      => sanitize_text_field( $review['name'] ),
                    'author_avatar'    => esc_url_raw( $review['avatar'] ),
                    'rating'           => intval( $review['stars'] ),
                    'review_date'      => sanitize_text_field( $review['date'] ),
                    'review_text'      => wp_kses_post( $review['text'] ),
                    'review_score'     => intval( $review['score'] ),
                    'row_assignment'   => intval( $review['row_assignment'] ),
                    'review_timestamp' => $timestamp
                ),
                array( '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%d' )
            );

            if ( $result !== false ) {
                $inserted++;
            }
        }

        return $inserted;
    }

    /**
     * Retrieve reviews from database
     * 
     * @param int|null $row Optional. The row number (1 or 2) to filter by.
     * @return array List of reviews
     */
    public static function get_reviews( $row = null ) {
        global $wpdb;
        $table_name = self::get_table_name();

        if ( $row !== null ) {
            $query = $wpdb->prepare( "SELECT * FROM $table_name WHERE row_assignment = %d", $row );
        } else {
            $query = "SELECT * FROM $table_name";
        }

        $results = $wpdb->get_results( $query, ARRAY_A );
        return $results ? $results : array();
    }

    /**
     * Get count of cached reviews
     */
    public static function get_reviews_count() {
        global $wpdb;
        $table_name = self::get_table_name();
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table_name" );
    }
}
