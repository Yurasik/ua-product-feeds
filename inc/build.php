<?php
/**
 * Building the feed files in the background and giving them at /<base>/<feed>.xml.
 *
 * One pass over the products writes all feeds that are on. A large catalogue does not fit into one request of a shared
 * hosting, so a build is a job: a step works for some seconds, remembers the last product and the size of the files,
 * and the next step goes on from there (Action Scheduler). The temporary files replace the old ones only when the last
 * product is written — a marketplace never gets half a feed. Rebuilt two minutes after a product, a price or the stock
 * changed (several changes — one build) and every hour (scheduled sale prices, pre-orders on sale).
 *
 * @package ua-product-feeds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Folder of the feed files (uploads/ua-product-feeds).
 *
 * @return string Path with a trailing slash.
 */
function uapf_dir() {
	$dir = trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'ua-product-feeds/';
	if ( ! is_dir( $dir ) && wp_mkdir_p( $dir ) ) {
		// An empty page instead of the list of files, if the server shows it.
		file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	return $dir;
}

/**
 * File of a feed.
 *
 * @param string $id Feed ID.
 * @return string
 */
function uapf_file( $id ) {
	return uapf_dir() . sanitize_key( $id ) . '.xml';
}

/**
 * Write to a file from the given place on; whatever a step that did not finish has left after it is cut off.
 *
 * WP_Filesystem can only write a file whole, and a feed grows by parts.
 *
 * @param string $file  File.
 * @param int    $bytes Where to write from (0 — a new file).
 * @param string $text  Text.
 * @return int|false The new size.
 */
function uapf_append( $file, $bytes, $text ) {
	clearstatcache( true, $file );
	if ( ! wp_is_writable( dirname( $file ) ) || ( $bytes && ( ! is_file( $file ) || filesize( $file ) < $bytes ) ) ) {
		return false;
	}

	// phpcs:disable WordPress.WP.AlternativeFunctions -- see above.
	$handle = fopen( $file, $bytes ? 'r+b' : 'wb' );
	if ( ! $handle ) {
		return false;
	}
	$done = ftruncate( $handle, $bytes ) && 0 === fseek( $handle, $bytes ) && strlen( $text ) === fwrite( $handle, $text );
	fclose( $handle );
	// phpcs:enable

	return $done ? $bytes + strlen( $text ) : false;
}

/**
 * Take the lock: two builds must not write the same files. The system lets it go by itself when PHP stops.
 *
 * @return resource|null|false Handle to give to uapf_unlock(), null when the disk has no locks, false — another build.
 */
function uapf_lock() {
	$handle = wp_is_writable( uapf_dir() ) ? fopen( uapf_dir() . 'build.lock', 'c' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- WP_Filesystem has no locks.
	if ( ! $handle ) {
		return null;
	}

	$busy = 0;
	if ( flock( $handle, LOCK_EX | LOCK_NB, $busy ) ) {
		return $handle;
	}
	fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

	return $busy ? false : null;
}

/**
 * Let the lock go.
 *
 * @param resource|null $handle Handle.
 */
function uapf_unlock( $handle ) {
	if ( $handle ) {
		flock( $handle, LOCK_UN );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}
}

/**
 * Categories of published products (for <categories> of YML) and their parents, parents before children.
 * Taken from the products themselves, not from the term counts: every categoryId of an offer is in the list.
 *
 * @return WP_Term[]
 */
function uapf_categories() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- once per build.
	$used = $wpdb->get_col(
		"SELECT DISTINCT tt.term_id FROM {$wpdb->term_relationships} tr
		INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
		INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
		WHERE tt.taxonomy = 'product_cat' AND p.post_type = 'product' AND p.post_status = 'publish'"
	);
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'orderby'    => 'term_id',
		)
	);
	if ( ! is_array( $terms ) || ! $used ) {
		return array();
	}

	$by_id    = array();
	$children = array();
	foreach ( $terms as $term ) {
		$by_id[ $term->term_id ]     = $term;
		$children[ $term->parent ][] = $term;
	}

	// A category with products and all its parents (in YML a child refers to its parent).
	$keep = array();
	foreach ( array_map( 'intval', $used ) as $term_id ) {
		for ( $id = $term_id; $id && isset( $by_id[ $id ] ) && ! isset( $keep[ $id ] ); $id = $by_id[ $id ]->parent ) {
			$keep[ $id ] = true;
		}
	}

	$ordered = array();
	$add     = static function ( $parent ) use ( &$add, &$ordered, $children, $keep ) {
		foreach ( $children[ $parent ] ?? array() as $term ) {
			if ( isset( $keep[ $term->term_id ] ) ) {
				$ordered[] = $term;
				$add( $term->term_id );
			}
		}
	};
	$add( 0 );

	return $ordered;
}

/**
 * The build that is not finished yet.
 *
 * @return array Empty when there is none.
 */
function uapf_job() {
	$job = get_option( UAPF_JOB, array() );

	return is_array( $job ) ? $job : array();
}

/**
 * Start a build: the heads of the files.
 *
 * Keys of a job: last (ID of the last written product), tries (steps in a row that did not finish), seconds (work so
 * far), names (names already in the Rozetka feed), feeds (feed ID => bytes, count, left, skipped).
 *
 * @return array Empty when the files cannot be written.
 */
function uapf_job_start() {
	delete_option( UAPF_AGAIN );

	$job        = array(
		'last'    => 0,
		'tries'   => 0,
		'seconds' => 0,
		'names'   => array(),
		'feeds'   => array(),
	);
	$categories = uapf_categories();
	foreach ( array_keys( uapf_registry() ) as $id ) {
		if ( ! uapf_enabled( $id ) ) {
			continue;
		}
		$bytes = uapf_append( uapf_file( $id ) . '.tmp', 0, uapf_head_xml( $id, $categories ) );
		if ( ! $bytes ) {
			return array();
		}
		$job['feeds'][ $id ] = array(
			'bytes'   => $bytes,
			'count'   => 0,
			'left'    => 0,
			'skipped' => array(),
		);
	}

	return $job;
}

/**
 * Write one page of products to all feeds.
 *
 * @param array $job      Job (changed).
 * @param int[] $ids      Products.
 * @param float $deadline When to stop (0 — not to).
 * @return bool False when a file cannot be written.
 */
function uapf_build_page( &$job, $ids, $deadline ) {
	$types = uapf_product_types();
	$xml   = array_fill_keys( array_keys( $job['feeds'] ), '' );

	_prime_post_caches( $ids );
	foreach ( $ids as $product_id ) {
		$job['last'] = $product_id;
		$product     = wc_get_product( $product_id );
		if ( ! $product || ! in_array( $product->get_type(), $types, true ) ) {
			continue;
		}

		$result = uapf_offers( $product );
		foreach ( array_keys( $job['feeds'] ) as $id ) {
			$skipped = $result['skipped'];
			foreach ( $result['offers'] as $offer ) {
				$offer  = uapf_feed_offer( $id, $offer );
				$reason = uapf_feed_skip_reason( $id, $offer );
				if ( '' !== $reason ) {
					$skipped[ (int) $offer['id'] ] = $reason;
					continue;
				}
				if ( 'rozetka' === $id ) {
					$offer['name'] = uapf_unique_name( $offer, $job['names'] );
				}
				$xml[ $id ] .= uapf_offer_xml( $id, $offer, "\t" ) . "\n";
				++$job['feeds'][ $id ]['count'];
			}

			// The admin page needs the first 200 with a reason and how many there are.
			$job['feeds'][ $id ]['left']   += count( $skipped );
			$job['feeds'][ $id ]['skipped'] = array_slice( $job['feeds'][ $id ]['skipped'] + $skipped, 0, 200, true );
		}

		if ( $deadline && microtime( true ) > $deadline ) {
			break;
		}
	}

	foreach ( $xml as $id => $text ) {
		$bytes = uapf_append( uapf_file( $id ) . '.tmp', $job['feeds'][ $id ]['bytes'], $text );
		if ( ! $bytes ) {
			return false;
		}
		$job['feeds'][ $id ]['bytes'] = $bytes;
	}

	// Thousands of products — without piling up the object cache in memory.
	wp_cache_flush_runtime();

	return true;
}

/**
 * Rozetka takes only one offer with the same name: to a repeated one the SKU (or the ID) is added.
 *
 * @param array $offer Offer data.
 * @param array $names Names that are taken (changed).
 * @return string
 */
function uapf_unique_name( $offer, &$names ) {
	$name = $offer['name'];
	$key  = crc32( mb_strtolower( $name ) );
	if ( isset( $names[ $key ] ) ) {
		$name .= ' (' . ( '' !== $offer['sku'] ? $offer['sku'] : $offer['id'] ) . ')';
		$key   = crc32( mb_strtolower( $name ) );
	}
	$names[ $key ] = 1;

	return $name;
}

/**
 * The last product is written: finish the files, put them in place of the old ones and remember the state.
 *
 * @param array $job Job.
 * @return bool False when no file could be put in place.
 */
function uapf_job_finish( $job ) {
	$status = uapf_status();
	$done   = ! $job['feeds'];
	foreach ( $job['feeds'] as $id => $feed ) {
		$file  = uapf_file( $id );
		$bytes = uapf_append( $file . '.tmp', $feed['bytes'], uapf_registry()[ $id ]['foot'] ?? '' );
		if ( ! $bytes || ! rename( $file . '.tmp', $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- replaces the file in one move.
			continue;
		}
		$done          = true;
		$status[ $id ] = array(
			'built'   => time(),
			'count'   => $feed['count'],
			'size'    => $bytes,
			'seconds' => round( $job['seconds'], 1 ),
			'skipped' => $feed['skipped'],
			'total'   => $feed['left'],
		);
	}
	update_option( UAPF_STATUS, $status, false );

	/**
	 * Fires after the feeds were built.
	 *
	 * @param array $status Feed ID => state of the build.
	 */
	do_action( 'uapf_built', $status );

	return $done;
}

/**
 * Build the feeds that are on: start or go on from where the last step stopped.
 *
 * @param float $seconds How long to work; 0 — to the end.
 * @return string built — ready; partial — time is over, call again; running — another build is at work;
 *                failed — the folder of the feeds cannot be written.
 */
function uapf_build( $seconds = 0 ) {
	$lock = uapf_lock();
	if ( false === $lock ) {
		return 'running';
	}

	$started  = microtime( true );
	$deadline = $seconds ? $started + $seconds : 0;
	$job      = uapf_job();
	if ( $job && $job['tries'] >= 3 ) {
		// Three steps in a row broke off (an error of another plugin, the memory limit) — into the log and from the start.
		wc_get_logger()->error( sprintf( 'The build of the feeds stopped three times after product %d.', $job['last'] ), array( 'source' => 'ua-product-feeds' ) );
		$job = array();
	}
	$job    = $job ? $job : uapf_job_start();
	$result = $job ? 'partial' : 'failed';
	if ( $job ) {
		++$job['tries'];
		update_option( UAPF_JOB, $job, false );
	}

	while ( 'partial' === $result && ( ! $deadline || microtime( true ) < $deadline ) ) {
		$ids = uapf_product_ids( $job['last'] );
		if ( ! $ids ) {
			$job['seconds'] += microtime( true ) - $started;
			$result          = uapf_job_finish( $job ) ? 'built' : 'failed';
		} elseif ( ! uapf_build_page( $job, $ids, $deadline ) ) {
			$result = 'failed';
		}
	}

	if ( 'partial' === $result ) {
		$job['tries']    = 0;
		$job['seconds'] += microtime( true ) - $started;
		update_option( UAPF_JOB, $job, false );
	} else {
		delete_option( UAPF_JOB );
	}
	uapf_unlock( $lock );

	return $result;
}

/**
 * One step of a build within the limits of the hosting; what is left goes on in the background.
 *
 * @return string See uapf_build().
 */
function uapf_build_step() {
	$limit = (int) ini_get( 'max_execution_time' );

	/**
	 * Filters how long one step of a build works.
	 *
	 * @param float $seconds Seconds: 20 or half of the PHP limit.
	 */
	$seconds = (float) apply_filters( 'uapf_step_seconds', $limit > 0 ? min( 20, $limit / 2 ) : 20 );
	$result  = uapf_build( max( 1, $seconds ) );

	if ( 'partial' === $result && function_exists( 'as_enqueue_async_action' ) ) {
		if ( ! uapf_is_waiting( 'uapf_continue' ) ) {
			as_enqueue_async_action( 'uapf_continue', array(), 'ua-product-feeds' );
		}
	} elseif ( 'built' === $result && get_option( UAPF_AGAIN ) ) {
		// Something changed while the build was going, maybe in a product that had been written.
		delete_option( UAPF_AGAIN );
		uapf_schedule();
	}

	return $result;
}
add_action( 'uapf_continue', 'uapf_build_step' );
add_action( 'uapf_rebuild_hourly', 'uapf_build_step' );

/**
 * A product changed two minutes ago. A build that is going now does not start over — it is repeated when it ends.
 */
function uapf_build_changed() {
	if ( uapf_job() ) {
		update_option( UAPF_AGAIN, 1, false );
	}
	uapf_build_step();
}
add_action( 'uapf_rebuild', 'uapf_build_changed' );

/**
 * Whether a background job waits for its turn. as_has_scheduled_action() counts the one that runs now too, and a job
 * plans the next one while it runs.
 *
 * @param string $hook Action.
 * @return bool
 */
function uapf_is_waiting( $hook ) {
	return (bool) as_get_scheduled_actions(
		array(
			'hook'     => $hook,
			'group'    => 'ua-product-feeds',
			'status'   => ActionScheduler_Store::STATUS_PENDING,
			'per_page' => 1,
		),
		'ids'
	);
}

/**
 * Rebuild in two minutes (one build for many changes in a row).
 */
function uapf_schedule() {
	if ( function_exists( 'as_schedule_single_action' ) && ! uapf_is_waiting( 'uapf_rebuild' ) ) {
		as_schedule_single_action( time() + 2 * MINUTE_IN_SECONDS, 'uapf_rebuild', array(), 'ua-product-feeds' );
	}
}

/**
 * Every hour — scheduled sale prices and pre-orders change without saving a product. Checked where background jobs
 * run and in the admin, not on every page of the store.
 */
function uapf_schedule_hourly() {
	if ( ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) && ! as_has_scheduled_action( 'uapf_rebuild_hourly', array(), 'ua-product-feeds' ) ) {
		// The first one at once: the feeds are ready soon after the plugin is turned on.
		as_schedule_recurring_action( time(), HOUR_IN_SECONDS, 'uapf_rebuild_hourly', array(), 'ua-product-feeds' );
	}
}
add_action( 'action_scheduler_init', 'uapf_schedule_hourly' );

/**
 * A product, its price or stock changed. An import changes thousands in one request — one check is enough.
 */
function uapf_product_changed() {
	static $scheduled = false;

	if ( ! $scheduled ) {
		$scheduled = true;
		uapf_schedule();
	}
}
add_action( 'woocommerce_new_product', 'uapf_product_changed', 10, 0 );
add_action( 'woocommerce_update_product', 'uapf_product_changed', 10, 0 );
add_action( 'woocommerce_update_product_variation', 'uapf_product_changed', 10, 0 );
add_action( 'woocommerce_product_set_stock', 'uapf_product_changed', 10, 0 );
add_action( 'woocommerce_variation_set_stock', 'uapf_product_changed', 10, 0 );
add_action( 'woocommerce_product_set_stock_status', 'uapf_product_changed', 10, 0 );
add_action( 'woocommerce_variation_set_stock_status', 'uapf_product_changed', 10, 0 );
// Names and parents of the categories are in YML.
add_action( 'created_product_cat', 'uapf_product_changed', 10, 0 );
add_action( 'edited_product_cat', 'uapf_product_changed', 10, 0 );
add_action( 'delete_product_cat', 'uapf_product_changed', 10, 0 );

/**
 * A product went to the trash or was deleted.
 *
 * @param int $post_id Post ID.
 */
function uapf_post_removed( $post_id ) {
	if ( in_array( get_post_type( $post_id ), array( 'product', 'product_variation' ), true ) ) {
		uapf_product_changed();
	}
}
add_action( 'trashed_post', 'uapf_post_removed' );
add_action( 'untrashed_post', 'uapf_post_removed' );
add_action( 'before_delete_post', 'uapf_post_removed' );

/**
 * Addresses /<base>/rozetka.xml …; the rules are rewritten only when the plugin or the first part changes.
 */
function uapf_rewrite() {
	$ids = implode( '|', array_map( 'preg_quote', array_keys( uapf_registry() ) ) );
	add_rewrite_rule( '^' . preg_quote( uapf_base(), '/' ) . '/(' . $ids . ')\.xml$', 'index.php?uapf_feed=$matches[1]', 'top' );

	$version = UAPF_VERSION . '|' . uapf_base() . '|' . $ids;
	if ( get_option( 'uapf_rules' ) !== $version ) {
		flush_rewrite_rules( false );
		update_option( 'uapf_rules', $version, true );
	}
}
add_action( 'init', 'uapf_rewrite' );

/**
 * Query variable of a feed address.
 *
 * @param string[] $vars Query variables.
 * @return string[]
 */
function uapf_query_vars( $vars ) {
	$vars[] = 'uapf_feed';

	return $vars;
}
add_filter( 'query_vars', 'uapf_query_vars' );

/**
 * A short text answer instead of a feed.
 *
 * @param int    $code HTTP status.
 * @param string $text Text.
 */
function uapf_serve_text( $code, $text ) {
	status_header( $code );
	nocache_headers();
	header( 'Content-Type: text/plain; charset=UTF-8' );
	echo esc_html( $text );
	exit;
}

/**
 * Give the file of a feed — before the main query and the theme. No file yet — build it now.
 *
 * @param WP $wp Request.
 */
function uapf_serve( $wp ) {
	$id = $wp->query_vars['uapf_feed'] ?? '';
	if ( ! is_string( $id ) || '' === $id ) {
		return;
	}

	if ( ! uapf_enabled( $id ) ) {
		uapf_serve_text( 404, __( 'This feed is off.', 'ua-product-feeds' ) );
	}

	$file = uapf_file( $id );
	if ( ! is_readable( $file ) ) {
		uapf_build_step();
		clearstatcache( true, $file );
	}
	if ( ! is_readable( $file ) ) {
		header( 'Retry-After: 120' );
		uapf_serve_text( 503, __( 'The feed is being built — try again in a couple of minutes.', 'ua-product-feeds' ) );
	}

	$modified = (int) filemtime( $file );
	status_header( 200 );
	header( 'Content-Type: application/xml; charset=UTF-8' );
	header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $modified ) . ' GMT' );
	header( 'Cache-Control: public, max-age=300' );
	// The feed is for marketplaces, not for search.
	header( 'X-Robots-Tag: noindex' );

	$since = isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ? strtotime( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ) ) : false;
	if ( $since && $since >= $modified ) {
		status_header( 304 );
		exit;
	}

	header( 'Content-Length: ' . filesize( $file ) );
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
	if ( 'head' !== $method ) {
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- straight to the output, not into memory.
	}
	exit;
}
add_action( 'parse_request', 'uapf_serve' );
