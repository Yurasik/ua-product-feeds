<?php
/**
 * The plugin is deleted: its options, the marks in products and categories, and the feed files go too.
 *
 * @package ua-product-feeds
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove everything the plugin has saved on this site.
 */
function uapf_uninstall_site() {
	foreach ( array( 'uapf_settings', 'uapf_status', 'uapf_job', 'uapf_again', 'uapf_rules' ) as $uapf_option ) {
		delete_option( $uapf_option );
	}
	delete_metadata( 'post', 0, '_uapf_exclude', '', true );
	delete_metadata( 'term', 0, 'uapf_google_category', '', true );

	$uapf_dir = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'ua-product-feeds';
	if ( is_dir( $uapf_dir ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( WP_Filesystem() ) {
			global $wp_filesystem;
			$wp_filesystem->delete( $uapf_dir, true );
		}
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $uapf_site ) {
		switch_to_blog( $uapf_site );
		uapf_uninstall_site();
		restore_current_blog();
	}
} else {
	uapf_uninstall_site();
}
