<?php
/**
 * Checkout policy terms: require the consent and link the policy.
 *
 * @package libresign
 */

defined( 'ABSPATH' ) || exit;

/**
 * Require the policy consent on the checkout.
 */
function libresign_theme_register_policy_consent_field() {
	if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
		return;
	}

	woocommerce_register_additional_checkout_field(
		array(
			'id'            => 'libresign/policy-consent',
			'label'         => __( 'I agree to the terms and privacy policy before placing the order.', 'libresign' ),
			'location'      => 'order',
			'type'          => 'checkbox',
			'required'      => true,
			'error_message' => __( 'You must agree to the policies before completing the purchase.', 'libresign' ),
		)
	);
}
add_action( 'woocommerce_init', 'libresign_theme_register_policy_consent_field' );

/**
 * Refuse an order placed through the classic checkout without the policy consent.
 */
function libresign_theme_validate_checkout_policy_consent( $data, $errors ) {
	if ( empty( $data['terms'] ) ) {
		$errors->add(
			'libresign_policy_consent',
			__( 'You must agree to the policies before completing the purchase.', 'libresign' )
		);
	}
}
add_action( 'woocommerce_after_checkout_validation', 'libresign_theme_validate_checkout_policy_consent', 10, 2 );

/**
 * Link the checkout terms text to the policy.
 *
 * WooCommerce 11.4 moved the terms to the Actions block of new checkouts,
 * existing checkouts keep the Terms block.
 */
function libresign_theme_link_checkout_terms_to_policy( $block_content, $block ) {
	$text = sprintf(
		/* translators: %s: policy page link */
		__( 'Read the %s.', 'libresign' ),
		sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( libresign_theme_get_policy_url() ),
			esc_html__( 'terms and privacy policy', 'libresign' )
		)
	);

	$processor = new WP_HTML_Tag_Processor( (string) $block_content );

	if (
		$processor->next_tag(
			array(
				'tag_name'   => 'div',
				'class_name' => 'wp-block-' . str_replace( '/', '-', $block['blockName'] ),
			)
		)
	) {
		$processor->set_attribute( 'woocommerce/checkout-actions-block' === $block['blockName'] ? 'data-terms-text' : 'data-text', $text );
	}

	return $processor->get_updated_html();
}
add_filter( 'render_block_woocommerce/checkout-terms-block', 'libresign_theme_link_checkout_terms_to_policy', 10, 2 );
add_filter( 'render_block_woocommerce/checkout-actions-block', 'libresign_theme_link_checkout_terms_to_policy', 10, 2 );
