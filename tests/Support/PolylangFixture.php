<?php
/**
 * Minimal optional-plugin API fixture for the integration tests.
 */
class LibreSign_Test_Polylang_Fixture {
	public static $languages = array();
	public static $translated = false;
	public static $current = '';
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

function pll_current_language( $field = 'slug' ) {
	return LibreSign_Test_Polylang_Fixture::$current ?: false;
}

function pll_languages_list( $args = array() ) {
	return array_keys( LibreSign_Test_Polylang_Fixture::$languages );
}
