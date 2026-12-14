<?php
/**
 * Minimal optional-plugin API fixture for the integration tests.
 */
class LibreSign_Test_Polylang_Fixture {
	public static $languages = array();
	public static $translated = false;
}

function pll_the_languages( $args = array() ) {
	return LibreSign_Test_Polylang_Fixture::$languages;
}

function pll_is_translated_post_type( $post_type ) {
	return LibreSign_Test_Polylang_Fixture::$translated;
}

function pll_default_language() {
	return 'en';
}

function PLL() {
	return (object) array( 'links_model' => new LibreSign_Test_Polylang_Links() );
}

class LibreSign_Test_Polylang_Links {
	public function home_url( $language ) {
		return home_url( 'en' === $language ? '/' : '/' . $language . '/' );
	}
}
