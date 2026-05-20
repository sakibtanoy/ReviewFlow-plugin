<?php
/**
 * Class ReviewFlow_API
 * Manages secure communication with the central Node.js licensing backend server.
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ReviewFlow_API {

    /**
     * Run the synchronization process by contacting the Node.js server
     */
    public function sync_reviews() {
        $license_key = get_option( 'reviewflow_license_key', '' );
        
        // Hardcoded licensing server URL so clients cannot modify or inspect it
        $server_url  = 'http://reviewflow.peepez.com';

        if ( empty( $license_key ) ) {
            $this->log_sync_status( false, __( 'Missing License Key in settings.', 'reviewflow-google-reviews' ) );
            return new WP_Error( 'missing_config', __( 'License Key is required.', 'reviewflow-google-reviews' ) );
        }

        $api_url = $server_url . '/api/v1/reviews';

        // Perform server-to-server request, sending both the license key and domain for verification
        $response = wp_remote_post( $api_url, array(
            'headers' => array(
                'Content-Type' => 'application/json',
            ),
            'body'    => wp_json_encode( array(
                'license_key' => $license_key,
                'domain'      => esc_url( home_url() )
            ) ),
            'timeout' => 30,
        ) );

        // Handle connection errors
        if ( is_wp_error( $response ) ) {
            $msg = 'HTTP Connection Error: ' . $response->get_error_message();
            $this->log_sync_status( false, $msg );
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        // Handle server error status codes
        if ( $code !== 200 ) {
            $msg = ! empty( $data['message'] ) ? $data['message'] : 'Server returned HTTP error code ' . $code;
            $this->log_sync_status( false, $msg );
            return new WP_Error( 'server_error', $msg );
        }

        // Validate server response format
        if ( empty( $data ) || ! isset( $data['success'] ) || ! $data['success'] ) {
            $msg = ! empty( $data['message'] ) ? $data['message'] : 'Invalid response received from licensing server.';
            $this->log_sync_status( false, $msg );
            return new WP_Error( 'invalid_response', $msg );
        }

        $reviews = isset( $data['reviews'] ) ? $data['reviews'] : array();

        // Save reviews in database (clears out old ones first)
        $saved_count = ReviewFlow_DB::save_reviews( $reviews );

        $status_msg = sprintf(
            'Success! Synced with licensing server. Fetched and cached %d ranked reviews.',
            $saved_count
        );

        $this->log_sync_status( true, $status_msg );

        return array(
            'success' => true,
            'message' => $status_msg,
            'count'   => $saved_count
        );
    }

    /**
     * Update the synchronization status option
     */
    private function log_sync_status( $success, $message ) {
        $status = array(
            'success'   => $success,
            'message'   => $message,
            'timestamp' => current_time( 'mysql' )
        );
        update_option( 'reviewflow_last_sync', $status );
    }
}
