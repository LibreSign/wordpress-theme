<?php
/**
 * Product page display customizations.
 *
 * @package libresign
 */

defined( 'ABSPATH' ) || exit;

/**
 * Remove attributes used for variations from the "Additional information" tab.
 *
 * WooCommerce shows all attributes in that tab by default, even those that
 * already appear as variation selectors in the add-to-cart form.
 * Displaying them twice is redundant and confusing.
 */
add_filter( 'woocommerce_display_product_attributes', function ( array $attributes, $product ) {
	if ( ! method_exists( $product, 'get_variation_attributes' ) ) {
		return $attributes;
	}

	foreach ( array_keys( $product->get_variation_attributes() ) as $attribute_name ) {
		// wc_display_product_attributes() builds keys as 'attribute_' + sanitize_title_with_dashes( name ).
		unset( $attributes[ 'attribute_' . sanitize_title( $attribute_name ) ] );
	}

	return $attributes;
}, 10, 2 );

/**
 * Translate presentation strings only. Never alter stored product attributes,
 * variation keys, prices or the provisioning payload.
 */
function libresign_theme_product_label( $label ) {
	return match ( $label ) {
		'Term length' => __( 'Term length', 'libresign' ),
		'Available features' => __( 'Available features', 'libresign' ),
		'Storage' => __( 'Storage', 'libresign' ),
		'monthly', 'Monthly' => __( 'Monthly', 'libresign' ),
		'yearly', 'Yearly' => __( 'Yearly', 'libresign' ),
		'Forms' => __( 'Forms', 'libresign' ),
		'Calendar' => __( 'Calendar', 'libresign' ),
		'Task Manager' => __( 'Task Manager', 'libresign' ),
		'Document editor' => __( 'Document editor', 'libresign' ),
		'Video conference' => __( 'Video conference', 'libresign' ),
		'Suport/Consultancy', 'Support/Consultancy' => __( 'Support/Consultancy', 'libresign' ),
		'Custom domain' => __( 'Custom domain', 'libresign' ),
		'Custom logo' => __( 'Custom logo', 'libresign' ),
		'Custom colors' => __( 'Custom colors', 'libresign' ),
		'Sign up now' => __( 'Sign up now', 'libresign' ),
		'Basic' => __( 'Basic', 'libresign' ),
		'Professional' => __( 'Professional', 'libresign' ),
		'Enterprise' => __( 'Enterprise', 'libresign' ),
		'Discount' => __( 'Discount', 'libresign' ),
		default => $label,
	};
}

add_filter( 'woocommerce_attribute_label', 'libresign_theme_product_label' );

add_filter( 'woocommerce_variation_option_name', function ( $label, $term = null, $attribute = '' ) {
	if ( 'term-length' === sanitize_title( (string) $attribute ) ) {
		return libresign_theme_product_label( $label );
	}

	return $label;
}, 10, 3 );

add_filter( 'woocommerce_attribute', function ( $html, $attribute, $values ) {
	if ( 'available-features' !== sanitize_title( $attribute->get_name() ) || $attribute->is_taxonomy() ) {
		return $html;
	}

	return wpautop( wptexturize( implode( ', ', array_map( static fn ( $value ) => esc_html( libresign_theme_product_label( $value ) ), $attribute->get_options() ) ) ) );
}, 10, 3 );

add_filter( 'woocommerce_product_single_add_to_cart_text', 'libresign_theme_product_label', 100 );
add_filter( 'woocommerce_product_add_to_cart_text', 'libresign_theme_product_label', 100 );
add_filter( 'woocommerce_order_button_text', 'libresign_theme_product_label', 100 );

/** Translate the heading in restored database-backed product templates. */
add_filter( 'render_block_core/heading', function ( $html ) {
	if ( ! is_singular( 'product' ) || 'Related products' !== trim( wp_strip_all_tags( $html ) ) ) {
		return $html;
	}

	$processor = new WP_HTML_Tag_Processor( $html );
	if ( $processor->next_tag() && $processor->next_token() ) {
		$processor->set_modifiable_text( __( 'Related products', 'libresign' ) );
	}

	return $processor->get_updated_html();
} );

/**
 * The swatches plugin builds its own labels from stored values after the
 * WooCommerce dropdown filter. Localize labels, never data-slug.
 */
add_filter( 'woocommerce_dropdown_variation_attribute_options_html', function ( $html, $args ) {
	if ( 'term-length' !== sanitize_title( $args['attribute'] ?? '' ) ) {
		return $html;
	}

	$processor = new WP_HTML_Tag_Processor( $html );
	while ( $processor->next_tag( array( 'class_name' => 'cfvsw-label-option' ) ) ) {
		$slug = $processor->get_attribute( 'data-slug' );
		if ( ! in_array( $slug, array( 'monthly', 'yearly' ), true ) ) {
			continue;
		}

		$label = libresign_theme_product_label( $slug );
		$processor->set_attribute( 'data-title', $label );
		if ( $processor->next_tag( array( 'class_name' => 'cfvsw-swatch-inner' ) ) && $processor->next_token() ) {
			$processor->set_modifiable_text( $label );
		}
	}

	return $processor->get_updated_html();
}, 1000, 2 );

/**
 * Supply translations for customer-facing strings absent from upstream packs.
 * Keep existing upstream translations, and do not intercept other domains.
 */
add_filter( 'gettext', function ( $translated, $text, $domain ) {
	if ( $translated !== $text || ! in_array( $domain, array( 'woocommerce', 'woocommerce-subscriptions', 'variation-swatches-woo' ), true ) ) {
		return $translated;
	}

	return match ( $text ) {
		'Sale' => __( 'Sale', 'libresign' ),
		'Sale!' => __( 'Sale!', 'libresign' ),
		/* translators: Sale badge text. */
		'Product on sale: %s' => __( 'Product on sale: %s', 'libresign' ),
		'Product on sale' => __( 'Product on sale', 'libresign' ),
		'Choose an option' => __( 'Choose an option', 'libresign' ),
		'Clear' => __( 'Clear', 'libresign' ),
		/* translators: Product name. */
		'%s quantity' => __( '%s quantity', 'libresign' ),
		'Quantity' => __( 'Quantity', 'libresign' ),
		'Product quantity' => __( 'Product quantity', 'libresign' ),
		'Additional information' => __( 'Additional information', 'libresign' ),
		/* translators: Number of reviews. */
		'Reviews (%d)' => __( 'Reviews (%d)', 'libresign' ),
		'Reviews' => __( 'Reviews', 'libresign' ),
		'There are no reviews yet.' => __( 'There are no reviews yet.', 'libresign' ),
		/* translators: Product name. */
		'Be the first to review &ldquo;%s&rdquo;' => __( 'Be the first to review &ldquo;%s&rdquo;', 'libresign' ),
		'Your rating' => __( 'Your rating', 'libresign' ),
		'Rate&hellip;' => __( 'Rate&hellip;', 'libresign' ),
		'Perfect' => __( 'Perfect', 'libresign' ),
		'Good' => __( 'Good', 'libresign' ),
		'Average' => __( 'Average', 'libresign' ),
		'Not that bad' => __( 'Not that bad', 'libresign' ),
		'Very poor' => __( 'Very poor', 'libresign' ),
		'Your review' => __( 'Your review', 'libresign' ),
		'Name' => __( 'Name', 'libresign' ),
		'Email' => __( 'Email', 'libresign' ),
		'You may also like&hellip;' => __( 'You may also like&hellip;', 'libresign' ),
		'From:' => __( 'From:', 'libresign' ),
		'Select options' => __( 'Select options', 'libresign' ),
		'This product has multiple variants. The options may be chosen on the product page' => __( 'This product has multiple variants. The options may be chosen on the product page', 'libresign' ),
		'Login' => __( 'Login', 'libresign' ),
		'Username or email address' => __( 'Username or email address', 'libresign' ),
		'Required' => __( 'Required', 'libresign' ),
		'Password' => __( 'Password', 'libresign' ),
		'Remember me' => __( 'Remember me', 'libresign' ),
		'Log in' => __( 'Log in', 'libresign' ),
		'Lost your password?' => __( 'Lost your password?', 'libresign' ),
		'Username' => __( 'Username', 'libresign' ),
		'Email address' => __( 'Email address', 'libresign' ),
		'Register' => __( 'Register', 'libresign' ),
		'A link to set a new password will be sent to your email address.' => __( 'A link to set a new password will be sent to your email address.', 'libresign' ),
		'Store' => __( 'Store', 'libresign' ),
		'Cart' => __( 'Cart', 'libresign' ),
		'Checkout' => __( 'Checkout', 'libresign' ),
		'Home' => __( 'Home', 'libresign' ),
		'Default sorting' => __( 'Default sorting', 'libresign' ),
		'Sort by popularity' => __( 'Sort by popularity', 'libresign' ),
		'Sort by average rating' => __( 'Sort by average rating', 'libresign' ),
		'Sort by latest' => __( 'Sort by latest', 'libresign' ),
		'Sort by price: low to high' => __( 'Sort by price: low to high', 'libresign' ),
		'Sort by price: high to low' => __( 'Sort by price: high to low', 'libresign' ),
		default => $translated,
	};
}, 10, 3 );

add_filter( 'woocommerce_subscription_periods', function ( $periods, $number ) {
	if ( 1 !== (int) $number ) {
		return $periods;
	}

	foreach ( array( 'day' => __( 'day', 'libresign' ), 'week' => __( 'week', 'libresign' ), 'month' => __( 'month', 'libresign' ), 'year' => __( 'year', 'libresign' ) ) as $key => $translation ) {
		if ( isset( $periods[ $key ] ) && $key === $periods[ $key ] ) {
			$periods[ $key ] = $translation;
		}
	}

	return $periods;
}, 10, 2 );

/**
 * Resolve shared catalog product URLs without duplicating products or
 * changing their stored permalinks.
 */
function libresign_theme_shared_product_link( string $url, WP_Post $post, string $language ): string {
	if ( 'product' !== $post->post_type || 'publish' !== $post->post_status || '' === $language || ! function_exists( 'pll_is_translated_post_type' ) || pll_is_translated_post_type( 'product' ) ) {
		return $url;
	}

	$root = libresign_theme_language_root( $language );

	return '' === $root ? $url : \LibreSign\WordPressTheme\SiteFragment::shared_product_url( $root, $post->post_name );
}

add_filter( 'post_type_link', function ( $url, $post ) {
	// Keep canonical API/admin permalinks and the default language unchanged.
	if ( 'product' !== $post->post_type || is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! function_exists( 'pll_current_language' ) || ! function_exists( 'pll_default_language' ) ) {
		return $url;
	}

	$language = (string) pll_current_language( 'slug' );

	return $language === (string) pll_default_language() ? $url : libresign_theme_shared_product_link( $url, $post, $language );
}, 100, 2 );

/**
 * Export the actual localized URLs for public shared products. External
 * storefronts can choose a language without guessing Polylang rewrite rules.
 */
function libresign_theme_product_localized_links( array $object ): object {
	$post = get_post( (int) ( $object['id'] ?? 0 ) );
	if ( ! $post instanceof WP_Post || 'product' !== $post->post_type || 'publish' !== $post->post_status || ! function_exists( 'pll_languages_list' ) || ! function_exists( 'pll_is_translated_post_type' ) || pll_is_translated_post_type( 'product' ) ) {
		return (object) array();
	}

	$links = array();
	foreach ( pll_languages_list( array( 'fields' => 'slug' ) ) as $language ) {
		$url = libresign_theme_shared_product_link( '', $post, (string) $language );
		if ( '' !== $url ) {
			$links[ $language ] = $url;
		}
	}

	return (object) $links;
}

add_action( 'rest_api_init', function () {
	register_rest_field( 'product', 'localized_links', array(
		'get_callback' => 'libresign_theme_product_localized_links',
		'schema'       => array( 'type' => 'object', 'additionalProperties' => array( 'type' => 'string', 'format' => 'uri' ), 'readonly' => true ),
	) );
} );

/**
 * Translate only presentation on storefront pages. Product and order names,
 * slugs, variation descriptions and prices in storage remain unchanged.
 */
function libresign_theme_is_storefront_display(): bool {
	return ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! wp_doing_cron()
		&& function_exists( 'is_shop' ) && ( is_shop() || is_singular( 'product' ) );
}

add_filter( 'the_title', function ( $title, $id ) {
	if ( ! libresign_theme_is_storefront_display() ) {
		return $title;
	}

	if ( (int) $id === wc_get_page_id( 'shop' ) && 'Store' === $title ) {
		return __( 'Store', 'libresign' );
	}

	return 'product' === get_post_type( $id ) ? libresign_theme_product_label( $title ) : $title;
}, 10, 2 );

add_filter( 'woocommerce_product_get_name', function ( $name ) {
	return libresign_theme_is_storefront_display() ? libresign_theme_product_label( $name ) : $name;
} );

/** Localize the labels in the variation descriptions returned to the browser. */
function libresign_theme_translate_variation_description( $data ) {
	if ( isset( $data['variation_description'] ) && is_string( $data['variation_description'] ) ) {
		$data['variation_description'] = strtr(
			$data['variation_description'],
			array(
				'<b>Discount</b>' => '<b>' . esc_html( libresign_theme_product_label( 'Discount' ) ) . '</b>',
				'<b>Yearly</b>' => '<b>' . esc_html( libresign_theme_product_label( 'Yearly' ) ) . '</b>',
			)
		);
	}

	return $data;
}
add_filter( 'woocommerce_available_variation', 'libresign_theme_translate_variation_description' );
