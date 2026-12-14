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
