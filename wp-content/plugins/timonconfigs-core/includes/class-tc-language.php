<?php
/**
 * Website language suggested from the visitor's country.
 *
 * Pages are cached and indexed in English. A small script asks an uncached endpoint for the
 * visitor's language once, then swaps the interface texts using a JSON dictionary. The country is
 * looked up in tables bundled with the plugin, so no visitor address leaves the server.
 *
 * To add a language, add it to LANGUAGES and countries.json, ship data/language/<code>.json and
 * rebuild the tables with tools/build-ip-country-data.py.
 *
 * @package TimonConfigs_Core
 */

defined( 'ABSPATH' ) || exit;

final class TC_Language {
	public const COOKIE = 'tc_lang';
	private const PACKS = 'timonconfigs_language_packs';
	private const HOOK  = 'timonconfigs_install_language_packs';
	/** Code => own name and the WordPress locale used for WooCommerce checkout texts. */
	private const LANGUAGES = array(
		'en' => array( 'English', 'en_US' ),
		'pl' => array( 'Polski', 'pl_PL' ),
		'de' => array( 'Deutsch', 'de_DE' ),
		'fr' => array( 'Français', 'fr_FR' ),
		'es' => array( 'Español', 'es_ES' ),
		'it' => array( 'Italiano', 'it_IT' ),
		'pt' => array( 'Português', 'pt_BR' ),
		'nl' => array( 'Nederlands', 'nl_NL' ),
	);
	/** Country codes set by a CDN or web server, most specific first. */
	private const COUNTRY_HEADERS = array( 'HTTP_CF_IPCOUNTRY', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'HTTP_X_COUNTRY_CODE', 'HTTP_X_GEO_COUNTRY', 'GEOIP_COUNTRY_CODE', 'HTTP_GEOIP_COUNTRY_CODE' );
	private const ADDRESS_HEADERS = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' );

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 1 );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
		add_action( 'admin_init', array( __CLASS__, 'schedule_packs' ), 70 );
		add_action( self::HOOK, array( __CLASS__, 'install_packs' ) );
		add_filter( 'wp_die_handler', array( __CLASS__, 'die_handler' ), 99 );
	}

	public static function enabled(): bool {
		return (bool) apply_filters( 'timonconfigs_language_enabled', true );
	}

	/** @return array<string,string> Language code => name in that language. */
	public static function names(): array { return array_map( static fn( array $entry ): string => $entry[0], self::LANGUAGES ); }

	public static function register_route(): void {
		register_rest_route( 'timonconfigs/v1', '/language', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'respond' ),
			'permission_callback' => '__return_true',
		) );
	}

	/** The answer differs per visitor, so no page cache or CDN may keep it. */
	public static function respond(): WP_REST_Response {
		do_action( 'litespeed_control_set_nocache', 'visitor language' );
		$response = new WP_REST_Response( array( 'language' => self::detect() ) );
		$response->header( 'Cache-Control', 'private, no-store, no-cache, max-age=0' );
		$response->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
		$response->header( 'X-Robots-Tag', 'noindex' );
		return $response;
	}

	/** Country first. Within a multilingual or unlisted country, the browser's own order decides. */
	public static function detect(): string {
		$country   = self::country();
		$available = self::countries()[ $country ] ?? array();
		$preferred = self::accepted();
		if ( ! $available ) { return $preferred[0] ?? 'en'; }
		foreach ( count( $available ) > 1 ? $preferred : array() as $language ) {
			if ( in_array( $language, $available, true ) ) { return $language; }
		}
		return $available[0];
	}

	private static function countries(): array {
		static $countries = null;
		if ( null === $countries ) {
			$countries = json_decode( (string) file_get_contents( self::path( 'countries.json' ) ), true );
			$countries = is_array( $countries ) ? $countries : array();
		}
		return $countries;
	}

	public static function country(): string {
		$country = '';
		foreach ( self::COUNTRY_HEADERS as $header ) {
			$value = strtoupper( self::server( $header ) );
			if ( preg_match( '/^[A-Z]{2}$/D', $value ) && 'XX' !== $value ) { $country = $value; break; }
		}
		if ( '' === $country ) { $country = self::country_of( self::address() ); }
		return (string) apply_filters( 'timonconfigs_visitor_country', $country );
	}

	private static function server( string $key ): string {
		return isset( $_SERVER[ $key ] ) && is_string( $_SERVER[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) : '';
	}

	/** Used only to choose a language. A forged header changes the texts its sender sees, nothing else. */
	private static function address(): string {
		foreach ( self::ADDRESS_HEADERS as $header ) {
			foreach ( explode( ',', self::server( $header ) ) as $candidate ) {
				$candidate = trim( $candidate );
				if ( filter_var( $candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) { return $candidate; }
			}
		}
		return '';
	}

	/** Binary search in the bundled table. Reads a few bytes per step and keeps nothing. */
	public static function country_of( string $address ): string {
		$packed = '' === $address ? false : @inet_pton( $address ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input means unknown.
		if ( false === $packed ) { return ''; }
		if ( 16 === strlen( $packed ) && str_starts_with( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) { $packed = substr( $packed, 12 ); }
		$size = 4 === strlen( $packed ) ? 4 : 6;
		$file = self::path( 4 === $size ? 'ipv4.bin' : 'ipv6.bin' );
		$handle = is_readable( $file ) ? fopen( $file, 'rb' ) : false;
		if ( ! $handle ) { return ''; }
		$header = (string) fread( $handle, 7 );
		if ( 7 !== strlen( $header ) || 'TCIP' !== substr( $header, 0, 4 ) || 1 !== ord( $header[4] ) || $size !== ord( $header[5] ) ) { fclose( $handle ); return ''; }
		$total  = ord( $header[6] );
		$codes  = (string) fread( $handle, $total * 2 );
		$offset = 7 + $total * 2;
		$record = $size + 1;
		$needle = substr( $packed, 0, $size );
		$low    = 0;
		$high   = intdiv( (int) filesize( $file ) - $offset, $record ) - 1;
		$found  = 0;
		while ( $low <= $high ) {
			$middle = intdiv( $low + $high, 2 );
			fseek( $handle, $offset + $middle * $record );
			$row = (string) fread( $handle, $record );
			if ( strlen( $row ) !== $record ) { break; }
			if ( strcmp( substr( $row, 0, $size ), $needle ) <= 0 ) { $found = ord( $row[ $size ] ); $low = $middle + 1; } else { $high = $middle - 1; }
		}
		fclose( $handle );
		return $found && $found <= $total ? substr( $codes, ( $found - 1 ) * 2, 2 ) : '';
	}

	/** Supported languages from Accept-Language, best first. */
	private static function accepted(): array {
		$ranked = array();
		foreach ( array_slice( explode( ',', strtolower( self::server( 'HTTP_ACCEPT_LANGUAGE' ) ) ), 0, 20 ) as $order => $entry ) {
			if ( ! preg_match( '/^\s*([a-z]{2,3})(?:-[a-z0-9-]+)?\s*(?:;\s*q=([01](?:\.\d+)?))?\s*$/', $entry, $match ) || ! isset( self::LANGUAGES[ $match[1] ] ) ) { continue; }
			$quality = isset( $match[2] ) && '' !== $match[2] ? (float) $match[2] : 1.0;
			if ( $quality > 0 ) { $ranked[ $match[1] ] = max( $ranked[ $match[1] ] ?? 0, $quality - $order / 1000 ); }
		}
		arsort( $ranked );
		return array_keys( $ranked );
	}

	/** Language shown to this visitor: their stored choice, otherwise the suggestion. */
	public static function current(): string {
		$stored = isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( ! self::enabled() ) { return 'en'; }
		return isset( self::LANGUAGES[ $stored ] ) ? $stored : self::detect();
	}

	/** WooCommerce locale for the uncached checkout, only when its language packs are installed. */
	public static function checkout_locale(): string {
		static $locale = null;
		if ( null === $locale ) {
			$wanted = self::LANGUAGES[ self::current() ][1];
			$locale = 'en_US' !== $wanted && self::has_pack( $wanted ) ? $wanted : 'en_US';
		}
		return $locale;
	}

	/** Dictionary text for a sentence WooCommerce itself writes in the checkout locale. */
	public static function checkout_text( string $english ): string {
		return 'en_US' === self::checkout_locale() ? $english : self::text( $english );
	}

	/** Dictionary text for this visitor. Only for responses that no page cache may keep. */
	public static function text( string $english ): string {
		static $strings = array();
		$code = self::current();
		if ( 'en' === $code ) { return $english; }
		if ( ! isset( $strings[ $code ] ) ) {
			$data             = json_decode( (string) file_get_contents( self::path( $code . '.json' ) ), true );
			$strings[ $code ] = is_array( $data['strings'] ?? null ) ? $data['strings'] : array();
		}
		return is_string( $strings[ $code ][ $english ] ?? null ) ? $strings[ $code ][ $english ] : $english;
	}

	/** Full-page messages (sign-in, download, checkout) have no theme and no page script, so they are translated here. */
	public static function die_handler( mixed $handler ): mixed {
		if ( ! is_callable( $handler ) || ! self::enabled() || ( is_admin() && 'admin-post.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) ) { return $handler; }
		return static function ( $message, $title = '', $args = array() ) use ( $handler ): void {
			$translate = static function ( mixed $text ): mixed {
				if ( ! is_string( $text ) || '' === $text ) { return $text; }
				// Only the text between tags changes. WordPress adds a "Please try again." link to some messages.
				return preg_replace_callback( '/(^|>)([^<]+)/', static function ( array $part ): string {
					$plain = wp_specialchars_decode( $part[2], ENT_QUOTES );
					$local = self::text( $plain );
					return $part[1] . ( $local === $plain ? $part[2] : esc_html( $local ) );
				}, $text ) ?? $text;
			};
			if ( is_array( $args ) && isset( $args['link_text'] ) ) { $args['link_text'] = $translate( $args['link_text'] ); }
			call_user_func( $handler, $translate( $message ), $translate( $title ), $args );
		};
	}

	private static function has_pack( string $locale ): bool {
		foreach ( array( WP_LANG_DIR . '/' . $locale, WP_LANG_DIR . '/plugins/woocommerce-' . $locale ) as $file ) {
			if ( ! is_readable( $file . '.mo' ) && ! is_readable( $file . '.l10n.php' ) ) { return false; }
		}
		return true;
	}

	private static function path( string $file ): string { return dirname( __DIR__ ) . '/data/language/' . $file; }

	/** Owner tools stay in English: their texts are not part of the public interface. */
	private static function applies(): bool {
		return self::enabled() && ! is_admin() && ! is_customize_preview() && ! isset( $_GET['tc_manage_configs'] );
	}

	public static function enqueue(): void {
		if ( ! self::applies() ) { return; }
		$base = plugins_url( '', TIMONCONFIGS_CORE_FILE );
		$files = array();
		foreach ( array_keys( self::LANGUAGES ) as $code ) {
			if ( 'en' === $code || ! is_readable( self::path( $code . '.json' ) ) ) { continue; }
			$files[ $code ] = add_query_arg( 'ver', TIMONCONFIGS_CORE_VERSION . '-' . filemtime( self::path( $code . '.json' ) ), $base . '/data/language/' . $code . '.json' );
		}
		wp_enqueue_script( 'timonconfigs-language', $base . '/assets/language.js', array(), TIMONCONFIGS_CORE_VERSION, false );
		$path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		wp_add_inline_script( 'timonconfigs-language', 'window.tcLanguage=' . wp_json_encode( array( 'endpoint' => rest_url( 'timonconfigs/v1/language' ), 'files' => $files, 'cookie' => self::COOKIE, 'path' => $path ?: '/' ) ) . ';', 'before' );
	}

	/** Texts are swapped while the page is still being parsed, so optimizers must not postpone this file. */
	public static function script_tag( string $tag, string $handle ): string {
		return 'timonconfigs-language' === $handle ? str_replace( '<script ', '<script data-no-optimize="1" data-no-defer="1" data-cfasync="false" ', $tag ) : $tag;
	}

	public static function render_switcher(): void {
		if ( ! self::applies() ) { return; }
		echo '<label class="tc-language" data-language-switcher hidden><span class="screen-reader-text">Language</span><select data-language-select translate="no">';
		foreach ( self::names() as $code => $name ) { echo '<option value="' . esc_attr( $code ) . '" lang="' . esc_attr( $code ) . '">' . esc_html( $name ) . '</option>'; }
		echo '</select></label>';
	}

	public static function schedule_packs(): void {
		if ( ! self::enabled() || ! current_user_can( 'install_languages' ) || wp_doing_ajax() ) { return; }
		$state = get_option( self::PACKS, array() );
		$state = is_array( $state ) ? $state : array();
		$missing = self::missing_packs();
		if ( ! $missing || ! class_exists( 'WooCommerce' ) || (int) ( $state['next'] ?? 0 ) > time() || wp_next_scheduled( self::HOOK ) ) { return; }
		wp_schedule_single_event( time() + 10, self::HOOK );
	}

	/** @return string[] Locales without a complete core and WooCommerce pack. */
	public static function missing_packs(): array {
		$missing = array();
		foreach ( self::LANGUAGES as $entry ) { if ( 'en_US' !== $entry[1] && ! self::has_pack( $entry[1] ) ) { $missing[] = $entry[1]; } }
		return $missing;
	}

	/** Official WordPress.org packs for core, WooCommerce and both payment plugins. The site language does not change. */
	public static function install_packs(): void {
		if ( ! wp_doing_cron() && ! current_user_can( 'install_languages' ) ) { return; }
		$locales = self::missing_packs();
		// Retry a failed or blocked download once a day at most.
		update_option( self::PACKS, array( 'next' => time() + DAY_IN_SECONDS, 'checked' => time() ), false );
		if ( ! $locales ) { return; }
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		if ( ! wp_can_install_language_pack() ) { return; }
		foreach ( $locales as $locale ) { wp_download_language_pack( $locale ); }
		// WordPress offers plugin packs only for installed core languages, so ask again now.
		wp_clean_plugins_cache();
		wp_update_plugins();
		$wanted  = array( 'woocommerce', 'woocommerce-gateway-stripe', 'woocommerce-paypal-payments' );
		$updates = array_values( array_filter( wp_get_translation_updates(), static fn( $update ): bool => is_object( $update ) && 'plugin' === ( $update->type ?? '' ) && in_array( $update->slug ?? '', $wanted, true ) && in_array( $update->language ?? '', $locales, true ) ) );
		if ( $updates ) { ( new Language_Pack_Upgrader( new Automatic_Upgrader_Skin() ) )->bulk_upgrade( $updates, array( 'clear_update_cache' => false ) ); }
	}

	public static function render_status(): void {
		if ( ! self::enabled() ) { return; }
		$missing = self::missing_packs();
		echo '<h2>Visitor language</h2><p>' . esc_html( 'Suggested from the visitor country: ' . implode( ', ', self::names() ) . '. Visitors can change it in the footer. Search engines and page cache keep the English version.' ) . '</p>';
		echo '<p>' . esc_html( $missing ? 'WooCommerce checkout uses English until these WordPress language packs are installed: ' . implode( ', ', $missing ) . '. The download is retried automatically once a day.' : 'All WooCommerce language packs are installed.' ) . '</p>';
	}
}
