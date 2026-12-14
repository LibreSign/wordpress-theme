<?php
/**
 * Shared site fragment synchronization and theme rendering.
 *
 * The theme keeps locally stored header/footer fragments fetched from the
 * deployed static site. Runtime requests never call back into the static site;
 * only the GitHub deploy webhook triggers a background refresh.
 */

use LibreSign\WordPressTheme\SiteFragment;

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/src/SiteFragment.php';

/**
 * Return the supported fragment types.
 *
 * @return array<int, string>
 */
function libresign_theme_site_fragment_supported_types() {
	return array( 'header', 'footer' );
}

/**
 * Resolve the storage directory slug for a fragment type.
 *
 * @param string $fragment_type Fragment type.
 * @return string
 */
function libresign_theme_site_fragment_storage_directory_name( $fragment_type ) {
	return 'header' === $fragment_type ? 'libresign-header' : 'libresign-footer';
}

/**
 * Get the storage base dir for a fragment type.
 *
 * @param string $fragment_type Fragment type.
 * @return string
 */
function libresign_theme_site_fragment_storage_base_dir( $fragment_type ) {
	$uploads = wp_upload_dir();

	return trailingslashit( $uploads['basedir'] ) . libresign_theme_site_fragment_storage_directory_name( $fragment_type );
}

/**
 * Get the storage base URL for a fragment type.
 *
 * @param string $fragment_type Fragment type.
 * @return string
 */
function libresign_theme_site_fragment_storage_base_url( $fragment_type ) {
	$uploads = wp_upload_dir();

	return trailingslashit( $uploads['baseurl'] ) . libresign_theme_site_fragment_storage_directory_name( $fragment_type );
}

/**
 * Fetch a remote URL and return the HTTP code/body.
 *
 * @param string $url Target URL.
 * @return array<string, mixed>|WP_Error
 */
function libresign_theme_site_fragment_fetch_url( $url ) {
	add_filter( 'http_request_host_is_external', 'libresign_theme_site_fragment_allow_origin_host', 10, 2 );
	add_filter( 'http_allowed_safe_ports', 'libresign_theme_site_fragment_allow_origin_port', 10, 2 );

	$response = wp_safe_remote_get(
		$url,
		array(
			'timeout'     => 15,
			'redirection' => 5,
			'headers'     => array(
				'Accept' => 'text/html, text/css, application/javascript;q=0.9, */*;q=0.8',
			),
		)
	);

	remove_filter( 'http_request_host_is_external', 'libresign_theme_site_fragment_allow_origin_host', 10 );
	remove_filter( 'http_allowed_safe_ports', 'libresign_theme_site_fragment_allow_origin_port', 10 );

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$body = (string) wp_remote_retrieve_body( $response );

	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error(
			'libresign_theme_site_fragment_http_status',
			sprintf(
				/* translators: 1: HTTP status code, 2: requested URL. */
				__( 'Unexpected HTTP status %1$d while fetching %2$s.', 'libresign' ),
				$code,
				$url
			),
			array(
				'status' => $code,
				'url'    => $url,
			)
		);
	}

	return array(
		'code' => $code,
		'body' => $body,
	);
}

function libresign_theme_site_fragment_allow_origin_host( $is_external, $host ) {
	$origin_host = (string) wp_parse_url( libresign_theme_site_origin(), PHP_URL_HOST );

	return $is_external || ( '' !== $origin_host && strtolower( $origin_host ) === strtolower( (string) $host ) );
}

function libresign_theme_site_fragment_allow_origin_port( $allowed_ports, $host ) {
	$origin = wp_parse_url( libresign_theme_site_origin() );

	if ( is_array( $origin ) && isset( $origin['host'], $origin['port'] ) && strtolower( $origin['host'] ) === strtolower( (string) $host ) ) {
		$allowed_ports[] = (int) $origin['port'];
	}

	return $allowed_ports;
}

/**
 * Determine whether an HTTP error can be ignored for an optional locale.
 *
 * @param WP_Error $error Error instance.
 * @return bool
 */
function libresign_theme_site_fragment_is_optional_http_error( $error ) {
	$data = $error->get_error_data();

	return is_array( $data ) && isset( $data['status'] ) && 404 === (int) $data['status'];
}

/**
 * Build fallback locales from the local WordPress language context.
 *
 * @return array<int, string>
 */
function libresign_theme_site_fragment_fallback_locales() {
	$candidates = array();

	if ( function_exists( 'pll_languages_list' ) ) {
		$slugs = pll_languages_list( array( 'fields' => 'slug' ) );
		if ( is_array( $slugs ) ) {
			$candidates = array_merge( $candidates, $slugs );
		}

		$locales = pll_languages_list( array( 'fields' => 'locale' ) );
		if ( is_array( $locales ) ) {
			$candidates = array_merge( $candidates, $locales );
		}
	}

	$candidates[] = determine_locale();
	$candidates[] = get_locale();
	$candidates[] = '';

	$candidates = array_map( array( SiteFragment::class, 'language_tag' ), $candidates );

	return array_values( array_unique( array_filter( $candidates, 'is_string' ) ) );
}

/**
 * Collect all fragment artifacts from the static site.
 *
 * @param string               $site_origin    Static site origin.
 * @param array<int, string>   $fragment_types Fragment types.
 * @param array<string, mixed> $context        Sync context.
 * @return array<string, mixed>|WP_Error
 */
function libresign_theme_site_fragment_collect_artifacts( $site_origin, $fragment_types, $context = array() ) {
	$site_origin = SiteFragment::origin( $site_origin );
	if ( '' === $site_origin ) {
		return new WP_Error(
			'libresign_theme_site_fragment_origin_missing',
			__( 'A static site origin is required to synchronize fragments.', 'libresign' )
		);
	}

	$default_header_url      = SiteFragment::url( $site_origin, 'header', '' );
	$default_header_response = libresign_theme_site_fragment_fetch_url( $default_header_url );
	if ( is_wp_error( $default_header_response ) ) {
		return $default_header_response;
	}

	$locales = array_merge(
		array( '' ),
		SiteFragment::linked_locales( (string) $default_header_response['body'] ),
		libresign_theme_site_fragment_fallback_locales()
	);
	$locales = array_values( array_unique( $locales ) );

	$asset_cache = array();
	$artifacts   = array();
	$summary     = array();

	foreach ( $fragment_types as $fragment_type ) {
		$summary[ $fragment_type ] = array();

		foreach ( $locales as $locale ) {
			$fragment_url = SiteFragment::url( $site_origin, $fragment_type, $locale );

			if ( 'header' === $fragment_type && '' === $locale ) {
				$fragment_response = $default_header_response;
			} else {
				$fragment_response = libresign_theme_site_fragment_fetch_url( $fragment_url );
			}

			if ( is_wp_error( $fragment_response ) ) {
				if ( '' !== $locale && libresign_theme_site_fragment_is_optional_http_error( $fragment_response ) ) {
					continue;
				}

				return $fragment_response;
			}

			$asset_urls = SiteFragment::asset_urls( (string) $fragment_response['body'], $site_origin );
			if ( null === $asset_urls ) {
				if ( '' !== $locale ) {
					continue;
				}

				return new WP_Error(
					'libresign_theme_site_fragment_missing_assets',
					__( 'Fragment HTML is missing the expected CSS/JS references.', 'libresign' )
				);
			}

			foreach ( array( 'css', 'js' ) as $asset_type ) {
				$asset_url = (string) $asset_urls[ $asset_type ];
				if ( ! isset( $asset_cache[ $asset_url ] ) ) {
					$asset_response = libresign_theme_site_fragment_fetch_url( $asset_url );
					if ( is_wp_error( $asset_response ) ) {
						return $asset_response;
					}

					$asset_cache[ $asset_url ] = (string) $asset_response['body'];
				}
			}

			$html = SiteFragment::without_asset_attributes( (string) $fragment_response['body'] );
			$html = SiteFragment::with_absolute_urls( $html, $site_origin );
			$css  = SiteFragment::with_absolute_urls( (string) $asset_cache[ $asset_urls['css'] ], $site_origin );
			$js   = SiteFragment::with_absolute_urls( (string) $asset_cache[ $asset_urls['js'] ], $site_origin );

			$artifact = array(
				'fragment_type' => $fragment_type,
				'locale'        => SiteFragment::language_tag( $locale ),
				'locale_key'    => SiteFragment::storage_key( $locale ),
				'fragment_url'  => $fragment_url,
				'css_url'       => (string) $asset_urls['css'],
				'js_url'        => (string) $asset_urls['js'],
				'generated_at'  => isset( $context['generated_at'] ) ? (string) $context['generated_at'] : current_time( 'mysql', true ),
				'source_sha'    => isset( $context['source_sha'] ) ? (string) $context['source_sha'] : '',
				'source_url'    => isset( $context['source_url'] ) ? (string) $context['source_url'] : '',
				'html'          => $html,
				'css'           => $css,
				'js'            => $js,
			);
			$artifact['version'] = hash( 'sha256', $artifact['html'] . "\n" . $artifact['css'] . "\n" . $artifact['js'] );

			$artifacts[] = $artifact;
			$summary[ $fragment_type ][] = $artifact['locale_key'];
		}
	}

	foreach ( $summary as $fragment_type => $locales_for_type ) {
		$summary[ $fragment_type ] = array_values( array_unique( $locales_for_type ) );
	}

	return array(
		'locales'   => $locales,
		'artifacts' => $artifacts,
		'summary'   => $summary,
	);
}

/**
 * Persist a fully collected artifact set.
 *
 * @param array<string, mixed> $collected Collected artifact set.
 * @return array<string, mixed>|WP_Error
 */
function libresign_theme_site_fragment_persist_artifacts( $collected ) {
	$staging_dirs = array();
	foreach ( libresign_theme_site_fragment_supported_types() as $fragment_type ) {
		$staging_dir = libresign_theme_site_fragment_storage_base_dir( $fragment_type ) . '-staging';
		libresign_theme_site_fragment_recursive_delete( $staging_dir );

		if ( ! wp_mkdir_p( $staging_dir ) ) {
			libresign_theme_site_fragment_discard_staging( $staging_dirs );

			return libresign_theme_site_fragment_storage_error( $fragment_type );
		}

		$staging_dirs[ $fragment_type ] = $staging_dir;
	}

	foreach ( $collected['artifacts'] as $artifact ) {
		$fragment_type = (string) $artifact['fragment_type'];
		$base_dir      = trailingslashit( $staging_dirs[ $fragment_type ] ) . $artifact['locale_key'];
		$base_url      = trailingslashit( libresign_theme_site_fragment_storage_base_url( $fragment_type ) ) . $artifact['locale_key'];
		$prefix        = 'header' === $fragment_type ? 'header' : 'footer';

		$resolved_dir = wp_mkdir_p( $base_dir ) ? realpath( $base_dir ) : false;
		if ( false === $resolved_dir || dirname( $resolved_dir ) !== realpath( $staging_dirs[ $fragment_type ] ) ) {
			libresign_theme_site_fragment_discard_staging( $staging_dirs );

			return libresign_theme_site_fragment_storage_error( $fragment_type );
		}

		$html_file = $prefix . '.html';
		$css_file  = $prefix . '.css';
		$js_file   = $prefix . '.js';

		file_put_contents( trailingslashit( $resolved_dir ) . $html_file, (string) $artifact['html'] );
		file_put_contents( trailingslashit( $resolved_dir ) . $css_file, (string) $artifact['css'] );
		file_put_contents( trailingslashit( $resolved_dir ) . $js_file, (string) $artifact['js'] );

		$manifest = array(
			'fragment_type' => $fragment_type,
			'locale'        => (string) $artifact['locale'],
			'locale_key'    => (string) $artifact['locale_key'],
			'version'       => (string) $artifact['version'],
			'generated_at'  => (string) $artifact['generated_at'],
			'source_sha'    => (string) $artifact['source_sha'],
			'source_url'    => (string) $artifact['source_url'],
			'fragment_url'  => (string) $artifact['fragment_url'],
			'css_url'       => (string) $artifact['css_url'],
			'js_url'        => (string) $artifact['js_url'],
			'base_url'      => $base_url,
			'html_file'     => $html_file,
			'css_file'      => $css_file,
			'js_file'       => $js_file,
		);

		file_put_contents(
			trailingslashit( $resolved_dir ) . 'manifest.json',
			wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES )
		);
	}

	foreach ( $staging_dirs as $fragment_type => $staging_dir ) {
		$base_dir = libresign_theme_site_fragment_storage_base_dir( $fragment_type );
		libresign_theme_site_fragment_recursive_delete( $base_dir );
		rename( $staging_dir, $base_dir );
	}

	return $collected['summary'];
}

function libresign_theme_site_fragment_storage_error( $fragment_type ) {
	return new WP_Error(
		'libresign_theme_site_fragment_storage_failed',
		sprintf(
			/* translators: %s: fragment type. */
			__( 'Unable to create local storage for the %s fragment.', 'libresign' ),
			$fragment_type
		)
	);
}

function libresign_theme_site_fragment_discard_staging( $staging_dirs ) {
	foreach ( $staging_dirs as $staging_dir ) {
		libresign_theme_site_fragment_recursive_delete( $staging_dir );
	}
}

/**
 * Synchronize site fragments from the configured origin.
 *
 * @param string               $site_origin     Static site origin.
 * @param array<int, string>   $fragment_types  Fragment types.
 * @param array<string, mixed> $context         Sync context.
 * @return array<string, mixed>|WP_Error
 */
function libresign_theme_sync_site_fragments_from_origin( $site_origin, $fragment_types = array(), $context = array() ) {
	if ( empty( $fragment_types ) ) {
		$fragment_types = libresign_theme_site_fragment_supported_types();
	}

	$collected = libresign_theme_site_fragment_collect_artifacts( $site_origin, $fragment_types, $context );
	if ( is_wp_error( $collected ) ) {
		return $collected;
	}

	$persisted = libresign_theme_site_fragment_persist_artifacts( $collected );
	if ( is_wp_error( $persisted ) ) {
		return $persisted;
	}

	return array(
		'origin'  => SiteFragment::origin( $site_origin ),
		'synced'  => $persisted,
		'locales' => $collected['locales'],
	);
}

/**
 * Resolve locale lookup keys for the current request.
 *
 * @return array<int, string>
 */
function libresign_theme_site_fragment_locale_lookup_keys() {
	$candidates = array();

	if ( function_exists( 'pll_current_language' ) ) {
		$candidates[] = (string) pll_current_language( 'locale' );
		$candidates[] = (string) pll_current_language( 'slug' );
	}

	$candidates[] = (string) determine_locale();
	$candidates[] = (string) get_locale();

	return SiteFragment::lookup_keys( $candidates );
}

/**
 * Load the best locally stored fragment artifact.
 *
 * @param string $fragment_type Fragment type.
 * @return array<string, mixed>|null
 */
function libresign_theme_site_fragment_load_artifact( $fragment_type ) {
	$base = libresign_theme_site_fragment_storage_base_dir( $fragment_type );
	foreach ( libresign_theme_site_fragment_locale_lookup_keys() as $locale_key ) {
		$manifest_path = trailingslashit( $base ) . $locale_key . '/manifest.json';
		if ( ! is_file( $manifest_path ) ) {
			continue;
		}

		$manifest = json_decode( (string) file_get_contents( $manifest_path ), true );
		if ( ! is_array( $manifest ) ) {
			continue;
		}

		$dir       = dirname( $manifest_path );
		$prefix    = 'header' === $fragment_type ? 'header' : 'footer';
		$html_path = trailingslashit( $dir ) . ( $manifest['html_file'] ?? $prefix . '.html' );
		$css_path  = trailingslashit( $dir ) . ( $manifest['css_file'] ?? $prefix . '.css' );
		$js_path   = trailingslashit( $dir ) . ( $manifest['js_file'] ?? $prefix . '.js' );

		if ( ! is_file( $html_path ) ) {
			continue;
		}

		$manifest['html_path'] = $html_path;
		$manifest['css_path']  = is_file( $css_path ) ? $css_path : '';
		$manifest['js_path']   = is_file( $js_path ) ? $js_path : '';

		return $manifest;
	}

	return null;
}

function libresign_theme_site_fragment_allowed_html() {
	$global_attributes = array(
		'id'              => true,
		'class'           => true,
		'role'            => true,
		'lang'            => true,
		'hidden'          => true,
		'tabindex'        => true,
		'title'           => true,
		'aria-controls'   => true,
		'aria-current'    => true,
		'aria-expanded'   => true,
		'aria-hidden'     => true,
		'aria-label'      => true,
		'aria-labelledby' => true,
		'data-*'          => true,
	);

	$allowed_html = array_fill_keys(
		array( 'header', 'footer', 'nav', 'div', 'span', 'p', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'hr', 'br', 'address', 'strong', 'em', 'small' ),
		$global_attributes
	);

	$allowed_html['a']      = $global_attributes + array(
		'href'     => true,
		'hreflang' => true,
		'rel'      => true,
		'target'   => true,
	);
	$allowed_html['img']    = $global_attributes + array(
		'alt'      => true,
		'decoding' => true,
		'height'   => true,
		'loading'  => true,
		'sizes'    => true,
		'src'      => true,
		'srcset'   => true,
		'width'    => true,
	);
	$allowed_html['button'] = $global_attributes + array( 'type' => true );

	$svg_attributes = $global_attributes + array(
		'd'               => true,
		'fill'            => true,
		'focusable'       => true,
		'height'          => true,
		'stroke'          => true,
		'stroke-linecap'  => true,
		'stroke-linejoin' => true,
		'stroke-width'    => true,
		'transform'       => true,
		'viewbox'         => true,
		'width'           => true,
		'xmlns'           => true,
	);

	foreach ( array( 'svg', 'g', 'path', 'title', 'circle', 'rect', 'line', 'polyline', 'polygon' ) as $svg_tag ) {
		$allowed_html[ $svg_tag ] = $svg_attributes;
	}

	return $allowed_html;
}

/**
 * Enqueue locally stored site fragment assets.
 *
 * @return void
 */
function libresign_theme_site_fragment_enqueue_assets() {
	if ( is_admin() ) {
		return;
	}

	$has_fragment = false;

	foreach ( libresign_theme_site_fragment_supported_types() as $fragment_type ) {
		$artifact = libresign_theme_site_fragment_load_artifact( $fragment_type );
		if ( ! is_array( $artifact ) ) {
			continue;
		}

		$has_fragment = true;

		$stylesheet = empty( $artifact['css_path'] ) ? '' : SiteFragment::stylesheet( (string) file_get_contents( $artifact['css_path'] ), libresign_theme_site_origin() );
		if ( '' === $stylesheet ) {
			continue;
		}

		$handle = 'libresign-site-' . $fragment_type . '-fragment';
		wp_register_style( $handle, false, array(), $artifact['version'] ?? null );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, $stylesheet );
	}

	if ( ! $has_fragment ) {
		return;
	}

	$relative_path = 'assets/js/site-fragments.js';

	wp_enqueue_script(
		'libresign-site-fragments',
		get_theme_file_uri( $relative_path ),
		array(),
		(string) filemtime( get_theme_file_path( $relative_path ) ),
		true
	);
}
add_action( 'wp_enqueue_scripts', 'libresign_theme_site_fragment_enqueue_assets', 30 );


/**
 * Replace fragment-only language links with the URLs for the current WP request.
 * @param string $html Header markup.
 * @param array<string, array<string, mixed>> $languages Polylang switcher entries.
 * @return string
 */
function libresign_theme_site_fragment_language_menu( $html, $languages ) {
	$tags = array();
	foreach ( $languages as $entry ) {
		$slug = (string) $entry['slug'];
		$tags[ SiteFragment::language_tag( $slug ) ] = $entry;
		$tags[ SiteFragment::language_tag( (string) $entry['locale'] ) ] = $entry;
	}

	// The static site calls European Portuguese "pt" and Brazilian Portuguese "pt-BR".
	// Prefer the exact locales over the historic WordPress slug "pt" for pt_BR.
	if ( isset( $tags['pt-PT'] ) ) {
		$tags['pt'] = $tags['pt-PT'];
	}

	$processor = new WP_HTML_Tag_Processor( $html );
	$seen      = array();
	$current   = null;
	while ( $processor->next_tag( array( 'tag_name' => 'A', 'class_name' => 'ud-submenu-link' ) ) ) {
		$tag = $processor->get_attribute( 'lang' );
		if ( ! is_string( $tag ) ) {
			continue; // Keep the Weblate call to action.
		}
		$entry = $tags[ SiteFragment::language_tag( $tag ) ] ?? null;
		if ( ! is_array( $entry ) || empty( $entry['url'] ) || isset( $seen[ $entry['slug'] ] ) ) {
			$processor->remove_attribute( 'href' );
			$processor->set_attribute( 'hidden', true );
			$processor->add_class( 'd-none' );
			continue;
		}

		$seen[ $entry['slug'] ] = true;
		$processor->set_attribute( 'href', (string) $entry['url'] );
		if ( ! empty( $entry['current_lang'] ) ) {
			$processor->set_attribute( 'aria-current', 'true' );
			$current = $entry;
		} else {
			$processor->remove_attribute( 'aria-current' );
		}
	}

	$html = $processor->get_updated_html();
	if ( ! is_array( $current ) ) {
		return $html;
	}

	// Keep the active flag and accessible name aligned with Polylang.
	$processor = new WP_HTML_Tag_Processor( $html );
	while ( $processor->next_tag( array( 'tag_name' => 'BUTTON' ) ) ) {
		if ( 'language-menu' !== $processor->get_attribute( 'aria-controls' ) ) {
			continue;
		}
		/* translators: %s: current language name. */
		$label = sprintf( __( 'Current language: %s', 'libresign' ), (string) $current['name'] );
		$processor->set_attribute( 'aria-label', $label );
		if ( $processor->next_tag( array( 'tag_name' => 'IMG' ) ) && ! empty( $current['flag'] ) ) {
			$processor->set_attribute( 'src', (string) $current['flag'] );
		}
		if ( $processor->next_tag( array( 'tag_name' => 'SPAN', 'class_name' => 'visually-hidden' ) ) && $processor->next_token() ) {
			$processor->set_modifiable_text( $label );
		}
		break;
	}

	return $processor->get_updated_html();
}

/**
 * Use Polylang's routing model instead of guessing permalink prefixes.
 * Its root URL is distinct from the translated static front page.
 */
function libresign_theme_language_root( string $language ): string {
	if ( ! function_exists( 'PLL' ) ) {
		return '';
	}

	$polylang = PLL();
	if ( ! isset( $polylang->links_model ) || ! is_callable( array( $polylang->links_model, 'home_url' ) ) ) {
		return '';
	}

	return (string) $polylang->links_model->home_url( $language );
}

/**
 * Resolve the current request's language URLs through Polylang.
 */
function libresign_theme_site_fragment_languages() {
	if ( ! function_exists( 'pll_the_languages' ) ) {
		return array();
	}

	$languages = pll_the_languages( array( 'raw' => 1, 'hide_if_empty' => 0 ) );
	if ( ! is_array( $languages ) ) {
		return array();
	}

	$product = get_queried_object();
	$is_shared = function_exists( 'pll_is_translated_post_type' ) && ! pll_is_translated_post_type( 'product' );
	$is_product = $is_shared && is_singular( 'product' ) && $product instanceof WP_Post;
	$is_shop = $is_shared && function_exists( 'is_shop' ) && is_shop();
	if ( $is_product || $is_shop ) {
		foreach ( $languages as &$entry ) {
			$root = libresign_theme_language_root( (string) $entry['slug'] );
			if ( '' === $root ) {
				continue;
			}
			$entry['url'] = $is_product
				? SiteFragment::shared_product_url( $root, $product->post_name )
				: add_query_arg( 'post_type', 'product', $root );
		}
		unset( $entry );
	}

	return $languages;
}

/**
 * Render the locally stored fragment HTML.
 *
 * @param string $fragment_type Fragment type.
 * @return string
 */
function libresign_theme_render_site_fragment( $fragment_type ) {
	$artifact = libresign_theme_site_fragment_load_artifact( $fragment_type );
	if ( ! is_array( $artifact ) || empty( $artifact['html_path'] ) || ! is_file( $artifact['html_path'] ) ) {
		return '';
	}

	$html = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) file_get_contents( $artifact['html_path'] ) ) ?? '';

	if ( 'header' === $fragment_type ) {
		$languages = libresign_theme_site_fragment_languages();
		if ( ! empty( $languages ) ) {
			$html = libresign_theme_site_fragment_language_menu( $html, $languages );
		}
	}

	return trim( wp_kses( $html, libresign_theme_site_fragment_allowed_html() ) );
}

/**
 * Replace the header/footer template part with the locally stored fragment.
 *
 * @param string $block_content Rendered block content.
 * @param array  $block Parsed block.
 * @return string
 */
function libresign_theme_replace_site_fragment_template_part( $block_content, $block ) {
	$slug = isset( $block['attrs']['slug'] ) ? (string) $block['attrs']['slug'] : '';
	if ( ! in_array( $slug, libresign_theme_site_fragment_supported_types(), true ) ) {
		return $block_content;
	}

	$fragment = libresign_theme_render_site_fragment( $slug );

	return '' !== $fragment ? $fragment : $block_content;
}
add_filter( 'render_block_core/template-part', 'libresign_theme_replace_site_fragment_template_part', 20, 2 );

/**
 * Recursively delete a directory.
 *
 * @param string $path Directory path.
 * @return void
 */
function libresign_theme_site_fragment_recursive_delete( $path ) {
	if ( ! is_dir( $path ) ) {
		return;
	}

	$items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);

	foreach ( $items as $item ) {
		$item_path = $item->getPathname();
		if ( $item->isDir() ) {
			rmdir( $item_path );
		} else {
			unlink( $item_path );
		}
	}

	rmdir( $path );
}
