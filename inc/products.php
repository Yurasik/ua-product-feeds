<?php
/**
 * Products for the feeds: which go in and the data of an offer (one product or one variation), the same for all
 * feeds — the writers (inc/writers.php) take from it what their format needs.
 *
 * @package ua-product-feeds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product types to look through: all registered except grouped (a list of other products) and external
 * (sold elsewhere); variations come with their variable product.
 *
 * @return string[]
 */
function uapf_product_types() {
	$types = array_diff( array_keys( wc_get_product_types() ), array( 'grouped', 'external' ) );

	/**
	 * Filters the product types the feeds look through.
	 *
	 * @param string[] $types Product types.
	 */
	return array_values( (array) apply_filters( 'uapf_product_types', $types ) );
}

/**
 * The next published products (IDs, oldest first — the order of a feed does not jump between builds). After an ID, not
 * by pages: a product added or removed between two steps of a build does not shift the rest.
 *
 * @param int $after The last ID that was read.
 * @param int $limit How many.
 * @return int[]
 */
function uapf_product_ids( $after = 0, $limit = 100 ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- once per page of a build; WP_Query cannot go on from an ID.
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT %d", $after, $limit ) );

	return array_map( 'intval', $ids );
}

/**
 * Why a product is left out of all feeds ('' — it goes in).
 *
 * @param WC_Product $product Product.
 * @return string
 */
function uapf_skip_reason( $product ) {
	$reason = '';
	if ( 'yes' === $product->get_meta( UAPF_EXCLUDE ) ) {
		$reason = __( 'Marked “Do not add to feeds”', 'ua-product-feeds' );
	} elseif ( 'hidden' === $product->get_catalog_visibility() ) {
		$reason = __( 'Hidden from the catalogue', 'ua-product-feeds' );
	} elseif ( '' !== $product->get_post_password() ) {
		$reason = __( 'Protected with a password', 'ua-product-feeds' );
	}

	/**
	 * Filters why a product is left out of all feeds — a module returns a reason for what marketplaces do not sell.
	 *
	 * @param string     $reason  Reason for people or ''.
	 * @param WC_Product $product Product.
	 */
	return (string) apply_filters( 'uapf_skip_reason', $reason, $product );
}

/**
 * Offers of a product: one, or one per variation of a variable product.
 *
 * @param WC_Product $product Product.
 * @return array{offers: array[], skipped: array<int, string>} Offers and what was left out (ID => reason).
 */
function uapf_offers( $product ) {
	$result = array(
		'offers'  => array(),
		'skipped' => array(),
	);

	$reason = uapf_skip_reason( $product );
	if ( '' !== $reason ) {
		$result['skipped'][ $product->get_id() ] = $reason;
		return $result;
	}

	$items = array( $product );
	if ( $product->is_type( 'variable' ) ) {
		$items = array();
		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( $variation && 'publish' === $variation->get_status() ) {
				$items[] = $variation;
			}
		}
	}

	foreach ( $items as $item ) {
		$parent = $item->is_type( 'variation' ) ? $product : null;
		$offer  = uapf_offer( $item, $parent );
		if ( '' === $offer['price'] || (float) $offer['price'] <= 0 ) {
			$result['skipped'][ $item->get_id() ] = __( 'No price', 'ua-product-feeds' );
		} elseif ( ! $offer['images'] ) {
			$result['skipped'][ $item->get_id() ] = __( 'No photo', 'ua-product-feeds' );
		} else {
			$result['offers'][] = $offer;
		}
	}

	return $result;
}

/**
 * Data of one offer.
 *
 * Keys: id, group_id, group_name (name of the variable product), options (attributes of a variation: array( name,
 * value )), name, url, price, regular_price (with VAT), sale_from, sale_to (timestamps or 0), currency, availability
 * (array( status: in_stock | out_of_stock | backorder | preorder, date: Y-m-d | '' )), quantity, managed (stock is
 * counted), images (URLs), description (simple HTML), category (term ID), category_path, vendor, sku, gtin, keywords,
 * params (key => array( name, value (text), values (list) )), google_category.
 *
 * @param WC_Product      $product Product or variation.
 * @param WC_Product|null $parent  Variable product of a variation.
 * @return array
 */
function uapf_offer( $product, $parent = null ) {
	$base     = $parent ? $parent : $product;
	$category = uapf_primary_category( $base );
	$on_sale  = $product->is_on_sale();
	$from     = $on_sale ? $product->get_date_on_sale_from() : null;
	$to       = $on_sale ? $product->get_date_on_sale_to() : null;

	$name = $base->get_name();
	if ( $parent ) {
		$attributes = wc_get_formatted_variation( $product, true, false, false );
		$name      .= '' !== $attributes ? ', ' . $attributes : '';
	}

	$offer = array(
		'id'              => (string) $product->get_id(),
		'group_id'        => $parent ? (string) $parent->get_id() : '',
		'group_name'      => $parent ? uapf_clean_text( $parent->get_name() ) : '',
		'options'         => $parent ? array_values( uapf_clean_params( uapf_options( $product, $parent ) ) ) : array(),
		'name'            => uapf_clean_text( $name ),
		'url'             => uapf_encode_url( $product->get_permalink() ),
		'price'           => uapf_price_with_tax( $product, $product->get_price() ),
		'regular_price'   => uapf_price_with_tax( $product, $product->get_regular_price() ),
		'sale_from'       => $from ? $from->getTimestamp() : 0,
		'sale_to'         => $to ? $to->getTimestamp() : 0,
		'currency'        => get_woocommerce_currency(),
		'availability'    => uapf_availability( $product ),
		'quantity'        => 0,
		'managed'         => $product->managing_stock(),
		'images'          => uapf_images( $product, $parent ),
		'description'     => uapf_description( $base ),
		'category'        => $category ? $category->term_id : 0,
		'category_path'   => $category ? uapf_category_path( $category ) : '',
		'vendor'          => uapf_vendor( $base ),
		'sku'             => (string) $product->get_sku( 'edit' ),
		'gtin'            => uapf_gtin( $product, $parent ),
		'keywords'        => uapf_keywords( $base ),
		'params'          => uapf_params( $product, $parent ),
		'google_category' => uapf_google_category( $base, $category ),
	);

	if ( $offer['managed'] ) {
		$offer['quantity'] = max( 0, (int) $product->get_stock_quantity() );
	} elseif ( 'in_stock' === $offer['availability']['status'] ) {
		$offer['quantity'] = uapf_settings()['quantity'];
	}

	/**
	 * Filters the data of an offer before it is written to the feeds.
	 *
	 * @param array           $offer   Offer data (see uapf_offer()).
	 * @param WC_Product      $product Product or variation.
	 * @param WC_Product|null $parent  Variable product of a variation.
	 */
	return (array) apply_filters( 'uapf_offer', $offer, $product, $parent );
}

/**
 * What the buyer pays: marketplaces and Google want the price with VAT, also when the store keeps prices without it.
 * In the USA and Canada Google wants it without the sales tax.
 *
 * @param WC_Product   $product Product or variation.
 * @param string|float $price   Price as it is in the store.
 * @return string '' — no price.
 */
function uapf_price_with_tax( $product, $price ) {
	if ( '' === (string) $price || wc_prices_include_tax() || ! $product->is_taxable() || in_array( WC()->countries->get_base_country(), array( 'US', 'CA' ), true ) ) {
		return (string) $price;
	}
	// Rates of the store, not of the visitor whose request happened to build the feed.
	$taxes = WC_Tax::calc_tax( (float) $price, WC_Tax::get_base_tax_rates( $product->get_tax_class( 'unfiltered' ) ), false );

	return (string) round( (float) $price + array_sum( $taxes ), wc_get_price_decimals() );
}

/**
 * Address with everything that is not plain ASCII encoded (RFC 3986): Rozetka does not take photos with Cyrillic letters
 * or spaces in the address, Google needs an encoded one too.
 *
 * @param string $url URL.
 * @return string
 */
function uapf_encode_url( $url ) {
	return (string) preg_replace_callback(
		'/[^\x21-\x7E]/',
		static function ( $byte ) {
			return rawurlencode( $byte[0] );
		},
		(string) $url
	);
}

/**
 * Availability: from the stock status; a module (pre-orders) changes it with the filter.
 *
 * @param WC_Product $product Product or variation.
 * @return array{status: string, date: string}
 */
function uapf_availability( $product ) {
	$map          = array(
		'instock'     => 'in_stock',
		'outofstock'  => 'out_of_stock',
		'onbackorder' => 'backorder',
	);
	$availability = array(
		'status' => $map[ $product->get_stock_status( 'edit' ) ] ?? 'out_of_stock',
		'date'   => '',
	);

	/**
	 * Filters the availability of a product in the feeds.
	 *
	 * @param array      $availability array( 'status' => in_stock | out_of_stock | backorder | preorder, 'date' => Y-m-d or '' ).
	 * @param WC_Product $product      Product or variation.
	 */
	$availability = (array) apply_filters( 'uapf_availability', $availability, $product );

	return array(
		'status' => in_array( $availability['status'] ?? '', array( 'in_stock', 'out_of_stock', 'backorder', 'preorder' ), true ) ? $availability['status'] : 'out_of_stock',
		'date'   => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $availability['date'] ?? '' ) ) ? (string) $availability['date'] : '',
	);
}

/**
 * Photos: the main one first, then the gallery (a variation — its own photo, then the photos of the product).
 *
 * @param WC_Product      $product Product or variation.
 * @param WC_Product|null $parent  Variable product of a variation.
 * @return string[] URLs of the full-size files, without repeats.
 */
function uapf_images( $product, $parent = null ) {
	$ids = array( (int) $product->get_image_id( 'edit' ) );
	if ( $parent ) {
		$ids[] = (int) $parent->get_image_id( 'edit' );
		$ids   = array_merge( $ids, $parent->get_gallery_image_ids( 'edit' ) );
	} else {
		$ids = array_merge( $ids, $product->get_gallery_image_ids( 'edit' ) );
	}

	$urls = array();
	foreach ( array_unique( array_filter( array_map( 'intval', $ids ) ) ) as $id ) {
		$url = wp_get_attachment_image_url( $id, 'full' );
		if ( $url ) {
			$urls[] = uapf_encode_url( $url );
		}
	}

	/**
	 * Filters the photos of an offer (a module without its own photos gives them here).
	 *
	 * @param string[]   $urls    URLs.
	 * @param WC_Product $product Product or variation.
	 */
	return array_values( array_unique( (array) apply_filters( 'uapf_images', $urls, $product ) ) );
}

/**
 * Description for the feeds: the short description, then the full one; simple HTML without links, images and blocks.
 *
 * @param WC_Product $product Product.
 * @return string
 */
function uapf_description( $product ) {
	$parts = array();
	foreach ( array( $product->get_short_description( 'edit' ), $product->get_description( 'edit' ) ) as $text ) {
		$text = trim( excerpt_remove_blocks( strip_shortcodes( (string) $text ) ) );
		if ( '' !== $text ) {
			$parts[] = wpautop( $text );
		}
	}

	$allowed = array(
		'p'      => array(),
		'br'     => array(),
		'ul'     => array(),
		'ol'     => array(),
		'li'     => array(),
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
	);
	$html    = wp_kses( implode( "\n", $parts ), $allowed );
	$html    = preg_replace( array( '/<p>\s*<\/p>/', '/>\s*\n\s*</' ), array( '', ">\n<" ), $html );

	/**
	 * Filters the description of a product in the feeds (simple HTML).
	 *
	 * @param string     $html    Description.
	 * @param WC_Product $product Product.
	 */
	return uapf_clean_text( trim( (string) apply_filters( 'uapf_description', $html, $product ) ) );
}

/**
 * Plain text of a description (Google): paragraphs and list items on their own lines.
 *
 * @param string $html Simple HTML.
 * @param int    $max  Longest length.
 * @return string
 */
function uapf_plain_text( $html, $max = 5000 ) {
	$text = preg_replace( '/<\/(p|li|ul|ol)>|<br\s*\/?>/i', "\n", $html );
	$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = trim( preg_replace( array( '/[ \t]+/', '/\s*\n\s*/' ), array( ' ', "\n" ), $text ) );

	return mb_strlen( $text ) > $max ? rtrim( mb_substr( $text, 0, $max - 1 ) ) . '…' : $text;
}

/**
 * Text without characters XML does not allow and without extra spaces in one line.
 *
 * @param string $text Text.
 * @return string
 */
function uapf_clean_text( $text ) {
	$text = (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $text );

	return false === strpos( $text, '<' ) ? trim( preg_replace( '/\s+/u', ' ', $text ) ) : $text;
}

/**
 * The main category: “primary” of Yoast SEO if there is one, otherwise the deepest of the product's categories.
 *
 * @param WC_Product $product Product.
 * @return WP_Term|null
 */
function uapf_primary_category( $product ) {
	$ids     = $product->get_category_ids( 'edit' );
	$primary = (int) get_post_meta( $product->get_id(), '_yoast_wpseo_primary_product_cat', true );
	if ( $primary && in_array( $primary, $ids, true ) ) {
		$term = get_term( $primary, 'product_cat' );
		return $term instanceof WP_Term ? $term : null;
	}

	$best  = null;
	$depth = -1;
	foreach ( $ids as $id ) {
		$term = get_term( $id, 'product_cat' );
		if ( ! $term instanceof WP_Term ) {
			continue;
		}
		$level = count( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
		if ( $level > $depth ) {
			$best  = $term;
			$depth = $level;
		}
	}

	return $best;
}

/**
 * Path of a category from the top: “Books > Fiction”.
 *
 * @param WP_Term $term Category.
 * @return string
 */
function uapf_category_path( $term ) {
	$names = array();
	foreach ( array_reverse( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) ) as $id ) {
		$ancestor = get_term( $id, 'product_cat' );
		if ( $ancestor instanceof WP_Term ) {
			$names[] = $ancestor->name;
		}
	}
	$names[] = $term->name;

	return uapf_clean_text( wp_specialchars_decode( implode( ' > ', $names ), ENT_QUOTES ) );
}

/**
 * Manufacturer: the brand of the product (WooCommerce Brands), otherwise the one from the settings.
 *
 * @param WC_Product $product Product.
 * @return string
 */
function uapf_vendor( $product ) {
	$vendor = '';
	if ( taxonomy_exists( 'product_brand' ) ) {
		$terms = get_the_terms( $product->get_id(), 'product_brand' );
		if ( $terms && ! is_wp_error( $terms ) ) {
			$vendor = $terms[0]->name;
		}
	}
	if ( '' === $vendor ) {
		$vendor = trim( (string) uapf_settings()['vendor'] );
	}

	/**
	 * Filters the manufacturer of a product in the feeds.
	 *
	 * @param string     $vendor  Name or ''.
	 * @param WC_Product $product Product.
	 */
	return uapf_clean_text( wp_specialchars_decode( (string) apply_filters( 'uapf_vendor', $vendor, $product ), ENT_QUOTES ) );
}

/**
 * GTIN / EAN / ISBN — the WooCommerce field “GTIN, UPC, EAN or ISBN” (a variation without one — the product's).
 *
 * @param WC_Product      $product Product or variation.
 * @param WC_Product|null $parent  Variable product of a variation.
 * @return string Digits only or '' (none or a wrong one).
 */
function uapf_gtin( $product, $parent = null ) {
	$gtin = method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id( 'edit' ) : '';
	if ( '' === $gtin && $parent && method_exists( $parent, 'get_global_unique_id' ) ) {
		$gtin = (string) $parent->get_global_unique_id( 'edit' );
	}

	return uapf_valid_gtin( $gtin );
}

/**
 * Check digit of a GTIN.
 *
 * @param string $digits Digits without the check digit.
 * @return int
 */
function uapf_gtin_check_digit( $digits ) {
	$sum = 0;
	foreach ( str_split( strrev( $digits ) ) as $i => $digit ) {
		$sum += (int) $digit * ( 0 === $i % 2 ? 3 : 1 );
	}

	return ( 10 - $sum % 10 ) % 10;
}

/**
 * A correct GTIN or nothing: Google disapproves a product with a wrong one, and takes it without any.
 * ISBN-10 becomes ISBN-13; codes for use inside a shop (GS1 prefixes 02, 04, 2) and coupons (98, 99) do not count.
 *
 * @param string $code Code as it was typed.
 * @return string Digits or ''.
 */
function uapf_valid_gtin( $code ) {
	$code = strtoupper( (string) preg_replace( '/[\s\-]/', '', (string) $code ) );

	if ( preg_match( '/^\d{9}[\dX]$/', $code ) ) {
		$sum = 0;
		foreach ( str_split( $code ) as $i => $digit ) {
			$sum += ( 'X' === $digit ? 10 : (int) $digit ) * ( 10 - $i );
		}
		$isbn = '978' . substr( $code, 0, 9 );

		return 0 === $sum % 11 ? $isbn . uapf_gtin_check_digit( $isbn ) : '';
	}

	if ( ! preg_match( '/^(?:\d{8}|\d{12,14})$/', $code ) || uapf_gtin_check_digit( substr( $code, 0, -1 ) ) !== (int) substr( $code, -1 ) ) {
		return '';
	}

	// An 8-digit code has prefixes of its own.
	return 8 !== strlen( $code ) && preg_match( '/^(?:02|04|2|98|99)/', substr( str_pad( $code, 14, '0', STR_PAD_LEFT ), 1 ) ) ? '' : $code;
}

/**
 * Search words (Prom): the tags of the product.
 *
 * @param WC_Product $product Product.
 * @return string[]
 */
function uapf_keywords( $product ) {
	$words = array();
	foreach ( $product->get_tag_ids( 'edit' ) as $id ) {
		$term = get_term( $id, 'product_tag' );
		if ( $term instanceof WP_Term ) {
			$words[] = wp_specialchars_decode( $term->name, ENT_QUOTES );
		}
	}

	/**
	 * Filters the search words of a product (Prom).
	 *
	 * @param string[]   $words   Words.
	 * @param WC_Product $product Product.
	 */
	return array_values( array_unique( array_filter( array_map( 'uapf_clean_text', (array) apply_filters( 'uapf_keywords', $words, $product ) ) ) ) );
}

/**
 * Attributes of a variation: “Size” — “M”.
 *
 * @param WC_Product_Variation $product Variation.
 * @param WC_Product           $parent  Its variable product.
 * @return array<string, array{name: string, value: string}> Attribute => characteristic.
 */
function uapf_options( $product, $parent ) {
	$options = array();
	foreach ( $product->get_variation_attributes( false ) as $name => $value ) {
		if ( '' === $value ) {
			continue;
		}
		$term             = taxonomy_exists( $name ) ? get_term_by( 'slug', $value, $name ) : false;
		$options[ $name ] = array(
			'name'  => wc_attribute_label( $name, $parent ),
			'value' => $term ? $term->name : $value,
		);
	}

	return $options;
}

/**
 * Characteristics as plain text, without empty ones.
 *
 * @param array $params Key => array( name, value (text or a list of texts) ).
 * @return array<string, array{name: string, value: string, values: string[]}>
 */
function uapf_clean_params( $params ) {
	$text  = static function ( $value ) {
		return uapf_clean_text( wp_specialchars_decode( (string) $value, ENT_QUOTES ) );
	};
	$clean = array();
	foreach ( $params as $key => $param ) {
		$name   = $text( $param['name'] ?? '' );
		$values = array_values( array_filter( array_map( $text, (array) ( $param['value'] ?? '' ) ), 'strlen' ) );
		if ( '' !== $name && $values ) {
			$clean[ $key ] = array(
				'name'   => $name,
				'value'  => implode( ', ', $values ),
				'values' => $values,
			);
		}
	}

	return $clean;
}

/**
 * Characteristics: the brand, the visible attributes of the product and the attributes of a variation.
 *
 * @param WC_Product      $product Product or variation.
 * @param WC_Product|null $parent  Variable product of a variation.
 * @return array<string, array{name: string, value: string, values: string[]}> Key (brand, pa_…, attribute name) => characteristic.
 */
function uapf_params( $product, $parent = null ) {
	$base   = $parent ? $parent : $product;
	$params = array();

	if ( taxonomy_exists( 'product_brand' ) ) {
		$terms = get_the_terms( $base->get_id(), 'product_brand' );
		if ( $terms && ! is_wp_error( $terms ) ) {
			$labels           = get_taxonomy_labels( get_taxonomy( 'product_brand' ) );
			$params['brand'] = array(
				'name'  => (string) $labels->singular_name,
				'value' => wp_list_pluck( $terms, 'name' ),
			);
		}
	}

	foreach ( $base->get_attributes() as $key => $attribute ) {
		if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->get_visible() || ( $parent && $attribute->get_variation() ) ) {
			continue;
		}
		$values = $attribute->is_taxonomy()
			? wc_get_product_terms( $base->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) )
			: $attribute->get_options();
		if ( $values ) {
			$params[ $key ] = array(
				'name'  => wc_attribute_label( $attribute->get_name(), $base ),
				'value' => $values,
			);
		}
	}

	if ( $parent ) {
		$params = array_merge( $params, uapf_options( $product, $parent ) );
	}

	/**
	 * Filters the characteristics of an offer (order = order in the feed). A niche module adds its own.
	 *
	 * @param array           $params  Key => array( 'name' => text, 'value' => text or a list of texts ).
	 * @param WC_Product      $product Product or variation.
	 * @param WC_Product|null $parent  Variable product of a variation.
	 */
	return uapf_clean_params( (array) apply_filters( 'uapf_params', $params, $product, $parent ) );
}

/**
 * Google product category: of the product's category, otherwise from the settings; a niche module gives its own.
 *
 * @param WC_Product   $product  Product.
 * @param WP_Term|null $category Main category.
 * @return string ID or path of the Google taxonomy or ''.
 */
function uapf_google_category( $product, $category ) {
	$value = '';
	for ( $term = $category; $term instanceof WP_Term && '' === $value; $term = $term->parent ? get_term( $term->parent, 'product_cat' ) : null ) {
		$value = trim( (string) get_term_meta( $term->term_id, UAPF_GOOGLE_CATEGORY, true ) );
	}
	if ( '' === $value ) {
		$value = trim( (string) uapf_settings()['google_category'] );
	}

	/**
	 * Filters the Google product category of a product (ID or path, https://support.google.com/merchants/answer/6324436).
	 *
	 * @param string       $value    Category or ''.
	 * @param WC_Product   $product  Product.
	 * @param WP_Term|null $category Main category.
	 */
	return uapf_clean_text( (string) apply_filters( 'uapf_google_category', $value, $product, $category ) );
}
