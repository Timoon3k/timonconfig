<?php
/** Disposable localhost WordPress: visitor language detection, dictionaries and mocked language packs. */
defined( 'ABSPATH' ) || exit;
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) { throw new RuntimeException( 'Disposable localhost WordPress is required.' ); }
if ( ! class_exists( 'TC_Language' ) ) { throw new RuntimeException( 'Activate TimonConfigs Core.' ); }

$checks = 0;
$assert = static function ( bool $ok, string $message ) use ( &$checks ): void { if ( ! $ok ) { throw new RuntimeException( 'Visitor language: ' . $message ); } ++$checks; };
$old_server = $_SERVER; $old_cookie = $_COOKIE; $old_user = get_current_user_id();
$packs = get_option( 'timonconfigs_language_packs', null );
$visit = static function ( array $server, array $cookie = array() ) use ( $old_server ): string {
	$_SERVER = array_merge( array_diff_key( $old_server, array_flip( array( 'HTTP_ACCEPT_LANGUAGE', 'HTTP_CF_IPCOUNTRY', 'HTTP_X_FORWARDED_FOR' ) ) ), array( 'REMOTE_ADDR' => '127.0.0.1' ), $server );
	$_COOKIE = $cookie;
	return TC_Language::current();
};
$requests = array(); $written = array(); $fixture = sys_get_temp_dir() . '/tc-language-' . bin2hex( random_bytes( 6 ) );
$http = static function ( $pre, $args, $url ) use ( &$requests, $fixture ) {
	$requests[] = $url; $host = wp_parse_url( $url, PHP_URL_HOST ); $body = '{}';
	if ( ! in_array( $host, array( 'api.wordpress.org', 'downloads.wordpress.org' ), true ) ) { throw new RuntimeException( 'Unexpected outbound request blocked: ' . $host ); }
	if ( str_contains( $url, '/translations/core/' ) ) {
		$body = wp_json_encode( array( 'translations' => array( array( 'language' => 'nl_NL', 'version' => '6.8', 'updated' => '2026-01-01 00:00:00', 'english_name' => 'Dutch', 'native_name' => 'Nederlands', 'package' => 'https://downloads.wordpress.org/translation/core/fixture/nl_NL.zip', 'iso' => array( 'nl' ), 'strings' => array( 'continue' => 'Doorgaan' ) ) ) ) );
	} elseif ( str_contains( $url, '/plugins/update-check/' ) ) {
		$row  = array( 'type' => 'plugin', 'language' => 'nl_NL', 'version' => '1.0', 'updated' => '2026-01-01 00:00:00', 'autoupdate' => true );
		$body = wp_json_encode( array( 'plugins' => array(), 'no_update' => array(), 'translations' => array( $row + array( 'slug' => 'woocommerce', 'package' => 'https://downloads.wordpress.org/translation/plugin/woocommerce/1.0/nl_NL.zip' ), $row + array( 'slug' => 'unrelated-plugin', 'package' => 'https://downloads.wordpress.org/translation/plugin/unrelated-plugin/1.0/nl_NL.zip' ) ) ) );
	} elseif ( 'downloads.wordpress.org' === $host ) {
		$name = str_contains( $url, '/plugin/woocommerce/' ) ? 'woocommerce-nl_NL' : ( str_contains( $url, '/core/' ) ? 'nl_NL' : 'unrelated-plugin-nl_NL' );
		copy( $fixture . '/' . $name . '.zip', $args['filename'] ); $body = '';
	}
	return array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => $args['filename'] ?? null );
};
try {
	// Country tables.
	foreach ( array( '5.172.255.1' => 'PL', '80.67.169.12' => 'FR', '8.8.8.8' => 'US', '2001:4860:4860::8888' => 'US', '::ffff:5.172.255.1' => 'PL', '' => '', 'not-an-address' => '', '0.0.0.0' => '' ) as $address => $country ) {
		$assert( $country === TC_Language::country_of( (string) $address ), 'The bundled table resolves ' . ( $address ?: 'an empty address' ) . '.' );
	}
	// Suggestion rules.
	$assert( 'pl' === $visit( array( 'HTTP_X_FORWARDED_FOR' => '10.0.0.4, 5.172.255.1' ) ), 'A visitor from Poland gets Polish behind a proxy.' );
	$assert( 'pl' === $visit( array( 'HTTP_CF_IPCOUNTRY' => 'PL', 'HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9' ) ), 'The country decides before the browser language.' );
	$assert( 'fr' === $visit( array( 'HTTP_CF_IPCOUNTRY' => 'CH', 'HTTP_ACCEPT_LANGUAGE' => 'fr-CH,fr;q=0.9,de;q=0.5' ) ), 'In a multilingual country the browser order picks among its languages.' );
	$assert( 'de' === $visit( array( 'HTTP_CF_IPCOUNTRY' => 'CH', 'HTTP_ACCEPT_LANGUAGE' => 'ja' ) ), 'A multilingual country has a fixed default.' );
	$assert( 'en' === $visit( array( 'HTTP_CF_IPCOUNTRY' => 'US' ) ), 'An English-speaking country keeps English.' );
	$assert( 'es' === $visit( array( 'HTTP_CF_IPCOUNTRY' => 'JP', 'HTTP_ACCEPT_LANGUAGE' => 'ja,es;q=0.8,de;q=0.4' ) ), 'A country without its own dictionary falls back to the browser languages.' );
	$assert( 'en' === $visit( array() ), 'Nothing known means English.' );
	$assert( 'de' === $visit( array( 'HTTP_CF_IPCOUNTRY' => 'PL' ), array( TC_Language::COOKIE => 'de' ) ), 'The visitor\'s own choice wins over the country.' );
	$assert( 'pl' === $visit( array( 'HTTP_CF_IPCOUNTRY' => 'PL' ), array( TC_Language::COOKIE => '../xx' ) ), 'An invalid stored value is ignored.' );
	$_COOKIE = array(); $response = rest_do_request( new WP_REST_Request( 'GET', '/timonconfigs/v1/language' ) );
	$assert( 200 === $response->get_status() && array( 'language' => 'pl' ) === $response->get_data(), 'The public endpoint returns only a language code.' );
	$assert( str_contains( $response->get_headers()['Cache-Control'] ?? '', 'no-store' ), 'The per-visitor answer may not be cached.' );

	// Dictionaries.
	$names = TC_Language::names(); $keys = null; $directory = dirname( TIMONCONFIGS_CORE_FILE ) . '/data/language/';
	$countries = json_decode( (string) file_get_contents( $directory . 'countries.json' ), true );
	foreach ( $countries as $country => $languages ) { $assert( 1 === preg_match( '/^[A-Z]{2}$/D', (string) $country ) && $languages && ! array_diff( $languages, array_keys( $names ) ), 'Country map entry: ' . $country ); }
	foreach ( array_diff( array_keys( $names ), array( 'en' ) ) as $code ) {
		$data = json_decode( (string) file_get_contents( $directory . $code . '.json' ), true );
		$assert( is_array( $data ) && count( $data['strings'] ) > 500 && $data['patterns'], 'The dictionary is complete: ' . $code );
		$keys ??= array_keys( $data['strings'] );
		$assert( $keys === array_keys( $data['strings'] ), 'Every language translates the same texts: ' . $code );
		foreach ( $data['strings'] as $english => $translated ) {
			$assert( is_string( $translated ) && '' !== trim( $translated ) && ! str_contains( $translated, '<' ), $code . ': plain text for ' . $english );
			$assert( ! preg_match( '/\bmonthly\b|29[.,]99|per month/i', $english . ' ' . $translated ), $code . ': no offer of the retired subscription in ' . $english );
		}
		foreach ( $data['patterns'] as $pattern ) {
			$groups = preg_match_all( '/(?<!\\\\)\((?!\?)/', $pattern[0] ); $used = preg_match_all( '/\$(\d)/', $pattern[1], $match );
			$assert( false !== @preg_match( '/' . str_replace( '/', '\/', $pattern[0] ) . '/u', '' ) && $used === $groups, $code . ': pattern keeps every captured value: ' . $pattern[0] );
		}
	}

	// Every visitor message in the code has a dictionary entry, so no page mixes two languages.
	$source = static fn( string $file ): string => (string) file_get_contents( dirname( TIMONCONFIGS_CORE_FILE ) . '/includes/class-tc-' . $file . '.php' );
	$wanted = array();
	foreach ( array( 'discord', 'woocommerce', 'checkout' ) as $file ) {
		preg_match_all( "/wp_die\(\s*'([^']+)'(?:,\s*'([^']+)')?/", $source( $file ), $match ); $wanted = array_merge( $wanted, $match[1], $match[2] );
	}
	preg_match_all( "/\\\$details\['(?:label|message)'\] = '([^']+)'/", $source( 'catalog' ), $match ); $wanted = array_merge( $wanted, $match[1] );
	$wanted = array_diff( array_filter( $wanted ), array( 'Not authorized.' ) ); $assert( count( $wanted ) > 25, 'Visitor messages were found in the code.' );
	foreach ( $wanted as $text ) { $assert( in_array( $text, $keys, true ), 'A visitor message has no translation: ' . $text ); }

	// Full-page messages.
	$sent = array(); $handler = static function ( $message, $title, $args ) use ( &$sent ): void { $sent = array( $message, $title, $args['link_text'] ?? '' ); };
	$die  = static function ( string $code, string $message ) use ( $visit, $handler, &$sent ): array { $visit( array(), array( TC_Language::COOKIE => $code ) ); ( TC_Language::die_handler( $handler ) )( $message, 'Download unavailable', array( 'link_text' => 'Open your account' ) ); return $sent; };
	$assert( array( 'Zaloguj się.', 'Pobieranie niedostępne', 'Otwórz swoje konto' ) === $die( 'pl', 'Please sign in.' ), 'A full-page message, its title and link follow the visitor language.' );
	$assert( array( 'Please sign in.', 'Download unavailable', 'Open your account' ) === $die( 'en', 'Please sign in.' ), 'English messages stay as written.' );
	$assert( 'Dieser Link ist abgelaufen.</p><p><a href="https://example.com/?a=1&#038;b=2">Versuch es noch einmal.</a>' === $die( 'de', 'The link you followed has expired.</p><p><a href="https://example.com/?a=1&#038;b=2">Please try again.</a>' )[0], 'Markup and addresses inside a message stay unchanged.' );
	$assert( 'Unknown &lt;b&gt; text' === $die( 'pl', 'Unknown &lt;b&gt; text' )[0], 'Unknown text is passed through without decoding.' );

	// Front end.
	ob_start(); TC_Language::render_switcher(); $switcher = (string) ob_get_clean();
	$assert( count( $names ) === substr_count( $switcher, '<option ' ) && str_contains( $switcher, ' hidden' ), 'The switcher lists every language and stays hidden without JavaScript.' );
	TC_Language::enqueue(); $script = wp_scripts()->registered['timonconfigs-language'] ?? null;
	$assert( $script && 7 === substr_count( wp_json_encode( $script->extra['before'] ), 'data\\\\\\/language' ), 'The page script receives the seven dictionary addresses.' );

	// Official packs, delivered by a mocked WordPress.org.
	if ( class_exists( 'WooCommerce' ) && in_array( 'nl_NL', TC_Language::missing_packs(), true ) && ! file_exists( WP_LANG_DIR . '/nl_NL.mo' ) ) {
		mkdir( $fixture );
		foreach ( array( 'nl_NL', 'woocommerce-nl_NL', 'unrelated-plugin-nl_NL' ) as $name ) {
			$zip = new ZipArchive(); $zip->open( $fixture . '/' . $name . '.zip', ZipArchive::CREATE );
			$zip->addFromString( $name . '.po', "msgid \"\"\nmsgstr \"Language: nl_NL\\n\"\n" ); $zip->addFromString( $name . '.mo', pack( 'V7', 0x950412de, 0, 0, 28, 28, 0, 28 ) ); $zip->close();
		}
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) ); wp_set_current_user( (int) $admins[0] );
		$site_locale = get_locale(); add_filter( 'pre_http_request', $http, 1, 3 ); delete_site_transient( 'available_translations' );
		$written = array( WP_LANG_DIR . '/nl_NL', WP_LANG_DIR . '/plugins/woocommerce-nl_NL' );
		ob_start(); TC_Language::install_packs(); ob_end_clean();
		$assert( ! in_array( 'nl_NL', TC_Language::missing_packs(), true ), 'A complete core and WooCommerce pack becomes available.' );
		$assert( ! file_exists( WP_LANG_DIR . '/plugins/unrelated-plugin-nl_NL.mo' ), 'Translations of unrelated plugins are not installed.' );
		$assert( $site_locale === get_locale(), 'Installing packs does not change the site language.' );
		$assert( (int) ( get_option( 'timonconfigs_language_packs' )['next'] ?? 0 ) > time() + HOUR_IN_SECONDS, 'A blocked download is not retried on every page view.' );
		$assert( 'nl' === $visit( array( 'HTTP_CF_IPCOUNTRY' => 'NL' ) ) && 'nl_NL' === TC_Language::checkout_locale(), 'Checkout uses the installed WooCommerce language.' );
	}
	WP_CLI::success( "Visitor language: $checks assertions; bundled country tables, dictionaries and mocked WordPress.org packs." );
} finally {
	remove_filter( 'pre_http_request', $http, 1 ); delete_site_transient( 'available_translations' ); delete_site_transient( 'update_plugins' );
	foreach ( $written as $base ) { foreach ( array( '.po', '.mo', '.l10n.php' ) as $extension ) { if ( is_file( $base . $extension ) ) { unlink( $base . $extension ); } } }
	if ( is_dir( $fixture ) ) { array_map( 'unlink', glob( $fixture . '/*.zip' ) ?: array() ); rmdir( $fixture ); }
	null === $packs ? delete_option( 'timonconfigs_language_packs' ) : update_option( 'timonconfigs_language_packs', $packs, false );
	$_SERVER = $old_server; $_COOKIE = $old_cookie; wp_set_current_user( $old_user );
}
