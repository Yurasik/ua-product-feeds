<?php
/**
 * Admin: WooCommerce → “Feeds” (tabs: the feeds with their addresses and state, products left out, settings),
 * “Do not add to feeds” in a product (tab “Advanced”), “Google category” in a product category.
 *
 * @package ua-product-feeds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page WooCommerce → “Feeds”.
 */
function uapf_admin_menu() {
	add_submenu_page(
		'woocommerce',
		__( 'Product feeds', 'ua-product-feeds' ),
		__( 'Feeds', 'ua-product-feeds' ),
		'manage_woocommerce',
		'ua-product-feeds',
		'uapf_admin_page'
	);
}
add_action( 'admin_menu', 'uapf_admin_menu', 60 );

/**
 * Address of the page.
 *
 * @param array $args Query arguments.
 * @return string
 */
function uapf_admin_url( $args = array() ) {
	return add_query_arg( array( 'page' => 'ua-product-feeds' ) + $args, admin_url( 'admin.php' ) );
}

/**
 * Styles and the “Copy” buttons of the page.
 *
 * @param string $hook Page of the admin.
 */
function uapf_admin_assets( $hook ) {
	if ( 'woocommerce_page_ua-product-feeds' !== $hook ) {
		return;
	}
	$url = plugin_dir_url( UAPF_FILE );

	wp_enqueue_style( 'uapf-admin', $url . 'assets/admin.css', array(), UAPF_VERSION );
	wp_enqueue_script( 'uapf-admin', $url . 'assets/admin.js', array(), UAPF_VERSION, array( 'in_footer' => true ) );
}
add_action( 'admin_enqueue_scripts', 'uapf_admin_assets' );

/**
 * “Feeds” next to “Deactivate” in the list of plugins.
 *
 * @param string[] $links Links.
 * @return string[]
 */
function uapf_admin_plugin_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( uapf_admin_url() ) . '">' . esc_html__( 'Feeds', 'ua-product-feeds' ) . '</a>' );

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( UAPF_FILE ), 'uapf_admin_plugin_links' );

/**
 * What a feed is for and where its address goes: feed ID => array( about, steps ).
 * A feed of another plugin has “about” (text) and “help” (steps) in uapf_registry().
 *
 * @param string $id Feed ID.
 * @return array{about: string, help: string[]}
 */
function uapf_admin_about( $id ) {
	$own = array(
		'rozetka' => array(
			'about' => __( 'XML for the seller account', 'ua-product-feeds' ),
			'help'  => array(
				__( 'In the seller account open “Product management” → “Validator”, paste the address and press “Check”.', 'ua-product-feeds' ),
				__( 'Fix what the validator has found.', 'ua-product-feeds' ),
				__( 'Send the address to Rozetka: they connect it to your seller profile. After that prices and stock are updated every hour.', 'ua-product-feeds' ),
			),
		),
		'prom'    => array(
			'about' => __( 'XML for the import by a link', 'ua-product-feeds' ),
			'help'  => array(
				__( 'In the Prom account open the import of products and choose the import by a link.', 'ua-product-feeds' ),
				__( 'Paste the address and start the import.', 'ua-product-feeds' ),
				__( 'After that Prom updates prices and stock every 4 hours and the rest once a day.', 'ua-product-feeds' ),
			),
		),
		'google'  => array(
			'about' => __( 'Also for the Facebook and Instagram catalogue', 'ua-product-feeds' ),
			'help'  => array(
				__( 'In Merchant Center open the settings → “Data sources” → “Add product source” → “Add products from a file”.', 'ua-product-feeds' ),
				__( 'Choose the link to the file and paste the address. Google reads it once a day; you can change the time there.', 'ua-product-feeds' ),
				__( 'For Facebook and Instagram: Commerce Manager → the catalogue → “Data sources” → a data feed with scheduled uploads from the same address.', 'ua-product-feeds' ),
			),
		),
	);
	if ( isset( $own[ $id ] ) ) {
		return $own[ $id ];
	}
	$feed = uapf_registry()[ $id ] ?? array();

	return array(
		'about' => (string) ( $feed['about'] ?? '' ),
		'help'  => array_map( 'strval', (array) ( $feed['help'] ?? array() ) ),
	);
}

/**
 * What stops the feeds or will not suit the marketplaces.
 *
 * @param array $feeds Feeds (uapf_list()).
 * @return array<int, array{0: string, 1: string}> Kind of a notice (error, warning) and text.
 */
function uapf_admin_warnings( $feeds ) {
	$on       = array_filter( $feeds, static fn( $feed ) => $feed['enabled'] );
	$warnings = array();
	if ( $on && ! wp_is_writable( uapf_dir() ) ) {
		$warnings[] = array( 'error', __( 'The feeds cannot be saved: WordPress has no right to write to the uploads folder. Ask your hosting to check it.', 'ua-product-feeds' ) );
	}

	$built = $on ? min( array_column( $on, 'built' ) ) : 0;
	if ( $built && time() - $built > DAY_IN_SECONDS ) {
		$warnings[] = array(
			'warning',
			/* translators: %s: time span, e.g. “2 days”. */
			sprintf( __( 'The feeds have not been updated for %s: background tasks do not run on this site. Press “Update now” and ask your hosting to turn on WP-Cron.', 'ua-product-feeds' ), human_time_diff( $built ) ),
		);
	}
	if ( isset( $on['rozetka'] ) && 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
		$warnings[] = array( 'warning', __( 'The site works without HTTPS. Rozetka takes photos only from https:// addresses: ask your hosting for a certificate and change the address in Settings → General.', 'ua-product-feeds' ) );
	}
	if ( 'UAH' !== get_woocommerce_currency() && ( isset( $on['rozetka'] ) || isset( $on['prom'] ) ) ) {
		/* translators: %s: currency code. */
		$warnings[] = array( 'warning', sprintf( __( 'Prices of the store are in %s. The Rozetka and Prom feeds are made for stores with prices in hryvnias (UAH).', 'ua-product-feeds' ), get_woocommerce_currency() ) );
	}

	return $warnings;
}

/**
 * State of a feed for the badge of its card.
 *
 * @param array $feed Feed (uapf_list()).
 * @return array{0: string, 1: string} Modifier of the badge and text.
 */
function uapf_admin_state( $feed ) {
	if ( ! $feed['enabled'] ) {
		return array( 'off', __( 'Off', 'ua-product-feeds' ) );
	}
	if ( ! $feed['built'] || uapf_job() ) {
		return array( 'building', __( 'Building…', 'ua-product-feeds' ) );
	}
	if ( time() - $feed['built'] < DAY_IN_SECONDS ) {
		/* translators: %s: time span, e.g. “12 minutes”. */
		return array( 'ready', sprintf( __( 'Updated %s ago', 'ua-product-feeds' ), human_time_diff( $feed['built'] ) ) );
	}

	/* translators: %s: date and time. */
	return array( 'old', sprintf( __( 'Updated on %s', 'ua-product-feeds' ), wp_date( 'd.m.Y, H:i', $feed['built'] ) ) );
}

/**
 * Products left out: product ID => array( reason => feed labels ).
 *
 * @param array $feeds Feeds (uapf_list()).
 * @return array
 */
function uapf_admin_skipped( $feeds ) {
	$rows = array();
	foreach ( $feeds as $feed ) {
		if ( ! $feed['enabled'] ) {
			continue;
		}
		foreach ( $feed['skipped'] as $product_id => $reason ) {
			$rows[ (int) $product_id ][ (string) $reason ][] = $feed['label'];
		}
	}
	ksort( $rows );

	return $rows;
}

/**
 * The page: heading, tabs and the open tab.
 */
function uapf_admin_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}

	$feeds   = uapf_list();
	$skipped = uapf_admin_skipped( $feeds );
	// Only the first 200 products of each feed are kept.
	$total = max( 0, count( $skipped ), ...array_values( array_map( static fn( $feed ) => $feed['enabled'] ? $feed['total'] : 0, $feeds ) ) );
	$tabs  = array(
		'feeds'    => __( 'Feeds', 'ua-product-feeds' ),
		'left-out' => __( 'Left out', 'ua-product-feeds' ),
		'settings' => __( 'Settings', 'ua-product-feeds' ),
	);
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- which tab to show and a message after a redirect.
	$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
	$notice = isset( $_GET['uapf'] ) ? sanitize_key( wp_unslash( $_GET['uapf'] ) ) : '';
	// phpcs:enable
	$tab      = isset( $tabs[ $tab ] ) ? $tab : 'feeds';
	$messages = array(
		'saved'   => array( 'success', __( 'Settings saved. The feeds will be updated in a couple of minutes.', 'ua-product-feeds' ) ),
		'built'   => array( 'success', __( 'The feeds are updated.', 'ua-product-feeds' ) ),
		'running' => array( 'info', __( 'The feeds are being updated right now.', 'ua-product-feeds' ) ),
		'partial' => array( 'info', __( 'There are many products: the rest is being added in the background. Until then the marketplaces get the previous feeds.', 'ua-product-feeds' ) ),
		'failed'  => array( 'error', __( 'The feeds are not updated: the files could not be written.', 'ua-product-feeds' ) ),
	);
	?>
	<div class="wrap uapf">
		<div class="uapf__head">
			<h1 class="uapf__title"><?php esc_html_e( 'Product feeds', 'ua-product-feeds' ); ?></h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="uapf_rebuild">
				<?php wp_nonce_field( 'uapf_rebuild' ); ?>
				<?php submit_button( __( 'Update now', 'ua-product-feeds' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<hr class="wp-header-end">

		<nav class="uapf__tabs" aria-label="<?php esc_attr_e( 'Product feeds', 'ua-product-feeds' ); ?>">
			<?php foreach ( $tabs as $id => $label ) : ?>
				<a class="uapf__tab" href="<?php echo esc_url( uapf_admin_url( 'feeds' === $id ? array() : array( 'tab' => $id ) ) ); ?>"<?php echo $id === $tab ? ' aria-current="page"' : ''; ?>>
					<?php echo esc_html( $label ); ?>
					<?php if ( 'left-out' === $id && $total ) : ?>
						<span class="uapf__number"><?php echo esc_html( number_format_i18n( $total ) ); ?></span>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<?php
		if ( isset( $messages[ $notice ] ) ) {
			uapf_admin_notice( $messages[ $notice ][0], $messages[ $notice ][1], true );
		}
		if ( 'settings' === $tab ) {
			uapf_admin_tab_settings( $feeds );
		} elseif ( 'left-out' === $tab ) {
			uapf_admin_tab_left_out( $feeds, $skipped, $total );
		} else {
			uapf_admin_tab_feeds( $feeds );
		}
		?>
	</div>
	<?php
}

/**
 * A notice inside the page.
 *
 * @param string $kind        success, info, warning or error.
 * @param string $text        Text.
 * @param bool   $dismissible Whether it can be closed.
 */
function uapf_admin_notice( $kind, $text, $dismissible = false ) {
	printf( '<div class="notice notice-%1$s inline uapf__notice%2$s"><p>%3$s</p></div>', esc_attr( $kind ), $dismissible ? ' is-dismissible' : '', esc_html( $text ) );
}

/**
 * Tab “Feeds”: a card for every feed.
 *
 * @param array $feeds Feeds (uapf_list()).
 */
function uapf_admin_tab_feeds( $feeds ) {
	foreach ( uapf_admin_warnings( $feeds ) as $warning ) {
		uapf_admin_notice( $warning[0], $warning[1] );
	}
	$on       = array_filter( $feeds, static fn( $feed ) => $feed['enabled'] );
	$building = array_filter( $on, static fn( $feed ) => 'building' === uapf_admin_state( $feed )[0] );
	if ( $on && ! array_filter( array_column( $on, 'built' ) ) ) {
		uapf_admin_notice( 'info', __( 'The feeds are being built for the first time — usually it takes a minute or two. You can close this page: the work goes on in the background.', 'ua-product-feeds' ) );
	}
	?>
	<p class="uapf__lead"><?php esc_html_e( 'Marketplaces take the products of the store from these addresses by themselves. You paste an address into the account of a marketplace only once.', 'ua-product-feeds' ); ?></p>

	<div class="uapf__cards"<?php echo $building ? ' data-refresh="' . esc_url( uapf_admin_url() ) . '"' : ''; ?>>
		<?php
		foreach ( $feeds as $feed ) :
			$about = uapf_admin_about( $feed['id'] );
			$state = uapf_admin_state( $feed );
			?>
			<section class="uapf__card" aria-labelledby="uapf-<?php echo esc_attr( $feed['id'] ); ?>">
				<div class="uapf__card-head">
					<span class="uapf__mark" aria-hidden="true"><?php echo esc_html( strtoupper( mb_substr( $feed['label'], 0, 1 ) ) ); ?></span>
					<div class="uapf__names">
						<h2 class="uapf__name" id="uapf-<?php echo esc_attr( $feed['id'] ); ?>"><?php echo esc_html( $feed['label'] ); ?></h2>
						<?php if ( $about['about'] ) : ?>
							<p class="uapf__about"><?php echo esc_html( $about['about'] ); ?></p>
						<?php endif; ?>
					</div>
					<span class="uapf__state uapf__state--<?php echo esc_attr( $state[0] ); ?>"><?php echo esc_html( $state[1] ); ?></span>
				</div>

				<?php if ( $feed['enabled'] ) : ?>
					<div class="uapf__address">
						<input class="code uapf__url" type="text" readonly value="<?php echo esc_url( $feed['url'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: feed name. */ __( 'Address of the %s feed', 'ua-product-feeds' ), $feed['label'] ) ); ?>">
						<button class="button uapf__copy" type="button" data-copy="<?php echo esc_url( $feed['url'] ); ?>" data-copied="<?php esc_attr_e( 'Copied', 'ua-product-feeds' ); ?>" hidden><?php esc_html_e( 'Copy', 'ua-product-feeds' ); ?></button>
						<a class="button" href="<?php echo esc_url( $feed['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open', 'ua-product-feeds' ); ?></a>
					</div>
					<div class="uapf__facts">
						<strong>
							<?php
							echo esc_html(
								$feed['built'] ? sprintf(
									/* translators: %s: number of products. */
									_n( '%s product in the feed', '%s products in the feed', $feed['count'], 'ua-product-feeds' ),
									number_format_i18n( $feed['count'] )
								) : __( 'No products yet', 'ua-product-feeds' )
							);
							?>
						</strong>
						<?php if ( $feed['total'] ) : ?>
							<a href="<?php echo esc_url( uapf_admin_url( array( 'tab' => 'left-out' ) ) ); ?>">
								<?php
								/* translators: %s: number of products. */
								echo esc_html( sprintf( _n( '%s left out', '%s left out', $feed['total'], 'ua-product-feeds' ), number_format_i18n( $feed['total'] ) ) );
								?>
							</a>
						<?php endif; ?>
						<?php if ( $about['help'] ) : ?>
							<details class="uapf__help">
								<summary><?php esc_html_e( 'Where do I paste the address?', 'ua-product-feeds' ); ?></summary>
								<ol>
									<?php foreach ( $about['help'] as $step ) : ?>
										<li><?php echo esc_html( $step ); ?></li>
									<?php endforeach; ?>
								</ol>
							</details>
						<?php endif; ?>
					</div>
				<?php else : ?>
					<p class="uapf__off">
						<?php esc_html_e( 'The feed is off: at its address the marketplace gets “Not found”.', 'ua-product-feeds' ); ?>
						<a href="<?php echo esc_url( uapf_admin_url( array( 'tab' => 'settings' ) ) ); ?>"><?php esc_html_e( 'Turn it on in the settings', 'ua-product-feeds' ); ?></a>
					</p>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>

	<p class="description"><?php esc_html_e( 'The feeds are updated by themselves: a couple of minutes after a product, its price or stock changes, and every hour.', 'ua-product-feeds' ); ?></p>
	<?php
}

/**
 * Tab “Left out”: published products that are not in the feeds and why.
 *
 * @param array $feeds   Feeds (uapf_list()).
 * @param array $skipped Products (uapf_admin_skipped()).
 * @param int   $total   How many are left out in all.
 */
function uapf_admin_tab_left_out( $feeds, $skipped, $total ) {
	$on = array_filter( $feeds, static fn( $feed ) => $feed['enabled'] );
	if ( ! $skipped ) {
		if ( ! $on ) {
			$text = __( 'All feeds are off.', 'ua-product-feeds' );
		} elseif ( array_filter( array_column( $on, 'built' ) ) ) {
			$text = __( 'All published products are in the feeds.', 'ua-product-feeds' );
		} else {
			$text = __( 'The feeds are not ready yet. The products that do not get into them will be listed here, with the reason.', 'ua-product-feeds' );
		}
		echo '<p class="uapf__lead">' . esc_html( $text ) . '</p>';

		return;
	}
	?>
	<p class="uapf__lead"><?php esc_html_e( 'These products are published, but the marketplaces do not get them. Fix the reason, and the product will be in the feed in a couple of minutes.', 'ua-product-feeds' ); ?></p>
	<table class="uapf__table">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Product', 'ua-product-feeds' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Why', 'ua-product-feeds' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Feeds', 'ua-product-feeds' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			foreach ( $skipped as $product_id => $reasons ) :
				$product = wc_get_product( $product_id );
				$edit    = $product ? get_edit_post_link( $product->get_parent_id() ? $product->get_parent_id() : $product_id ) : '';
				foreach ( $reasons as $reason => $labels ) :
					$labels = array_unique( $labels );
					?>
					<tr>
						<td>
							<?php if ( $product && $edit ) : ?>
								<a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $product->get_name() ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $product ? $product->get_name() : '#' . $product_id ); ?>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $reason ); ?></td>
						<td class="uapf__feeds"><?php echo esc_html( count( $on ) > 1 && count( $labels ) === count( $on ) ? __( 'All feeds', 'ua-product-feeds' ) : implode( ', ', $labels ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $total > count( $skipped ) ) : ?>
		<p class="description">
			<?php
			/* translators: %s: how many products are left out. */
			echo esc_html( sprintf( __( 'Here are the first 200 products of each feed; %s are left out in all.', 'ua-product-feeds' ), number_format_i18n( $total ) ) );
			?>
		</p>
	<?php endif; ?>
	<?php
}

/**
 * Tab “Settings”.
 *
 * @param array $feeds Feeds (uapf_list()).
 */
function uapf_admin_tab_settings( $feeds ) {
	$settings = uapf_settings();
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="uapf_save">
		<?php wp_nonce_field( 'uapf_save' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Feeds', 'ua-product-feeds' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Feeds', 'ua-product-feeds' ); ?></legend>
						<?php foreach ( $feeds as $feed ) : ?>
							<label><input type="checkbox" name="enabled[<?php echo esc_attr( $feed['id'] ); ?>]" value="1"<?php checked( $feed['enabled'] ); ?>> <?php echo esc_html( $feed['label'] ); ?></label><br>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'At the address of a feed that is off the marketplace gets “Not found”.', 'ua-product-feeds' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="uapf-shop-name"><?php esc_html_e( 'Shop name', 'ua-product-feeds' ); ?></label></th>
				<td>
					<input class="regular-text" id="uapf-shop-name" type="text" name="shop_name" value="<?php echo esc_attr( $settings['shop_name'] ); ?>" placeholder="<?php echo esc_attr( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ); ?>">
					<p class="description"><?php esc_html_e( 'At the top of the feed. Empty — the site name.', 'ua-product-feeds' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="uapf-company"><?php esc_html_e( 'Company', 'ua-product-feeds' ); ?></label></th>
				<td>
					<input class="regular-text" id="uapf-company" type="text" name="company" value="<?php echo esc_attr( $settings['company'] ); ?>" placeholder="<?php echo esc_attr( uapf_shop_name() ); ?>">
					<p class="description"><?php esc_html_e( 'Rozetka and Prom: the seller, e.g. “FOP Ivanenko I. I.”. Empty — the shop name.', 'ua-product-feeds' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="uapf-vendor"><?php esc_html_e( 'Manufacturer', 'ua-product-feeds' ); ?></label></th>
				<td>
					<input class="regular-text" id="uapf-vendor" type="text" name="vendor" value="<?php echo esc_attr( $settings['vendor'] ); ?>">
					<p class="description"><?php esc_html_e( 'For products without a brand. Rozetka needs a manufacturer: without it such products are left out of the Rozetka feed.', 'ua-product-feeds' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="uapf-quantity"><?php esc_html_e( 'Quantity in stock', 'ua-product-feeds' ); ?></label></th>
				<td>
					<input class="small-text" id="uapf-quantity" type="number" min="1" step="1" name="quantity" value="<?php echo esc_attr( (string) $settings['quantity'] ); ?>">
					<p class="description"><?php esc_html_e( 'For products in stock whose stock is not counted (Rozetka needs a number). Where the stock is counted, the feed gives the real number.', 'ua-product-feeds' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="uapf-google-category"><?php esc_html_e( 'Google category', 'ua-product-feeds' ); ?></label></th>
				<td>
					<input class="regular-text" id="uapf-google-category" type="text" name="google_category" value="<?php echo esc_attr( $settings['google_category'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. 784 or Media > Books', 'ua-product-feeds' ); ?>">
					<p class="description">
						<?php
						printf(
							/* translators: %s: link to the Google product taxonomy. */
							esc_html__( 'For products whose category has no Google category of its own (it is set in Products → Categories). The number or the path from the %s.', 'ua-product-feeds' ),
							'<a href="https://support.google.com/merchants/answer/6324436" target="_blank" rel="noopener">' . esc_html__( 'Google product taxonomy', 'ua-product-feeds' ) . '</a>'
						);
						?>
					</p>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Save settings', 'ua-product-feeds' ) ); ?>
	</form>
	<?php
}

/**
 * Save the settings.
 */
function uapf_admin_save() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You cannot change the feeds.', 'ua-product-feeds' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'uapf_save' );

	$enabled = array();
	foreach ( array_keys( uapf_registry() ) as $id ) {
		$enabled[ $id ] = ! empty( $_POST['enabled'][ $id ] );
	}

	update_option(
		UAPF_SETTINGS,
		array(
			'enabled'         => $enabled,
			'shop_name'       => sanitize_text_field( wp_unslash( $_POST['shop_name'] ?? '' ) ),
			'company'         => sanitize_text_field( wp_unslash( $_POST['company'] ?? '' ) ),
			'vendor'          => sanitize_text_field( wp_unslash( $_POST['vendor'] ?? '' ) ),
			'quantity'        => max( 1, absint( $_POST['quantity'] ?? 10 ) ),
			'google_category' => sanitize_text_field( wp_unslash( $_POST['google_category'] ?? '' ) ),
		),
		true
	);
	// A build with the old settings does not go on.
	delete_option( UAPF_JOB );
	update_option( UAPF_AGAIN, 1, false );
	uapf_schedule();

	wp_safe_redirect( uapf_admin_url(
			array(
				'tab'  => 'settings',
				'uapf' => 'saved',
			)
		) );
	exit;
}
add_action( 'admin_post_uapf_save', 'uapf_admin_save' );

/**
 * “Rebuild now”.
 */
function uapf_admin_rebuild() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You cannot change the feeds.', 'ua-product-feeds' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'uapf_rebuild' );

	wp_safe_redirect( uapf_admin_url( array( 'uapf' => uapf_build_step() ) ) );
	exit;
}
add_action( 'admin_post_uapf_rebuild', 'uapf_admin_rebuild' );

/**
 * Product, tab “Advanced”: “Do not add to feeds”.
 */
function uapf_admin_product_field() {
	woocommerce_wp_checkbox(
		array(
			'id'          => UAPF_EXCLUDE,
			'label'       => __( 'Marketplace feeds', 'ua-product-feeds' ),
			'description' => __( 'Do not add to feeds (Rozetka, Prom, Google)', 'ua-product-feeds' ),
		)
	);
}
add_action( 'woocommerce_product_options_advanced', 'uapf_admin_product_field' );

/**
 * Save “Do not add to feeds” (the nonce of the product form is checked by WooCommerce).
 *
 * @param WC_Product $product Product.
 */
function uapf_admin_product_save( $product ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- woocommerce_admin_process_product_object runs after the check of the product form.
	$exclude = ! empty( $_POST[ UAPF_EXCLUDE ] );
	if ( $exclude ) {
		$product->update_meta_data( UAPF_EXCLUDE, 'yes' );
	} else {
		$product->delete_meta_data( UAPF_EXCLUDE );
	}
}
add_action( 'woocommerce_admin_process_product_object', 'uapf_admin_product_save' );

/**
 * Product category, form “Add”: “Google category”.
 */
function uapf_admin_category_add_field() {
	?>
	<div class="form-field term-uapf-google-wrap">
		<label for="uapf-google"><?php esc_html_e( 'Google category', 'ua-product-feeds' ); ?></label>
		<input id="uapf-google" type="text" name="<?php echo esc_attr( UAPF_GOOGLE_CATEGORY ); ?>" value="">
		<p><?php esc_html_e( 'For the Google feed: the number or the path of the Google product taxonomy (e.g. 784 — “Media > Books”). Empty — of the parent category or from WooCommerce → Feeds.', 'ua-product-feeds' ); ?></p>
	</div>
	<?php
}
add_action( 'product_cat_add_form_fields', 'uapf_admin_category_add_field', 20 );

/**
 * Product category, form “Edit”: “Google category”.
 *
 * @param WP_Term $term Category.
 */
function uapf_admin_category_edit_field( $term ) {
	?>
	<tr class="form-field term-uapf-google-wrap">
		<th scope="row"><label for="uapf-google"><?php esc_html_e( 'Google category', 'ua-product-feeds' ); ?></label></th>
		<td>
			<input id="uapf-google" type="text" name="<?php echo esc_attr( UAPF_GOOGLE_CATEGORY ); ?>" value="<?php echo esc_attr( (string) get_term_meta( $term->term_id, UAPF_GOOGLE_CATEGORY, true ) ); ?>">
			<p class="description"><?php esc_html_e( 'For the Google feed: the number or the path of the Google product taxonomy (e.g. 784 — “Media > Books”). Empty — of the parent category or from WooCommerce → Feeds.', 'ua-product-feeds' ); ?></p>
		</td>
	</tr>
	<?php
}
add_action( 'product_cat_edit_form_fields', 'uapf_admin_category_edit_field', 20 );

/**
 * Save “Google category” of a product category (the nonce of the term form is checked by WordPress).
 *
 * @param int $term_id Category ID.
 */
function uapf_admin_category_save( $term_id ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- created_ / edited_product_cat run after the check of the term form.
	if ( ! isset( $_POST[ UAPF_GOOGLE_CATEGORY ] ) || ! current_user_can( 'manage_product_terms' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
	$value = sanitize_text_field( wp_unslash( $_POST[ UAPF_GOOGLE_CATEGORY ] ) );
	if ( '' === $value ) {
		delete_term_meta( $term_id, UAPF_GOOGLE_CATEGORY );
	} else {
		update_term_meta( $term_id, UAPF_GOOGLE_CATEGORY, $value );
	}
}
add_action( 'created_product_cat', 'uapf_admin_category_save' );
add_action( 'edited_product_cat', 'uapf_admin_category_save' );
