<?php
/**
 * Plugin Name: Directorist Location Search and Upload Recovery Hotfix
 * Description: Matches state and country searches by saved address and recovers temporary image uploads after an expired REST nonce.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: directorist
 * License: GPL-2.0-or-later
 * Text Domain: directorist-location-upload-recovery-hotfix
 */

namespace Directorist\Location_Upload_Recovery_Hotfix;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';

add_action( 'plugins_loaded', __NAMESPACE__ . '\\initialize', 20 );
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\register_assets', 99 );
add_action( 'wp_print_footer_scripts', __NAMESPACE__ . '\\register_assets', 9 );

function initialize() {
    if ( ! defined( 'ATBDP_VERSION' ) ) {
        return;
    }

    add_filter( 'directorist_enable_address_region_search', '__return_true' );
    if ( ! function_exists( '\\Directorist\\Address_Region_Search\\enabled' ) ) {
        require_once __DIR__ . '/includes/address-region-search.php';
    }

    add_action( 'wp_ajax_directorist_location_hotfix_refresh_nonce', __NAMESPACE__ . '\\refresh_nonce' );
}

function refresh_nonce() {
    if ( ! is_user_logged_in() || ! function_exists( 'directorist_get_nonce_key' ) ) {
        wp_send_json_error( null, 403 );
    }

    wp_send_json_success( [
        'rest_nonce'        => wp_create_nonce( 'wp_rest' ),
        'directorist_nonce' => wp_create_nonce( directorist_get_nonce_key() ),
    ] );
}

function register_assets() {
    if ( ! defined( 'ATBDP_VERSION' ) ) {
        return;
    }

    if ( ! wp_script_is( 'directorist-address-region-search', 'registered' )
        && apply_filters( 'directorist_enable_address_region_search', true ) ) {
        add_dependency( 'directorist-search-form', 'directorist-location-hotfix-search', 'address-region-search.js', [] );
    }

    if ( ! wp_script_is( 'directorist-upload-recovery', 'registered' ) ) {
        add_dependency( 'directorist-add-listing', 'directorist-location-hotfix-upload', 'upload-recovery.js', [ 'jquery', 'wp-i18n' ] );
    }
}

function add_dependency( $parent, $handle, $file, array $dependencies ) {
    $parent_script = wp_scripts()->query( $parent, 'registered' );
    if ( ! $parent_script || in_array( $handle, $parent_script->deps, true ) ) {
        return;
    }

    wp_register_script( $handle, plugins_url( 'assets/' . $file, __FILE__ ), $dependencies, VERSION, true );
    $parent_script->deps[] = $handle;
}
