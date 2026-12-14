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

}
