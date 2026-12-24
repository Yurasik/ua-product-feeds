<?php
/**
 * The feeds, their settings, addresses and the state of the last build.
 *
 * @package ua-product-feeds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The feeds the plugin builds: Rozetka and Prom — YML (yml_catalog), Google — RSS 2.0 with g: attributes
 * (Google Merchant Center; the same file is read by the Meta catalogue for Facebook / Instagram).
 *
 * @return array<string, array{label: string, head: callable, offer: callable, foot: string}> Feed ID => data.
 */
function uapf_registry() {
	$feeds = array(
		'rozetka' => array(
			'label' => 'Rozetka',
			'head'  => 'uapf_write_yml_head',
			'offer' => 'uapf_write_rozetka_offer',
			'foot'  => "</offers>\n</shop>\n</yml_catalog>\n",
		),
		'prom'    => array(
			'label' => 'Prom',
			'head'  => 'uapf_write_yml_head',
			'offer' => 'uapf_write_prom_offer',
			'foot'  => "</offers>\n</shop>\n</yml_catalog>\n",
		),
		'google'  => array(
			'label' => 'Google Merchant Center',
			'head'  => 'uapf_write_google_head',
			'offer' => 'uapf_write_google_item',
			'foot'  => "</channel>\n</rss>\n",
		),
	);

	/**
	 * Filters the feeds: another plugin adds a marketplace here (its ID — Latin letters, digits, “-” and “_”).
	 *
	 * @param array $feeds Feed ID => array( 'label', 'head' => function( XMLWriter $x, WP_Term[] $categories ),
	 *                     'offer' => function( XMLWriter $x, array $offer ), 'foot' => text that closes the head ).
	 */
	$feeds = (array) apply_filters( 'uapf_registry', $feeds );

	return array_filter(
		$feeds,
		static function ( $feed, $id ) {
			return sanitize_key( $id ) === $id && isset( $feed['label'], $feed['foot'] ) && is_callable( $feed['head'] ?? '' ) && is_callable( $feed['offer'] ?? '' );
		},
		ARRAY_FILTER_USE_BOTH
	);
}

/**
 * Settings with defaults.
 *
 * - enabled: feed ID => bool (all on by default);
 * - shop_name, company: <name> and <company> of a YML feed and the title of the Google feed (empty — the site name);
 * - vendor: the manufacturer of a product without a brand (Rozetka needs one; empty — such a product is left out of Rozetka);
 * - quantity: how many to show in stock when the stock of a product is not managed (Rozetka and Prom need a number);
 * - google_category: Google product category of products whose category has none (ID or path of the Google taxonomy).
 *
 * @return array
 */
function uapf_settings() {
	$defaults = array(
		'enabled'         => array_fill_keys( array_keys( uapf_registry() ), true ),
		'shop_name'       => '',
		'company'         => '',
		'vendor'          => '',
		'quantity'        => 10,
		'google_category' => '',
	);
	$saved    = get_option( UAPF_SETTINGS, array() );
	$settings = array_merge( $defaults, is_array( $saved ) ? $saved : array() );

	$settings['enabled']  = array_merge( $defaults['enabled'], array_map( 'boolval', (array) $settings['enabled'] ) );
	$settings['quantity'] = max( 1, (int) $settings['quantity'] );

	return $settings;
}

/**
 * Whether the feed is on.
 *
 * @param string $id Feed ID.
 * @return bool
 */
function uapf_enabled( $id ) {
	$settings = uapf_settings();

	return isset( uapf_registry()[ $id ] ) && ! empty( $settings['enabled'][ $id ] );
}

/**
 * Name of the shop in the feeds.
 *
 * @return string
 */
function uapf_shop_name() {
	$name = trim( (string) uapf_settings()['shop_name'] );

	return '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
}

/**
 * Company of the shop in YML feeds.
 *
 * @return string
 */
function uapf_company() {
	$company = trim( (string) uapf_settings()['company'] );

	return '' !== $company ? $company : uapf_shop_name();
}

/**
 * First part of the feed addresses: /product-feeds/rozetka.xml.
 *
 * @return string
 */
function uapf_base() {
	/**
	 * Filters the first part of the feed addresses (Latin letters, digits and “-”).
	 *
	 * @param string $base Default “product-feeds”.
	 */
	$base = sanitize_title( (string) apply_filters( 'uapf_base', 'product-feeds' ) );

	return '' !== $base ? $base : 'product-feeds';
}

/**
 * Public address of a feed.
 *
 * @param string $id Feed ID.
 * @return string
 */
function uapf_url( $id ) {
	// With “Plain” permalinks there are no rewrite rules.
	return get_option( 'permalink_structure' )
		? home_url( '/' . uapf_base() . '/' . $id . '.xml' )
		: add_query_arg( 'uapf_feed', $id, home_url( '/' ) );
}

/**
 * The state of the last build: feed ID => array( built (timestamp), count, size, skipped => [ product ID => reason ]
 * (the first 200), total (how many were left out) ).
 *
 * @return array
 */
function uapf_status() {
	$status = get_option( UAPF_STATUS, array() );

	return is_array( $status ) ? $status : array();
}

/**
 * The feeds for the admin and the demo: label, address, on / off and the state of the last build.
 *
 * @return array<string, array{id: string, label: string, url: string, enabled: bool, built: int, count: int, size: int, skipped: array, total: int}>
 */
function uapf_list() {
	$status = uapf_status();
	$list   = array();

	foreach ( uapf_registry() as $id => $feed ) {
		$state       = (array) ( $status[ $id ] ?? array() );
		$list[ $id ] = array(
			'id'      => $id,
			'label'   => (string) $feed['label'],
			'url'     => uapf_url( $id ),
			'enabled' => uapf_enabled( $id ),
			'built'   => (int) ( $state['built'] ?? 0 ),
			'count'   => (int) ( $state['count'] ?? 0 ),
			'size'    => (int) ( $state['size'] ?? 0 ),
			'skipped' => (array) ( $state['skipped'] ?? array() ),
			'total'   => (int) ( $state['total'] ?? 0 ),
		);
	}

	return $list;
}
