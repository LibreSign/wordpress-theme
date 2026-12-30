<?php

namespace LibreSign\WordPressTheme\Tests\Integration\Inc;

use donatj\MockWebServer\MockWebServer;
use donatj\MockWebServer\Response;
use LibreSign\WordPressTheme\Tests\Support\StaticSite;
use WP_Error;
use WP_UnitTestCase;

final class FooterFragmentTest extends WP_UnitTestCase {

	private static $internal_service;

	private $site;

	public function set_up() {
		parent::set_up();

		$this->site = new StaticSite();
		set_theme_mod( 'libresign_site_origin', $this->site->origin() );
	}

	public function tear_down() {
		$_SERVER['REQUEST_URI'] = '';

		foreach ( array( 'header', 'footer' ) as $fragment_type ) {
			libresign_theme_site_fragment_recursive_delete( libresign_theme_site_fragment_storage_base_dir( $fragment_type ) );
		}
		libresign_theme_site_fragment_recursive_delete( $this->outside_folder() );

		parent::tear_down();
	}

	public static function tear_down_after_class() {
		if ( null !== self::$internal_service ) {
			self::$internal_service->stop();
			self::$internal_service = null;
		}

		parent::tear_down_after_class();
	}

	public function test_stores_each_fragment_type_in_its_own_folder() {
		$this->assertSame( array( 'header', 'footer' ), libresign_theme_site_fragment_supported_types() );
		$this->assertStringEndsWith( '/libresign-header', libresign_theme_site_fragment_storage_base_dir( 'header' ) );
		$this->assertStringEndsWith( '/libresign-footer', libresign_theme_site_fragment_storage_base_url( 'footer' ) );
	}

	public function test_falls_back_to_the_site_locale() {
		$this->assertSame( array( 'en-US', '' ), libresign_theme_site_fragment_fallback_locales() );
	}

	public function test_looks_the_locale_up_from_the_most_specific_to_the_default() {
		$this->assertSame( array( 'en-US', 'en', 'default' ), libresign_theme_site_fragment_locale_lookup_keys() );
	}

	public function test_only_a_not_found_is_an_optional_error() {
		$this->assertTrue( libresign_theme_site_fragment_is_optional_http_error( new WP_Error( 'x', 'x', array( 'status' => 404 ) ) ) );
		$this->assertFalse( libresign_theme_site_fragment_is_optional_http_error( new WP_Error( 'x', 'x', array( 'status' => 500 ) ) ) );
		$this->assertFalse( libresign_theme_site_fragment_is_optional_http_error( new WP_Error( 'x', 'x' ) ) );
	}

	public function test_fetches_a_url() {
		$this->site->serve( '/fragments/header', '<header></header>' );

		$this->assertSame(
			array(
				'code' => 200,
				'body' => '<header></header>',
			),
			libresign_theme_site_fragment_fetch_url( $this->site->origin() . '/fragments/header' )
		);
	}

	public function test_a_failing_status_is_an_error_with_the_status() {
		$error = libresign_theme_site_fragment_fetch_url( $this->site->origin() . '/fragments/header' );

		$this->assertWPError( $error );
		$this->assertSame( 'libresign_theme_site_fragment_http_status', $error->get_error_code() );
		$this->assertSame( 404, $error->get_error_data()['status'] );
	}

	public function test_does_not_fetch_a_local_address_other_than_the_static_site() {
		$this->assertWPError( libresign_theme_site_fragment_fetch_url( $this->internal_url() ) );
		$this->assertNull( self::$internal_service->getLastRequest() );
	}

	public function test_a_transport_failure_is_an_error() {
		$this->assertWPError( libresign_theme_site_fragment_fetch_url( 'https://libresign.coop/fragments/header' ) );
	}

	public function test_syncing_needs_an_origin() {
		$error = libresign_theme_sync_site_fragments_from_origin( ' ' );

		$this->assertWPError( $error );
		$this->assertSame( 'libresign_theme_site_fragment_origin_missing', $error->get_error_code() );
	}

	public function test_collects_every_fragment_in_every_locale_the_site_publishes() {
		$this->publish_site();

		$collected = libresign_theme_site_fragment_collect_artifacts( $this->site->origin(), array( 'header', 'footer' ), array( 'source_sha' => 'abc123' ) );

		$this->assertSame( array( '', 'pt-BR', 'en-US' ), $collected['locales'] );
		$this->assertSame(
			array(
				'header' => array( 'default', 'pt-BR' ),
				'footer' => array( 'default', 'pt-BR' ),
			),
			$collected['summary']
		);
		$this->assertSame(
			array(
				'/fragments/header',
				'/assets/header.css',
				'/assets/header.js',
				'/fragments/pt-BR/header',
				'/fragments/en-US/header',
				'/fragments/footer',
				'/assets/footer.css',
				'/assets/footer.js',
				'/fragments/pt-BR/footer',
				'/fragments/en-US/footer',
			),
			$this->site->paths()
		);

		$header = $collected['artifacts'][0];
		$this->assertSame( '<header><a href="' . $this->site->origin() . '/fragments/pt-BR/header">pt</a><img src="' . $this->site->origin() . '/logo.svg"></header>', $header['html'] );
		$this->assertSame( 'a{background:url(' . $this->site->origin() . '/bg.png)}', $header['css'] );
		$this->assertSame( 'console.log("header");', $header['js'] );
		$this->assertSame( 'abc123', $header['source_sha'] );
		$this->assertSame( hash( 'sha256', $header['html'] . "\n" . $header['css'] . "\n" . $header['js'] ), $header['version'] );
	}

	public function test_a_missing_default_header_stops_the_sync() {
		$error = libresign_theme_site_fragment_collect_artifacts( $this->site->origin(), array( 'header' ) );

		$this->assertWPError( $error );
		$this->assertSame( 404, $error->get_error_data()['status'] );
	}

	public function test_a_default_fragment_without_assets_stops_the_sync() {
		$this->publish_site();
		$this->site->serve( '/fragments/footer', '<footer></footer>' );

		$error = libresign_theme_site_fragment_collect_artifacts( $this->site->origin(), array( 'header', 'footer' ) );

		$this->assertSame( 'libresign_theme_site_fragment_missing_assets', $error->get_error_code() );
	}

	public function test_skips_a_locale_whose_fragment_has_no_assets() {
		$this->publish_site();
		$this->site->serve( '/fragments/pt-BR/footer', '<footer></footer>' );

		$collected = libresign_theme_site_fragment_collect_artifacts( $this->site->origin(), array( 'footer' ) );

		$this->assertSame( array( 'footer' => array( 'default' ) ), $collected['summary'] );
	}

	public function test_a_locale_that_fails_for_another_reason_stops_the_sync() {
		$this->publish_site();
		$this->site->serve( '/fragments/pt-BR/footer', 'error', 500 );

		$error = libresign_theme_site_fragment_collect_artifacts( $this->site->origin(), array( 'footer' ) );

		$this->assertSame( 500, $error->get_error_data()['status'] );
	}

	public function test_does_not_fetch_an_asset_from_another_host() {
		$this->publish_site();
		$this->site->serve( '/fragments/header', '<header data-fragment-css="' . $this->internal_url() . '" data-fragment-js="' . $this->site->origin() . '/assets/header.js"></header>' );

		$error = libresign_theme_site_fragment_collect_artifacts( $this->site->origin(), array( 'header' ) );

		$this->assertWPError( $error );
		$this->assertSame( 'libresign_theme_site_fragment_missing_assets', $error->get_error_code() );
		$this->assertNull( self::$internal_service->getLastRequest() );
	}

	public function test_fetches_a_root_relative_asset_from_the_static_site() {
		$this->publish_site();
		$this->site->serve( '/fragments/footer', '<footer data-fragment-css="/assets/footer.css" data-fragment-js="/assets/footer.js"></footer>' );

		$collected = libresign_theme_site_fragment_collect_artifacts( $this->site->origin(), array( 'footer' ) );

		$this->assertSame( $this->site->origin() . '/assets/footer.css', $collected['artifacts'][0]['css_url'] );
		$this->assertSame( 'footer{}', $collected['artifacts'][0]['css'] );
	}

	public function test_a_locale_linked_outside_the_fragments_folder_is_not_stored() {
		wp_mkdir_p( $this->outside_folder() );
		$this->publish_site();
		$origin = $this->site->origin();
		$header = '<header data-fragment-css="' . $origin . '/assets/header.css" data-fragment-js="' . $origin . '/assets/header.js"><a href="/fragments/..%2Foutside/header">x</a></header>';
		$this->site->serve( '/fragments/header', $header );
		$this->site->serve( '/fragments/..%2Foutside/header', $header );

		libresign_theme_sync_site_fragments_from_origin( $origin );

		$this->assertFileDoesNotExist( $this->outside_folder() . '/header.html' );
		$this->assertFileExists( libresign_theme_site_fragment_storage_base_dir( 'header' ) . '/default/header.html' );
	}

	public function test_refuses_to_store_a_fragment_outside_its_folder_and_keeps_the_stored_ones() {
		wp_mkdir_p( $this->outside_folder() );
		$this->store( array( array( 'header', 'default', '<header>stored</header>' ) ) );

		$result = libresign_theme_site_fragment_persist_artifacts(
			array(
				'artifacts' => array( $this->artifact( 'header', '../outside', '<header>new</header>' ) ),
				'summary'   => array(),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'libresign_theme_site_fragment_storage_failed', $result->get_error_code() );
		$this->assertFileDoesNotExist( $this->outside_folder() . '/header.html' );
		$this->assertSame( '<header>stored</header>', file_get_contents( libresign_theme_site_fragment_storage_base_dir( 'header' ) . '/default/header.html' ) );
		$this->assertDirectoryDoesNotExist( libresign_theme_site_fragment_storage_base_dir( 'header' ) . '-staging' );
	}

	public function test_a_missing_asset_stops_the_sync() {
		$this->publish_site();
		$this->site->serve( '/assets/footer.js', 'gone', 404 );

		$error = libresign_theme_site_fragment_collect_artifacts( $this->site->origin(), array( 'footer' ) );

		$this->assertSame( 404, $error->get_error_data()['status'] );
	}

	public function test_stores_the_synced_fragments_with_their_manifest() {
		$this->publish_site();

		$result = libresign_theme_sync_site_fragments_from_origin( $this->site->origin() . '/', array(), array( 'source_url' => 'https://github.com/run/1' ) );

		$this->assertSame( $this->site->origin(), $result['origin'] );
		$this->assertSame( array( 'default', 'pt-BR' ), $result['synced']['footer'] );

		$folder   = libresign_theme_site_fragment_storage_base_dir( 'footer' ) . '/pt-BR';
		$manifest = json_decode( (string) file_get_contents( $folder . '/manifest.json' ), true );

		$this->assertSame( '<footer lang="pt-BR"></footer>', file_get_contents( $folder . '/footer.html' ) );
		$this->assertSame( 'footer{}', file_get_contents( $folder . '/footer.css' ) );
		$this->assertSame( 'console.log("footer");', file_get_contents( $folder . '/footer.js' ) );
		$this->assertSame( 'pt-BR', $manifest['locale_key'] );
		$this->assertSame( 'https://github.com/run/1', $manifest['source_url'] );
		$this->assertSame( libresign_theme_site_fragment_storage_base_url( 'footer' ) . '/pt-BR', $manifest['base_url'] );
	}

	public function test_a_new_sync_replaces_the_locales_stored_before() {
		wp_mkdir_p( libresign_theme_site_fragment_storage_base_dir( 'header' ) . '/fr' );
		$this->publish_site();

		libresign_theme_sync_site_fragments_from_origin( $this->site->origin() );

		$this->assertDirectoryDoesNotExist( libresign_theme_site_fragment_storage_base_dir( 'header' ) . '/fr' );
		$this->assertDirectoryExists( libresign_theme_site_fragment_storage_base_dir( 'header' ) . '/default' );
	}

	public function test_a_failed_sync_keeps_the_stored_fragments() {
		wp_mkdir_p( libresign_theme_site_fragment_storage_base_dir( 'header' ) . '/fr' );

		$this->assertWPError( libresign_theme_sync_site_fragments_from_origin( $this->site->origin() ) );
		$this->assertDirectoryExists( libresign_theme_site_fragment_storage_base_dir( 'header' ) . '/fr' );
	}

	public function test_renders_the_stored_fragments_in_place_of_the_template_parts() {
		$this->store(
			array(
				array( 'header', 'default', '<header>stored</header>' ),
				array( 'footer', 'default', '<footer>en</footer>' ),
				array( 'footer', 'en', '<footer>en-generic</footer>' ),
				array( 'footer', 'en-US', '<footer>en-US</footer>' ),
			)
		);

		$this->assertSame( '<header>stored</header>', $this->render( 'header', '<header>theme</header>' ) );
		$this->assertSame( '<footer>en-US</footer>', $this->render( 'footer', '<footer>theme</footer>' ) );
		$this->assertSame( '<aside>theme</aside>', $this->render( 'sidebar', '<aside>theme</aside>' ) );
	}

	public function test_renders_the_navigation_markup_the_site_publishes() {
		$markup = '<header class="libresign-site-header-fragment" data-libresign-header=""><button type="button" data-libresign-header-toggle="" aria-controls="main-navigation" aria-expanded="false">Menu</button><nav id="main-navigation" aria-label="Main" hidden><ul><li><a href="https://libresign.coop/pricing" target="_blank" rel="noopener">Pricing</a></li></ul></nav><img src="https://libresign.coop/logo.svg" alt="LibreSign" width="120" height="40"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><title>Icon</title><path d="M0 0h24v24H0z" fill="none"></path></svg></header>';
		$this->store( array( array( 'header', 'default', $markup ) ) );

		$this->assertEqualHTML( str_replace( 'viewBox', 'viewbox', $markup ), $this->render( 'header', '<header>theme</header>' ) );
	}

	public function test_rewrites_the_embedded_language_menu_without_touching_other_navigation() {
		$markup = '<header><a href="https://libresign.coop/pricing">Pricing</a><button aria-controls="language-menu"><img src="https://libresign.coop/en.svg"><span class="visually-hidden">English</span></button><ul id="language-menu"><li><a class="ud-submenu-link" lang="pt" href="https://libresign.coop/pt/fragments/header">pt</a></li><li><a class="ud-submenu-link" lang="pt-BR" href="https://libresign.coop/pt-BR/fragments/header">pt-BR</a></li><li><a class="ud-submenu-link" lang="ta" href="https://libresign.coop/ta/fragments/header">ta</a></li><li><a class="ud-submenu-link" href="https://hosted.weblate.org/">Help</a></li></ul></header>';
		$actual = libresign_theme_site_fragment_language_menu(
			$markup,
			array(
				'pt' => array(
					'slug'         => 'pt',
					'locale'       => 'pt_BR',
					'name'         => 'Português',
					'url'          => 'https://account.example.test/pt/?product=basic',
					'current_lang' => true,
					'flag'         => 'https://account.example.test/pt.svg',
				),
			)
		);
		$this->assertStringContainsString( 'href="https://account.example.test/pt/?product=basic"', $actual );
		$this->assertSame( 1, substr_count( $actual, 'href="https://account.example.test/pt/?product=basic"' ) );
		$this->assertStringNotContainsString( '/fragments/header', $actual );
		$this->assertStringContainsString( 'aria-current="true"', $actual );
		$this->assertStringContainsString( 'Current language: Português', $actual );
		$this->assertStringContainsString( 'src="https://account.example.test/pt.svg"', $actual );
		$this->assertStringContainsString( 'href="https://libresign.coop/pricing"', $actual );
		$this->assertStringContainsString( 'href="https://hosted.weblate.org/"', $actual );
	}

	public function test_distinguishes_portuguese_variants_and_preserves_other_languages() {
		$markup = '<button aria-controls="other-menu">Other</button><button aria-controls="language-menu"><img src="/en.svg"><span class="visually-hidden">English</span></button><a class="ud-submenu-link" lang="pt" aria-current="true" href="/old">pt</a><a class="ud-submenu-link" lang="pt-BR" href="/old">pt-BR</a><a class="ud-submenu-link" lang="cs" href="/old">cs</a><a class="ud-submenu-link" lang="ta" href="/old">ta</a>';
		$languages = array(
			'pt' => array( 'slug' => 'pt', 'locale' => 'pt_BR', 'url' => '/pt/?product=basic', 'current_lang' => true, 'name' => 'Português (Brasil)', 'flag' => '/br.svg' ),
			'pt-pt' => array( 'slug' => 'pt-pt', 'locale' => 'pt_PT', 'url' => '/pt-pt/?product=basic', 'current_lang' => false ),
			'cs' => array( 'slug' => 'cs', 'locale' => 'cs_CZ', 'url' => '/cs/?product=basic', 'current_lang' => false ),
			'ta' => array( 'slug' => 'ta', 'locale' => 'ta_IN', 'url' => '/ta/?product=basic', 'current_lang' => false ),
		);
		$actual = libresign_theme_site_fragment_language_menu( $markup, $languages );
		$processor = new \WP_HTML_Tag_Processor( $actual );
		$this->assertTrue( $processor->next_tag( array( 'tag_name' => 'A' ) ) );
		$this->assertSame( 'pt', $processor->get_attribute( 'lang' ) );
		$this->assertSame( '/pt-pt/?product=basic', $processor->get_attribute( 'href' ) );
		$this->assertNull( $processor->get_attribute( 'aria-current' ) );
		$this->assertTrue( $processor->next_tag( array( 'tag_name' => 'A' ) ) );
		$this->assertSame( 'pt-BR', $processor->get_attribute( 'lang' ) );
		$this->assertSame( '/pt/?product=basic', $processor->get_attribute( 'href' ) );
		$this->assertSame( 'true', $processor->get_attribute( 'aria-current' ) );
		$this->assertStringContainsString( 'href="/cs/?product=basic"', $actual );
		$this->assertStringContainsString( 'href="/ta/?product=basic"', $actual );
		$this->assertStringContainsString( 'src="/br.svg"', $actual );
		$this->assertSame( 1, substr_count( $actual, 'aria-current="true"' ) );
		$this->assertStringContainsString( '<button aria-controls="other-menu">Other</button>', $actual );
	}

	public function test_resolves_shared_product_language_urls_and_renders_the_header() {
		// Polylang is optional in the WordPress test environment. This fixture
		// models the documented raw switcher API and is empty outside this test.
		require_once dirname( __DIR__, 2 ) . '/Support/PolylangFixture.php';
		$fixture = \LibreSign_Test_Polylang_Fixture::class;
		$fixture::$languages = array(
			'en' => array( 'slug' => 'en', 'locale' => 'en_US', 'name' => 'English', 'url' => '/wrong/', 'current_lang' => true, 'flag' => '/en.svg' ),
			'pt' => array( 'slug' => 'pt', 'locale' => 'pt_BR', 'name' => 'Português', 'url' => '/wrong/', 'current_lang' => false ),
		);
		$product_id = self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish', 'post_name' => 'shared-basic' ) );
		update_option( 'polylang', array( 'force_lang' => 1, 'hide_default' => true, 'rewrite' => true ) );
		try {
			$this->go_to( get_permalink( $product_id ) );
			$this->assertTrue( is_singular( 'product' ) );
			$links = libresign_theme_site_fragment_languages();
			$this->assertSame( home_url( '/?product=shared-basic' ), $links['en']['url'] );
			$this->assertSame( home_url( '/pt/?product=shared-basic' ), $links['pt']['url'] );
			$this->assertSame( home_url( '/pt/' ), libresign_theme_language_root( 'pt' ) );

			$this->store( array( array( 'header', 'default', '<header><a class="ud-submenu-link" lang="en" href="/old">en</a><a class="ud-submenu-link" lang="pt" href="/old">pt</a></header>' ) ) );
			$this->assertStringContainsString( 'href="' . home_url( '/pt/?product=shared-basic' ) . '"', $this->render( 'header', '<header>theme</header>' ) );
			$fixture::$translated = true;
			$this->assertSame( '/wrong/', libresign_theme_site_fragment_languages()['pt']['url'] );
			$fixture::$languages = '';
			$this->assertSame( array(), libresign_theme_site_fragment_languages() );
		} finally {
			$fixture::$languages = array();
			$fixture::$translated = false;
			delete_option( 'polylang' );
		}
	}

	/**
	 * @dataProvider provide_markup_that_runs_code
	 */
	public function test_drops_the_markup_that_runs_code_or_collects_data( $html, $expected ) {
		$this->store( array( array( 'header', 'default', $html ) ) );

		$this->assertSame( $expected, $this->render( 'header', '<header>theme</header>' ) );
	}

	public static function provide_markup_that_runs_code() {
		yield 'a script'               => array( '<header>menu<script>alert(1)</script></header>', '<header>menu</header>' );
		yield 'an event handler'       => array( '<header><img src="https://libresign.coop/a.png" onerror="alert(1)"></header>', '<header><img src="https://libresign.coop/a.png"></header>' );
		yield 'a javascript link'      => array( '<header><a href="javascript:alert(1)">x</a></header>', '<header><a href="alert(1)">x</a></header>' );
		yield 'a form'                 => array( '<header><form action="https://evil.example"><input name="password"></form></header>', '<header></header>' );
		yield 'an iframe'              => array( '<header><iframe src="https://evil.example"></iframe></header>', '<header></header>' );
		yield 'an inline style'        => array( '<header style="position:fixed">menu</header>', '<header>menu</header>' );
		yield 'nothing left to render' => array( '<script>alert(1)</script>', '<header>theme</header>' );
	}

	public function test_inlines_the_stored_styles_and_loads_the_theme_script_instead_of_the_stored_one() {
		$this->store(
			array(
				array( 'header', 'default', '<header>stored</header>', 'header{background:url(https://evil.example/x.png)}' ),
				array( 'footer', 'default', '<footer>stored</footer>', 'footer{color:red}' ),
			)
		);

		do_action( 'wp_enqueue_scripts' );

		$this->assertFalse( wp_styles()->registered['libresign-site-header-fragment']->src );
		$this->assertSame( array( 'header{background:none}' ), wp_styles()->get_data( 'libresign-site-header-fragment', 'after' ) );
		$this->assertSame( array( 'footer{color:red}' ), wp_styles()->get_data( 'libresign-site-footer-fragment', 'after' ) );
		$this->assertSame( get_theme_file_uri( 'assets/js/site-fragments.js' ), wp_scripts()->registered['libresign-site-fragments']->src );
		$this->assertArrayNotHasKey( 'libresign-site-header-fragment', wp_scripts()->registered );
		$this->assertArrayNotHasKey( 'libresign-site-footer-fragment', wp_scripts()->registered );
	}

	public function test_loads_nothing_without_a_stored_fragment() {
		wp_dequeue_script( 'libresign-site-fragments' );
		wp_dequeue_style( 'libresign-site-header-fragment' );

		do_action( 'wp_enqueue_scripts' );

		$this->assertFalse( wp_script_is( 'libresign-site-fragments' ) );
		$this->assertFalse( wp_style_is( 'libresign-site-header-fragment' ) );
	}

	/**
	 * @dataProvider provide_pages_with_account_or_payment_data
	 */
	public function test_renders_the_same_header_and_footer_on_a_page_with_account_or_payment_data( $page ) {
		$this->store(
			array(
				array( 'header', 'default', '<header>stored</header>' ),
				array( 'footer', 'default', '<footer>stored</footer>' ),
			)
		);
		$page();

		do_action( 'wp_enqueue_scripts' );

		$this->assertSame( '<header>stored</header>', $this->render( 'header', '<header>theme</header>' ) );
		$this->assertSame( '<footer>stored</footer>', $this->render( 'footer', '<footer>theme</footer>' ) );
		$this->assertTrue( wp_script_is( 'libresign-site-fragments' ) );
	}

	public static function provide_pages_with_account_or_payment_data() {
		yield 'the checkout'            => array( static fn () => add_filter( 'woocommerce_is_checkout', '__return_true' ) );
		yield 'the order received page' => array( static fn () => add_filter( 'woocommerce_is_order_received_page', '__return_true' ) );
		yield 'my account and login'    => array( static fn () => add_filter( 'woocommerce_is_account_page', '__return_true' ) );
		yield 'the lost password route' => array(
			static function () {
				$_SERVER['REQUEST_URI'] = '/lost-password/';
			},
		);
	}

	private function render( $slug, $theme_markup ) {
		return apply_filters( 'render_block_core/template-part', $theme_markup, array( 'attrs' => array( 'slug' => $slug ) ) );
	}

	private function store( $fragments ) {
		$artifacts = array();

		foreach ( $fragments as $fragment ) {
			$artifacts[] = $this->artifact( ...$fragment );
		}

		libresign_theme_site_fragment_persist_artifacts(
			array(
				'artifacts' => $artifacts,
				'summary'   => array(),
			)
		);
	}

	private function artifact( $fragment_type, $locale_key, $html, $css = '' ) {
		return array(
			'fragment_type' => $fragment_type,
			'locale'        => 'default' === $locale_key ? '' : $locale_key,
			'locale_key'    => $locale_key,
			'fragment_url'  => '',
			'css_url'       => '',
			'js_url'        => '',
			'generated_at'  => '',
			'source_sha'    => '',
			'source_url'    => '',
			'html'          => $html,
			'css'           => $css,
			'js'            => '',
			'version'       => '1',
		);
	}

	private function outside_folder() {
		return wp_upload_dir()['basedir'] . '/outside';
	}

	private function internal_url() {
		if ( null === self::$internal_service ) {
			self::$internal_service = new MockWebServer();
			self::$internal_service->start();
		}

		return self::$internal_service->setResponseOfPath( '/internal', new Response( 'internal' ) );
	}

	private function publish_site() {
		$origin = $this->site->origin();
		$header = '<header data-fragment-css="' . $origin . '/assets/header.css" data-fragment-js="' . $origin . '/assets/header.js"><a href="/fragments/pt-BR/header">pt</a><img src="/logo.svg"></header>';
		$footer = '<footer data-fragment-css="' . $origin . '/assets/footer.css" data-fragment-js="' . $origin . '/assets/footer.js"></footer>';

		$this->site->serve( '/fragments/header', $header );
		$this->site->serve( '/fragments/pt-BR/header', $header );
		$this->site->serve( '/fragments/footer', $footer );
		$this->site->serve( '/fragments/pt-BR/footer', str_replace( '<footer ', '<footer lang="pt-BR" ', $footer ) );
		$this->site->serve( '/assets/header.css', 'a{background:url(/bg.png)}' );
		$this->site->serve( '/assets/header.js', 'console.log("header");' );
		$this->site->serve( '/assets/footer.css', 'footer{}' );
		$this->site->serve( '/assets/footer.js', 'console.log("footer");' );
	}
}
