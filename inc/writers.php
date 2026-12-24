<?php
/**
 * Writing the feeds (XMLWriter): the head of a file and its offers one by one.
 *
 * - Rozetka — YML (yml_catalog), https://sellerhelp.rozetka.com.ua/p185-pricelist-requirements.html: name / name_ua and
 *   description / description_ua in the language of the store, price + price_old, stock_quantity, vendor (required),
 *   article, up to 15 photos, param (several values — “<br>”); pre-orders are not given.
 * - Prom — YML, https://support.prom.ua/hc/uk/articles/360004963538: available “true” — in stock, “false” — not in
 *   stock (also a pre-order and a backorder); price + oldprice, quantity_in_stock (only when stock is counted), up to
 *   10 photos, keywords / keywords_ua, up to 100 param (several values — “|”).
 * - Google Merchant Center — RSS 2.0 with g: attributes, https://support.google.com/merchants/answer/7052112: price +
 *   sale_price (and its dates), availability (in_stock, out_of_stock, backorder, preorder + availability_date), gtin or
 *   identifier_exists “no”, google_product_category, product_type, variant_option, product_detail; up to 10 extra photos.
 *
 * @package ua-product-feeds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Data of an offer for one feed.
 *
 * @param string $id    Feed ID.
 * @param array  $offer Offer data.
 * @return array
 */
function uapf_feed_offer( $id, $offer ) {
	/**
	 * Filters the data of an offer for one feed only (a price for a marketplace, another name).
	 *
	 * @param array  $offer Offer data (see uapf_offer()).
	 * @param string $id    Feed ID.
	 */
	return (array) apply_filters( 'uapf_feed_offer', $offer, $id );
}

/**
 * Why an offer is left out of one feed ('' — it goes in).
 *
 * @param string $id    Feed ID.
 * @param array  $offer Offer data.
 * @return string
 */
function uapf_feed_skip_reason( $id, $offer ) {
	$status = $offer['availability']['status'];
	$reason = '';

	if ( 'rozetka' === $id && 'preorder' === $status ) {
		$reason = __( 'Pre-order — Rozetka gets it when the product is on sale', 'ua-product-feeds' );
	} elseif ( 'rozetka' === $id && '' === $offer['vendor'] ) {
		$reason = __( 'No brand: Rozetka needs a manufacturer (Settings → Manufacturer)', 'ua-product-feeds' );
	} elseif ( 'google' === $id && 'preorder' === $status && '' === $offer['availability']['date'] ) {
		$reason = __( 'Pre-order without a date — Google needs the date the product is on sale', 'ua-product-feeds' );
	}

	/**
	 * Filters why an offer is left out of one feed.
	 *
	 * @param string $reason Reason for people or ''.
	 * @param string $id     Feed ID.
	 * @param array  $offer  Offer data.
	 */
	return (string) apply_filters( 'uapf_feed_skip_reason', $reason, $id, $offer );
}

/**
 * Beginning of a feed: up to the first offer.
 *
 * @param string    $id         Feed ID.
 * @param WP_Term[] $categories Categories with products.
 * @return string
 */
function uapf_head_xml( $id, $categories ) {
	$x = new XMLWriter();
	$x->openMemory();
	$x->setIndent( true );
	$x->setIndentString( "\t" );
	$x->startDocument( '1.0', 'UTF-8' );
	call_user_func( uapf_registry()[ $id ]['head'], $x, $categories );
	// Closes the tag of the last element that is open.
	$x->writeRaw( "\n" );

	return rtrim( $x->outputMemory() ) . "\n";
}

/**
 * XML of one offer.
 *
 * @param string $id     Feed ID.
 * @param array  $offer  Offer data.
 * @param string $indent Indent.
 * @return string
 */
function uapf_offer_xml( $id, $offer, $indent = '  ' ) {
	$x = new XMLWriter();
	$x->openMemory();
	$x->setIndent( true );
	$x->setIndentString( $indent );
	// Without a declared encoding libxml writes Cyrillic letters in attributes as codes; the declaration itself is dropped.
	$x->startDocument( '1.0', 'UTF-8' );
	call_user_func( uapf_registry()[ $id ]['offer'], $x, $offer );

	return trim( (string) preg_replace( '/^<\?xml[^>]*\?>/', '', $x->outputMemory() ) );
}

/**
 * Head of a YML feed: the shop and its categories.
 *
 * @param XMLWriter $x          Writer.
 * @param WP_Term[] $categories Categories with products.
 */
function uapf_write_yml_head( $x, $categories ) {
	$x->startElement( 'yml_catalog' );
	$x->writeAttribute( 'date', wp_date( 'Y-m-d H:i' ) );
	$x->startElement( 'shop' );
	$x->writeElement( 'name', mb_substr( uapf_shop_name(), 0, 255 ) );
	$x->writeElement( 'company', mb_substr( uapf_company(), 0, 255 ) );
	$x->writeElement( 'url', home_url( '/' ) );

	$x->startElement( 'currencies' );
	$x->startElement( 'currency' );
	$x->writeAttribute( 'id', get_woocommerce_currency() );
	$x->writeAttribute( 'rate', '1' );
	$x->endElement();
	$x->endElement();

	$x->startElement( 'categories' );
	foreach ( $categories as $term ) {
		$x->startElement( 'category' );
		$x->writeAttribute( 'id', (string) $term->term_id );
		if ( $term->parent ) {
			$x->writeAttribute( 'parentId', (string) $term->parent );
		}
		$x->text( uapf_clean_text( wp_specialchars_decode( $term->name, ENT_QUOTES ) ) );
		$x->endElement();
	}
	$x->endElement();

	$x->startElement( 'offers' );
}

/**
 * Head of the Google feed: the channel.
 *
 * @param XMLWriter $x Writer.
 */
function uapf_write_google_head( $x ) {
	$x->startElement( 'rss' );
	$x->writeAttribute( 'version', '2.0' );
	$x->writeAttribute( 'xmlns:g', 'http://base.google.com/ns/1.0' );
	$x->startElement( 'channel' );
	$x->writeElement( 'title', uapf_shop_name() );
	$x->writeElement( 'link', home_url( '/' ) );
	$x->writeElement( 'description', uapf_clean_text( wp_specialchars_decode( (string) get_bloginfo( 'description' ), ENT_QUOTES ) ) );
}

/**
 * Price for a feed: “350” or “349.50”.
 *
 * @param string|float $price Price.
 * @return string
 */
function uapf_price( $price ) {
	$price = round( (float) $price, 2 );

	return floor( $price ) === $price ? (string) (int) $price : number_format( $price, 2, '.', '' );
}

/**
 * CDATA that survives “]]>” inside the text.
 *
 * @param XMLWriter $x    Writer.
 * @param string    $name Element.
 * @param string    $html Text.
 */
function uapf_write_cdata( $x, $name, $html ) {
	$x->startElement( $name );
	$x->writeCdata( str_replace( ']]>', ']]]]><![CDATA[>', $html ) );
	$x->endElement();
}

/**
 * Name and description of a YML offer — both without a language and “_ua” (there is one version of the text).
 *
 * @param XMLWriter $x     Writer.
 * @param array     $offer Offer data.
 */
function uapf_write_yml_texts( $x, $offer ) {
	$name = $offer['name'];
	// The description is required: a product without one gets its name.
	$description = '' !== $offer['description'] ? $offer['description'] : '<p>' . esc_html( $name ) . '</p>';

	$x->writeElement( 'name', $name );
	$x->writeElement( 'name_ua', $name );
	uapf_write_cdata( $x, 'description', $description );
	uapf_write_cdata( $x, 'description_ua', $description );
}

/**
 * Rozetka offer.
 *
 * @param XMLWriter $x     Writer.
 * @param array     $offer Offer data.
 */
function uapf_write_rozetka_offer( $x, $offer ) {
	$in_stock = 'in_stock' === $offer['availability']['status'];

	$x->startElement( 'offer' );
	$x->writeAttribute( 'id', $offer['id'] );
	$x->writeAttribute( 'available', $in_stock ? 'true' : 'false' );
	if ( '' !== $offer['group_id'] ) {
		$x->writeAttribute( 'group_id', $offer['group_id'] );
	}

	// A longer address (Cyrillic letters take six characters each) is not allowed, and it is optional.
	if ( strlen( $offer['url'] ) <= 500 ) {
		$x->writeElement( 'url', $offer['url'] );
	}
	$x->writeElement( 'price', uapf_price( $offer['price'] ) );
	if ( (float) $offer['regular_price'] > (float) $offer['price'] ) {
		$x->writeElement( 'price_old', uapf_price( $offer['regular_price'] ) );
	}
	$x->writeElement( 'currencyId', $offer['currency'] );
	if ( $offer['category'] ) {
		$x->writeElement( 'categoryId', (string) $offer['category'] );
	}
	foreach ( array_slice( $offer['images'], 0, 15 ) as $url ) {
		$x->writeElement( 'picture', $url );
	}
	$x->writeElement( 'vendor', $offer['vendor'] );
	if ( '' !== $offer['sku'] ) {
		$x->writeElement( 'article', $offer['sku'] );
	}
	$x->writeElement( 'stock_quantity', (string) ( $in_stock ? $offer['quantity'] : 0 ) );

	$offer['name'] = mb_substr( $offer['name'], 0, 255 );
	uapf_write_yml_texts( $x, $offer );

	foreach ( $offer['params'] as $param ) {
		$x->startElement( 'param' );
		$x->writeAttribute( 'name', $param['name'] );
		if ( count( $param['values'] ) > 1 ) {
			$x->writeCdata( str_replace( ']]>', '', uapf_join( $param['values'], '<br>', 500 ) ) );
		} else {
			$x->text( mb_substr( $param['value'], 0, 500 ) );
		}
		$x->endElement();
	}

	$x->endElement();
}

/**
 * Prom offer.
 *
 * @param XMLWriter $x     Writer.
 * @param array     $offer Offer data.
 */
function uapf_write_prom_offer( $x, $offer ) {
	$status = $offer['availability']['status'];

	$x->startElement( 'offer' );
	$x->writeAttribute( 'id', $offer['id'] );
	// Prom has only “in stock” and “not in stock” here, no “to order”; without the attribute it warns about the offer.
	$x->writeAttribute( 'available', 'in_stock' === $status ? 'true' : 'false' );
	if ( '' !== $offer['group_id'] ) {
		$x->writeAttribute( 'group_id', $offer['group_id'] );
	}

	$x->writeElement( 'url', $offer['url'] );
	$x->writeElement( 'price', uapf_price( $offer['price'] ) );
	// Prom takes oldprice as the price of a product that is not in stock — so only for one that is.
	if ( 'in_stock' === $status && (float) $offer['regular_price'] > (float) $offer['price'] ) {
		$x->writeElement( 'oldprice', uapf_price( $offer['regular_price'] ) );
	}
	$x->writeElement( 'currencyId', $offer['currency'] );
	if ( $offer['category'] ) {
		$x->writeElement( 'categoryId', (string) $offer['category'] );
	}
	foreach ( array_slice( $offer['images'], 0, 10 ) as $url ) {
		$x->writeElement( 'picture', $url );
	}
	if ( '' !== $offer['vendor'] ) {
		$x->writeElement( 'vendor', $offer['vendor'] );
	}
	if ( '' !== $offer['sku'] ) {
		$x->writeElement( 'vendorCode', mb_substr( $offer['sku'], 0, 25 ) );
	}
	if ( $offer['managed'] ) {
		$x->writeElement( 'quantity_in_stock', (string) $offer['quantity'] );
	}

	uapf_write_yml_texts( $x, $offer );
	if ( $offer['keywords'] ) {
		$words = uapf_join( $offer['keywords'], ', ', 1024 );
		$x->writeElement( 'keywords', $words );
		$x->writeElement( 'keywords_ua', $words );
	}

	foreach ( array_slice( $offer['params'], 0, 100 ) as $param ) {
		$x->startElement( 'param' );
		$x->writeAttribute( 'name', $param['name'] );
		$x->text( uapf_join( $param['values'], '|', 255 ) );
		$x->endElement();
	}

	$x->endElement();
}

/**
 * Join values, as many whole ones as fit.
 *
 * @param string[] $values    Values.
 * @param string   $separator Separator.
 * @param int      $max       Longest length.
 * @return string
 */
function uapf_join( $values, $separator, $max ) {
	$text = mb_substr( (string) array_shift( $values ), 0, $max );
	foreach ( $values as $value ) {
		if ( mb_strlen( $text . $separator . $value ) > $max ) {
			break;
		}
		$text .= $separator . $value;
	}

	return $text;
}

/**
 * Google Merchant Center item.
 *
 * @param XMLWriter $x     Writer.
 * @param array     $offer Offer data.
 */
function uapf_write_google_item( $x, $offer ) {
	$status   = $offer['availability']['status'];
	$currency = ' ' . $offer['currency'];
	$price    = (float) $offer['price'];
	$regular  = max( (float) $offer['regular_price'], $price );

	$x->startElement( 'item' );
	$x->writeElement( 'g:id', $offer['id'] );
	$x->writeElement( 'g:title', mb_substr( $offer['name'], 0, 150 ) );
	// The description is required: a product without one gets its name.
	$x->writeElement( 'g:description', '' !== $offer['description'] ? uapf_plain_text( $offer['description'] ) : $offer['name'] );
	$x->writeElement( 'g:link', $offer['url'] );
	$x->writeElement( 'g:image_link', $offer['images'][0] );
	foreach ( array_slice( $offer['images'], 1, 10 ) as $url ) {
		$x->writeElement( 'g:additional_image_link', $url );
	}

	$x->writeElement( 'g:availability', $status );
	$date = $offer['availability']['date'];
	if ( '' !== $date && in_array( $status, array( 'preorder', 'backorder' ), true ) ) {
		$day = date_create_immutable( $date . ' 00:00:00', wp_timezone() );
		if ( $day ) {
			$x->writeElement( 'g:availability_date', $day->format( 'Y-m-d\TH:iO' ) );
		}
	}

	$x->writeElement( 'g:price', number_format( $regular, 2, '.', '' ) . $currency );
	if ( $regular > $price ) {
		$x->writeElement( 'g:sale_price', number_format( $price, 2, '.', '' ) . $currency );
		// Without the dates the sale price always applies — so it is when the sale has no end.
		if ( $offer['sale_to'] ) {
			$from = $offer['sale_from'] ? $offer['sale_from'] : time();
			$x->writeElement( 'g:sale_price_effective_date', wp_date( 'Y-m-d\TH:iO', $from ) . '/' . wp_date( 'Y-m-d\TH:iO', $offer['sale_to'] ) );
		}
	}

	if ( '' !== $offer['vendor'] ) {
		$x->writeElement( 'g:brand', mb_substr( $offer['vendor'], 0, 70 ) );
	}
	if ( '' !== $offer['gtin'] ) {
		$x->writeElement( 'g:gtin', $offer['gtin'] );
	} else {
		// No code (GTIN / ISBN) — Google is told so, otherwise it waits for one. The SKU of the store is not an MPN.
		$x->writeElement( 'g:identifier_exists', 'no' );
	}
	$x->writeElement( 'g:condition', 'new' );
	if ( '' !== $offer['google_category'] ) {
		$x->writeElement( 'g:google_product_category', $offer['google_category'] );
	}
	if ( '' !== $offer['category_path'] ) {
		$x->writeElement( 'g:product_type', mb_substr( $offer['category_path'], 0, 750 ) );
	}

	if ( '' !== $offer['group_id'] ) {
		$x->writeElement( 'g:item_group_id', $offer['group_id'] );
		$x->writeElement( 'g:item_group_title', mb_substr( $offer['group_name'], 0, 150 ) );
		foreach ( array_slice( $offer['options'], 0, 30 ) as $option ) {
			$x->startElement( 'g:variant_option' );
			$x->writeElement( 'g:name', mb_substr( $option['name'], 0, 250 ) );
			$x->writeElement( 'g:value', mb_substr( $option['value'], 0, 250 ) );
			$x->endElement();
		}
	}

	// The brand has an attribute of its own (g:brand).
	foreach ( array_slice( array_diff_key( $offer['params'], array( 'brand' => 1 ) ), 0, 100 ) as $param ) {
		$x->startElement( 'g:product_detail' );
		$x->writeElement( 'g:attribute_name', mb_substr( $param['name'], 0, 140 ) );
		$x->writeElement( 'g:attribute_value', mb_substr( $param['value'], 0, 1000 ) );
		$x->endElement();
	}

	$x->endElement();
}
