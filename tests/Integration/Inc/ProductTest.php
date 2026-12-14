<?php

namespace LibreSign\WordPressTheme\Tests\Integration\Inc;

use LibreSign\WordPressTheme\Tests\Support\StoreFactory;
use WP_UnitTestCase;

final class ProductTest extends WP_UnitTestCase {

	private function additional_information( $product ) {
		ob_start();
		wc_display_product_attributes( $product );

		return (string) ob_get_clean();
	}

	public function test_hides_the_attributes_already_offered_as_variations() {
		$information = $this->additional_information( ( new StoreFactory() )->plan_with_seats() );

		$this->assertStringContainsString( 'Support', $information );
		$this->assertStringNotContainsString( 'Seats', $information );
	}

	public function test_keeps_the_attributes_of_a_product_without_variations() {
		$attributes = array( 'attribute_seats' => array( 'label' => 'Seats' ) );

		$this->assertSame(
			$attributes,
			apply_filters( 'woocommerce_display_product_attributes', $attributes, ( new StoreFactory() )->plan() )
		);
	}
	public function test_translates_product_labels_without_changing_variation_values() {
		$translations = array(
			'Monthly' => 'Mensal',
			'Available features' => 'Recursos disponíveis',
			'Forms' => 'Formulários',
			'Sign up now' => 'Contratar agora',
			'Related products' => 'Produtos relacionados',
		);
		$translate = static function ( $translated, $original, $domain ) use ( $translations ) {
			return 'libresign' === $domain ? ( $translations[ $original ] ?? $translated ) : $translated;
		};
		add_filter( 'gettext', $translate, 10, 3 );
		try {
			$this->assertSame( 'Mensal', apply_filters( 'woocommerce_variation_option_name', 'monthly', null, 'Term length' ) );
			$this->assertSame( 'monthly', apply_filters( 'woocommerce_variation_option_name', 'monthly', null, 'other' ) );
			$this->assertSame( 'Recursos disponíveis', wc_attribute_label( 'Available features' ) );
			$this->assertSame( 'Contratar agora', apply_filters( 'woocommerce_product_single_add_to_cart_text', 'Sign up now', ( new StoreFactory() )->plan() ) );

			foreach ( array( 'Term length', 'Storage', 'Yearly', 'Calendar', 'Task Manager', 'Document editor', 'Video conference', 'Support/Consultancy', 'Custom domain', 'Custom logo', 'Custom colors' ) as $label ) {
				$this->assertSame( $label, libresign_theme_product_label( $label ) );
			}
			$this->assertSame( 'Support/Consultancy', libresign_theme_product_label( 'Suport/Consultancy' ) );
			$this->assertSame( 'Yearly', libresign_theme_product_label( 'yearly' ) );
			$this->assertSame( 'monthly', apply_filters( 'woocommerce_variation_option_name', 'monthly' ) );
			$this->assertSame( 'Other', libresign_theme_product_label( 'Other' ) );
			$attribute = new \WC_Product_Attribute();
			$attribute->set_name( 'Available features' );
			$attribute->set_options( array( 'Forms', 'LibreSign' ) );
			$attribute->set_visible( true );
			$this->assertStringContainsString( 'Formulários, LibreSign', apply_filters( 'woocommerce_attribute', '<p>Forms, LibreSign</p>', $attribute, array() ) );
			$this->assertSame( array( 'Forms', 'LibreSign' ), $attribute->get_options() );
			$attribute->set_name( 'Other' );
			$this->assertSame( '<p>Forms</p>', apply_filters( 'woocommerce_attribute', '<p>Forms</p>', $attribute, array() ) );
			$product = ( new StoreFactory() )->plan();
			$this->go_to( get_permalink( $product->get_id() ) );
			$this->assertStringContainsString( 'Produtos relacionados', apply_filters( 'render_block_core/heading', '<h2>Related products</h2>' ) );
			$this->assertSame( '<h2>Other</h2>', apply_filters( 'render_block_core/heading', '<h2>Other</h2>' ) );
		} finally {
			remove_filter( 'gettext', $translate, 10 );
		}
	}

	public function test_localizes_swatch_markup_without_altering_variation_slug() {
		$translate = static fn ( $translated, $original, $domain ) => 'libresign' === $domain && 'Monthly' === $original ? 'Mensal' : $translated;
		add_filter( 'gettext', $translate, 10, 3 );
		try {
			$markup = '<div class="cfvsw-label-option" data-slug="monthly" data-title="Monthly"><div class="cfvsw-swatch-inner">Monthly</div></div>';
			$actual = apply_filters( 'woocommerce_dropdown_variation_attribute_options_html', $markup, array( 'attribute' => 'term-length' ) );
			$this->assertStringContainsString( 'data-slug="monthly"', $actual );
			$this->assertStringContainsString( 'data-title="Mensal"', $actual );
			$this->assertStringContainsString( '>Mensal</div>', $actual );
			$this->assertSame( $markup, apply_filters( 'woocommerce_dropdown_variation_attribute_options_html', $markup, array( 'attribute' => 'other' ) ) );
			$this->assertSame( 'Mensal', __( 'Monthly', 'libresign' ) );
			$unrelated = '<div class="cfvsw-label-option" data-slug="other" data-title="Other"><div class="cfvsw-swatch-inner">Other</div></div>';
			$this->assertSame( $unrelated, apply_filters( 'woocommerce_dropdown_variation_attribute_options_html', $unrelated, array( 'attribute' => 'term-length' ) ) );
		} finally {
			remove_filter( 'gettext', $translate, 10 );
		}
	}

	public function test_falls_back_only_when_the_upstream_translation_is_missing() {
		$strings = array(
			'Sale',
			'Sale!',
			'Product on sale: %s',
			'Product on sale',
			'Choose an option',
			'Clear',
			'%s quantity',
			'Quantity',
			'Product quantity',
			'Additional information',
			'Reviews (%d)',
			'Reviews',
			'There are no reviews yet.',
			'Be the first to review &ldquo;%s&rdquo;',
			'Your rating',
			'Rate&hellip;',
			'Perfect',
			'Good',
			'Average',
			'Not that bad',
			'Very poor',
			'Your review',
			'Name',
			'Email',
			'You may also like&hellip;',
			'From:',
			'Select options',
			'This product has multiple variants. The options may be chosen on the product page',
			'Login',
			'Username or email address',
			'Required',
			'Password',
			'Remember me',
			'Log in',
			'Lost your password?',
			'Username',
			'Email address',
			'Register',
			'A link to set a new password will be sent to your email address.',
			'Store',
			'Cart',
			'Checkout',
			'Home',
			'Default sorting',
			'Sort by popularity',
			'Sort by average rating',
			'Sort by latest',
			'Sort by price: low to high',
			'Sort by price: high to low',
		);
		foreach ( $strings as $original ) {
			$this->assertSame( $original, apply_filters( 'gettext', $original, $original, 'woocommerce' ) );
		}
		$this->assertSame( 'Already translated', apply_filters( 'gettext', 'Already translated', 'Sale', 'woocommerce' ) );
		$this->assertSame( 'Other', apply_filters( 'gettext', 'Other', 'Other', 'woocommerce' ) );
		$this->assertSame( 'Sale', apply_filters( 'gettext', 'Sale', 'Sale', 'another-domain' ) );
		$this->assertSame( array( 'month' => 'month' ), apply_filters( 'woocommerce_subscription_periods', array( 'month' => 'month' ), 1 ) );
		$this->assertSame( array( 'month' => 'mês' ), apply_filters( 'woocommerce_subscription_periods', array( 'month' => 'mês' ), 1 ) );
		$this->assertSame( array( 'month' => '3 months' ), apply_filters( 'woocommerce_subscription_periods', array( 'month' => '3 months' ), 3 ) );
	}

	public function test_product_navigation_and_public_links_preserve_the_language() {
		require_once dirname( __DIR__, 2 ) . '/Support/PolylangFixture.php';
		$fixture = \LibreSign_Test_Polylang_Fixture::class;
		$fixture::$languages = array( 'en' => array(), 'pt' => array(), 'pt-pt' => array() );
		$product = ( new StoreFactory() )->plan();
		$post = get_post( $product->get_id() );
		$canonical = get_permalink( $post );
		try {
			$fixture::$current = 'pt';
			$this->assertSame( home_url( '/pt/?product=' . $post->post_name ), get_permalink( $post ) );
			$this->assertSame( get_permalink( $post ), $product->get_permalink() );
			$this->assertSame( home_url( '/pt-pt/?product=' . $post->post_name ), libresign_theme_product_localized_links( array( 'id' => $post->ID ) )->{'pt-pt'} );
			$fixture::$current = 'en';
			$this->assertSame( $canonical, get_permalink( $post ) );
			$fixture::$current = 'pt';
			$fixture::$translated = true;
			$this->assertSame( $canonical, get_permalink( $post ) );
			$this->assertSame( array(), (array) libresign_theme_product_localized_links( array( 'id' => $post->ID ) ) );
			$this->assertSame( array(), (array) libresign_theme_product_localized_links( array( 'id' => 0 ) ) );
		} finally {
			$fixture::$current = '';
			$fixture::$languages = array();
			$fixture::$translated = false;
		}
	}

	public function test_localizes_store_and_plan_titles_and_variation_descriptions_without_mutating_data() {
		$translations = array(
			'Store' => 'Loja',
			'Basic' => 'Básico',
			'Professional' => 'Profissional',
			'Enterprise' => 'Empresarial',
			'Discount' => 'Desconto',
			'Yearly' => 'Anual',
		);
		$translate = static fn ( $translated, $original, $domain ) => 'libresign' === $domain ? ( $translations[ $original ] ?? $translated ) : $translated;
		$product = ( new StoreFactory() )->plan();
		$product->set_name( 'Basic' );
		$product->save();
		$shop_id = self::factory()->post->create( array( 'post_type' => 'page', 'post_title' => 'Store', 'post_status' => 'publish' ) );
		$old_shop = get_option( 'woocommerce_shop_page_id' );
		update_option( 'woocommerce_shop_page_id', $shop_id );
		add_filter( 'gettext', $translate, 10, 3 );
		try {
			$this->go_to( get_permalink( $product->get_id() ) );
			$this->assertTrue( is_singular( 'product' ) );
			$this->assertSame( 'Básico', get_the_title( $product->get_id() ) );
			$this->assertSame( 'Básico', $product->get_name() );
			$this->assertSame( 'Basic', $product->get_name( 'edit' ) );
			$this->assertSame( 'Basic', get_post( $product->get_id() )->post_title );
			$this->assertSame( 'Loja', get_the_title( $shop_id ) );
			$this->assertSame( 'Profissional', libresign_theme_product_label( 'Professional' ) );
			$this->assertSame( 'Empresarial', libresign_theme_product_label( 'Enterprise' ) );
			$other = self::factory()->post->create( array( 'post_title' => 'Basic' ) );
			$this->assertSame( 'Basic', get_the_title( $other ) );
			$data = array( 'variation_description' => '<p><b>Discount</b>: 10%</p><p><b>Yearly</b>: $ 660,00</p>', 'variation_id' => 1, 'display_price' => 600 );
			$this->assertNotFalse( has_filter( 'woocommerce_available_variation', 'libresign_theme_translate_variation_description' ) );
			$localized = libresign_theme_translate_variation_description( $data );
			$this->assertSame( '<p><b>Desconto</b>: 10%</p><p><b>Anual</b>: $ 660,00</p>', $localized['variation_description'] );
			$this->assertSame( $data['display_price'], $localized['display_price'] );
			$this->assertSame( $data['variation_id'], $localized['variation_id'] );
			$this->assertSame( array(), libresign_theme_translate_variation_description( array() ) );
			$this->go_to( home_url( '/' ) );
			$this->assertSame( 'Basic', get_the_title( $product->get_id() ) );
			$this->assertSame( 'Basic', $product->get_name() );
		} finally {
			remove_filter( 'gettext', $translate, 10 );
			update_option( 'woocommerce_shop_page_id', $old_shop );
		}
	}

}
