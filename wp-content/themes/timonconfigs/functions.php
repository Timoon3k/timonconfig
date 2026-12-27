<?php
/**
 * TimonConfigs theme setup.
 *
 * @package TimonConfigs
 */

defined( 'ABSPATH' ) || exit;

define( 'TIMONCONFIGS_THEME_VERSION', '0.18.0' );

require_once get_template_directory() . '/inc/plans.php';
require_once get_template_directory() . '/inc/brand-assets.php';
require_once get_template_directory() . '/inc/winter.php';
require_once get_template_directory() . '/inc/payments.php';
require_once get_template_directory() . '/inc/customizer.php';
require_once get_template_directory() . '/inc/seo.php';
require_once get_template_directory() . '/inc/setup-notice.php';
if ( file_exists( get_template_directory() . '/inc/blocks.php' ) ) {
	require_once get_template_directory() . '/inc/blocks.php';
}

add_filter( 'wp_preload_resources', static function ( array $resources ): array {
	$resources[] = array( 'href' => get_template_directory_uri() . '/assets/fonts/inter-latin-wght-normal.woff2', 'as' => 'font', 'type' => 'font/woff2', 'crossorigin' => 'anonymous' );
	return $resources;
} );

add_action(
	'after_setup_theme',
	static function (): void {
		load_theme_textdomain( 'timonconfigs', get_template_directory() . '/languages' );
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'responsive-embeds' );
		add_theme_support( 'align-wide' );
		add_theme_support( 'custom-logo', array( 'height' => 64, 'width' => 260, 'flex-height' => true, 'flex-width' => true ) );
		add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
		add_theme_support( 'editor-styles' );
		add_theme_support( 'woocommerce' );
		add_editor_style( array( 'assets/css/editor.css', 'assets/css/main.css', 'assets/css/premium.css', 'assets/css/catalog.css', 'assets/css/media.css', 'assets/css/crimson.css' ) );
		register_nav_menus( array( 'primary' => __( 'Primary navigation', 'timonconfigs' ), 'footer' => __( 'Footer navigation', 'timonconfigs' ) ) );
	}
);

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		wp_enqueue_style( 'timonconfigs', get_template_directory_uri() . '/assets/css/main.css', array(), TIMONCONFIGS_THEME_VERSION );
		wp_enqueue_style( 'timonconfigs-premium', get_template_directory_uri() . '/assets/css/premium.css', array( 'timonconfigs' ), TIMONCONFIGS_THEME_VERSION );
		$crimson_dependencies = array( 'timonconfigs-premium' );
		foreach ( array( 'catalog', 'media', 'member', 'config-content', 'owner-editor', 'billing', 'woocommerce' ) as $stylesheet ) {
			if ( file_exists( get_template_directory() . '/assets/css/' . $stylesheet . '.css' ) ) {
				wp_enqueue_style( 'timonconfigs-' . $stylesheet, get_template_directory_uri() . '/assets/css/' . $stylesheet . '.css', array( 'timonconfigs-premium' ), TIMONCONFIGS_THEME_VERSION );
				$crimson_dependencies[] = 'timonconfigs-' . $stylesheet;
			}
		}
		wp_enqueue_style( 'timonconfigs-crimson', get_template_directory_uri() . '/assets/css/crimson.css', $crimson_dependencies, TIMONCONFIGS_THEME_VERSION );
		wp_enqueue_script( 'timonconfigs-hero-atmosphere', get_template_directory_uri() . '/assets/js/hero-atmosphere.js', array(), TIMONCONFIGS_THEME_VERSION, true );
		if ( isset( $_GET['tc_manage_configs'] ) ) { wp_enqueue_script( 'timonconfigs-owner-editor', get_template_directory_uri() . '/assets/js/owner-editor.js', array(), TIMONCONFIGS_THEME_VERSION, true ); }
		wp_enqueue_script( 'timonconfigs-config-content', get_template_directory_uri() . '/assets/js/config-content.js', array(), TIMONCONFIGS_THEME_VERSION, true );
		wp_enqueue_script( 'timonconfigs', get_template_directory_uri() . '/assets/js/main.js', array(), TIMONCONFIGS_THEME_VERSION, true );
	}
);

add_filter(
	'body_class',
	static function ( array $classes ): array {
		$classes[] = 'tc-site';
		if ( class_exists( 'TC_Member_Area' ) && TC_Member_Area::is_member_request() ) {
			$classes[] = 'tc-member-page';
			$classes[] = is_user_logged_in() ? 'tc-member-page--owner' : 'tc-member-page--guest';
		}
		return $classes;
	}
);

/** Device and game links share the catalogue's real public collection pages. */
function timonconfigs_collection_url( string $game, string $device ): string {
	if ( is_callable( array( 'TC_Collections', 'url' ) ) ) {
		$url = TC_Collections::url( $game, $device );
		if ( '' !== $url ) { return $url; }
	}
	return home_url( '/' . sanitize_title( $game ) . '-configs/#' . sanitize_title( $device ) );
}

/** Upgrade known local links at render time; authored unrelated destinations stay intact. */
function timonconfigs_collection_target( string $url ): string {
	$parts = wp_parse_url( $url );
	$site = wp_parse_url( home_url( '/' ) );
	if ( ! is_array( $parts ) || ! is_array( $site ) || ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) { return $url; }
	if ( isset( $parts['host'] ) && ( strtolower( $parts['host'] ) !== strtolower( $site['host'] ?? '' ) || (int) ( $parts['port'] ?? 0 ) !== (int) ( $site['port'] ?? 0 ) ) ) { return $url; }
	if ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) { return $url; }
	$device = $parts['fragment'] ?? '';
	if ( ! in_array( $device, array( 'xim-matrix', 'cronus-zen' ), true ) ) { return $url; }
	$base_path = trailingslashit( $site['path'] ?? '/' );
	$path = $parts['path'] ?? '';
	if ( ! str_starts_with( $path, $base_path ) ) { return $url; }
	$path = substr( $path, strlen( $base_path ) );
	if ( ! preg_match( '/^([a-z0-9-]+)-configs\/?$/D', $path, $matches ) ) { return $url; }
	$games = is_callable( array( 'TC_Catalog', 'game_definitions' ) ) ? TC_Catalog::game_definitions() : array();
	if ( ! isset( $games[ $matches[1] ] ) ) { return $url; }
	$target = timonconfigs_collection_url( $matches[1], $device );
	if ( ! empty( $parts['query'] ) ) {
		$query = array(); wp_parse_str( $parts['query'], $query );
		$target = add_query_arg( $query, $target );
	}
	return $target;
}

add_filter( 'nav_menu_link_attributes', static function ( array $attributes ): array {
	if ( isset( $attributes['href'] ) && is_string( $attributes['href'] ) ) { $attributes['href'] = timonconfigs_collection_target( $attributes['href'] ); }
	return $attributes;
} );

add_filter( 'render_block', static function ( string $content ): string {
	if ( ! str_contains( $content, '-configs/' ) || ! str_contains( $content, '#' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) { return $content; }
	$tags = new WP_HTML_Tag_Processor( $content );
	while ( $tags->next_tag( array( 'tag_name' => 'A' ) ) ) {
		$href = $tags->get_attribute( 'href' );
		if ( is_string( $href ) ) { $tags->set_attribute( 'href', timonconfigs_collection_target( $href ) ); }
	}
	return $tags->get_updated_html();
} );

/**
 * Build the canonical URL for the current public view.
 */
function timonconfigs_canonical_url(): string {
	if ( is_404() ) {
		return '';
	}
	if ( is_search() ) {
		return (string) get_search_link();
	}
	if ( is_singular() ) {
		$url = (string) get_permalink( get_queried_object_id() );
		if ( is_callable( array( 'TC_Collections', 'current' ) ) && TC_Collections::current() ) {
			return TC_Collections::canonical_url();
		}
		$page = max( 1, (int) get_query_var( 'page' ) );
		return $page > 1 ? trailingslashit( $url ) . $page . '/' : $url;
	}

	if ( is_post_type_archive( 'tc_config' ) ) {
		$base = (string) get_post_type_archive_link( 'tc_config' );
	} elseif ( is_tax( array( 'tc_game', 'tc_device', 'tc_platform' ) ) ) {
		$link = get_term_link( get_queried_object() );
		$base = is_wp_error( $link ) ? home_url( '/' ) : $link;
	} else {
		$base = home_url( '/' );
	}

	$paged = max( 1, (int) get_query_var( 'paged' ) );
	return $paged > 1 ? trailingslashit( $base ) . 'page/' . $paged . '/' : $base;
}

/**
 * Return a concise page-specific description for the built-in SEO fallback.
 */
function timonconfigs_meta_description(): string {
	return timonconfigs_seo_description();
}

/**
 * Breadcrumb items shared by visible navigation and structured data.
 *
 * @return array<int, array{name:string,url:string}>
 */
function timonconfigs_breadcrumb_items(): array {
	$items = array( array( 'name' => 'Home', 'url' => home_url( '/' ) ) );
	$collection = is_callable( array( 'TC_Collections', 'current' ) ) ? TC_Collections::current() : null;

	if ( $collection ) {
		$items[] = array( 'name' => 'Configs', 'url' => (string) get_post_type_archive_link( 'tc_config' ) );
		if ( ( $collection['game_term'] ?? null ) instanceof WP_Term ) {
			$link = get_term_link( $collection['game_term'] );
			if ( ! is_wp_error( $link ) ) { $items[] = array( 'name' => $collection['game_term']->name, 'url' => $link ); }
		}
		$items[] = array( 'name' => get_the_title( get_queried_object_id() ), 'url' => (string) get_permalink( get_queried_object_id() ) );
	} elseif ( is_post_type_archive( 'tc_config' ) ) {
		$items[] = array( 'name' => 'Configs', 'url' => (string) get_post_type_archive_link( 'tc_config' ) );
	} elseif ( is_tax( array( 'tc_game', 'tc_device', 'tc_platform' ) ) ) {
		$items[] = array( 'name' => 'Configs', 'url' => (string) get_post_type_archive_link( 'tc_config' ) );
		$items[] = array( 'name' => single_term_title( '', false ), 'url' => timonconfigs_canonical_url() );
	} elseif ( is_singular( 'tc_config' ) ) {
		$items[] = array( 'name' => 'Configs', 'url' => (string) get_post_type_archive_link( 'tc_config' ) );
		$items[] = array( 'name' => get_the_title(), 'url' => (string) get_permalink() );
	} elseif ( is_page() && ! is_front_page() ) {
		$items[] = array( 'name' => get_the_title(), 'url' => (string) get_permalink() );
	}

	return $items;
}

function timonconfigs_breadcrumbs(): void {
	$items = timonconfigs_breadcrumb_items();
	if ( count( $items ) < 2 ) {
		return;
	}
	?>
	<nav class="tc-breadcrumbs" aria-label="Breadcrumb"><ol>
		<?php foreach ( $items as $index => $item ) : ?>
			<li><?php if ( $index < count( $items ) - 1 ) : ?><a href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['name'] ); ?></a><?php else : ?><span aria-current="page"><?php echo esc_html( $item['name'] ); ?></span><?php endif; ?></li>
		<?php endforeach; ?>
	</ol></nav>
	<?php
}

function timonconfigs_plan_url( string $plan ): string {
	if ( function_exists( 'timonconfigs_checkout_url' ) ) {
		$url = timonconfigs_checkout_url( $plan );
		if ( '' !== $url ) {
			return $url;
		}
	}

	return home_url( '/pricing/' );
}

/** Public amounts share the billing catalogue; saved theme prices never set a charge. */
function timonconfigs_display_price( string $plan ): string {
	if ( 'free' === $plan ) { return '€0'; }
	if ( is_callable( array( 'TC_Woo_Bridge', 'display_price' ) ) ) { return TC_Woo_Bridge::display_price( $plan ); }
	return 'lifetime' === $plan ? '€80' : '';
}

/** Whether new website payments are enabled in the current environment. */
function timonconfigs_direct_billing(): bool {
	return is_callable( array( 'TC_Woo_Bridge', 'checkout_ready' ) ) && TC_Woo_Bridge::checkout_ready();
}

/** Keep the community CTA visible while pointing to honest contact guidance until configured. */
function timonconfigs_community_url(): string {
	$url = (string) get_theme_mod( 'timonconfigs_discord_url', '' );
	return $url ?: 'https://discord.gg/RyvzSqrF6';
}

/**
 * FAQ entries from the editor, with factual defaults for a fresh install.
 *
 * @return array<int, array{question:string,answer:string}>
 */
function timonconfigs_faq_items(): array {
	$posts = get_posts( array( 'post_type' => 'tc_faq', 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => array( 'menu_order' => 'ASC', 'date' => 'ASC' ) ) );
	if ( $posts ) {
		return array_map(
			static fn( WP_Post $post ): array => array( 'question' => get_the_title( $post ), 'answer' => apply_filters( 'the_content', $post->post_content ) ),
			$posts
		);
	}
	return array(
		array( 'question' => 'How do I receive my configs?', 'answer' => 'Browse the free configs or get VIP Lifetime. Sign in with Discord, review the license terms, then pay once with Stripe, a debit card or PayPal. Your account shows verified payment and Discord access status.' ),
		array( 'question' => 'Do I need a Cronus Zen or XIM Matrix?', 'answer' => 'Yes. Each configuration lists its supported device, input method, and platform. Check these details before you buy.' ),
		array( 'question' => 'Which games are supported?', 'answer' => 'Apex Legends is the current flagship collection. Additional releases appear only when their compatibility details are ready.' ),
		array( 'question' => 'What does VIP Lifetime include?', 'answer' => sprintf( 'A one-time %s license with access and updates defined by the Lifetime terms presented at checkout.', timonconfigs_display_price( 'lifetime' ) ) ),
		array( 'question' => 'Do you offer refunds?', 'answer' => 'Review the Refund Policy for digital access and support. Statutory consumer rights remain unaffected.' ),
	);
}

/** Render accessible FAQ disclosure rows. */
function timonconfigs_render_faqs( ?int $limit = null ): void {
	$items = timonconfigs_faq_items();
	$items = null === $limit ? $items : array_slice( $items, 0, $limit );
	foreach ( $items as $item ) {
		echo '<details><summary>' . esc_html( $item['question'] ) . '</summary><div class="tc-faq-answer">' . wp_kses_post( $item['answer'] ) . '</div></details>';
	}
}

/** Published community feedback; layout samples never appear as testimonials. */
function timonconfigs_review_items(): array {
	$posts = get_posts( array(
		'post_type' => 'tc_review', 'post_status' => 'publish', 'posts_per_page' => 50,
		'orderby' => array( 'menu_order' => 'ASC', 'date' => 'DESC' ),
		'meta_query' => array( 'relation' => 'OR', array( 'key' => 'tc_review_demo', 'compare' => 'NOT EXISTS' ), array( 'key' => 'tc_review_demo', 'value' => '1', 'compare' => '!=' ) ),
	) );
	$reviews = array();
	foreach ( $posts as $post ) {
		$message = get_post_meta( $post->ID, '_tc_vouch_message_id', true );
		$imported = is_string( $message ) && '' !== $message;
		$source = '';
		$date = get_post_time( DATE_ATOM, true, $post );
		$date_label = get_post_time( 'Y-m-d', true, $post );
		if ( $imported ) {
			$managed_hash = get_post_meta( $post->ID, '_tc_vouch_managed_hash', true );
			if ( get_post_meta( $post->ID, '_tc_vouch_hidden', true ) || get_post_meta( $post->ID, '_tc_vouch_deleted', true ) || ! is_string( $managed_hash ) || ! hash_equals( $managed_hash, hash( 'sha256', $post->post_title . "\n" . $post->post_content ) ) ) { continue; }
			$guild = get_post_meta( $post->ID, '_tc_vouch_guild_id', true );
			$channel = get_post_meta( $post->ID, '_tc_vouch_channel_id', true );
			$valid_id = static fn( mixed $id ): bool => is_string( $id ) && 1 === preg_match( '/^[1-9][0-9]{16,19}$/D', $id );
			if ( $valid_id( $guild ) && $valid_id( $channel ) && $valid_id( $message ) ) { $source = 'https://discord.com/channels/' . $guild . '/' . $channel . '/' . $message; }
			if ( ! $source ) { continue; }
			$timestamp = get_post_meta( $post->ID, '_tc_vouch_timestamp', true );
			if ( ! is_string( $timestamp ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $timestamp ) ) { continue; }
			try {
				$source_date = new DateTimeImmutable( $timestamp );
				$errors = DateTimeImmutable::getLastErrors();
				if ( $errors && ( $errors['warning_count'] || $errors['error_count'] ) ) { continue; }
				$date = $source_date->format( DATE_ATOM ); $date_label = $source_date->format( 'Y-m-d' );
			} catch ( Exception $error ) { continue; }
		}
		$reviews[] = array(
			'name' => get_the_title( $post ),
			// The importer stores escaped text; never execute its WordPress shortcodes or blocks.
			'quote' => $imported ? wpautop( $post->post_content ) : apply_filters( 'the_content', $post->post_content ),
			'config' => (string) get_post_meta( $post->ID, 'tc_review_config', true ),
			'rating' => $imported ? 0 : min( 5, max( 0, (int) get_post_meta( $post->ID, 'tc_review_rating', true ) ) ),
			'demo' => false, 'image' => (string) get_the_post_thumbnail_url( $post, 'thumbnail' ),
			'source_url' => $source, 'source_label' => $source ? 'View original on Discord' : '',
			'date' => $date, 'date_label' => $date_label,
		);
	}
	return $reviews;
}

function timonconfigs_icon( string $name ): string {
	$icons = array(
		'arrow' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="M4 10h11M11 5l5 5-5 5"/></svg>',
		'check' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="m4 10 4 4 8-8"/></svg>',
		'play'  => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="m7 5 8 5-8 5Z"/></svg>',
		'discord' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="M7 5 4 6 2 15l4 2 1-2m6-10 3 1 2 9-4 2-1-2M6 14c3 1 5 1 8 0"/><circle cx="7" cy="10" r="1"/><circle cx="13" cy="10" r="1"/></svg>',
		'x' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="M3 3h4l10 14h-4ZM17 3 3 17"/></svg>',
		'youtube' => '<svg aria-hidden="true" viewBox="0 0 20 20"><rect x="1" y="4" width="18" height="12" rx="4"/><path d="m8 7 5 3-5 3Z"/></svg>',
		'instagram' => '<svg aria-hidden="true" viewBox="0 0 20 20"><rect x="2" y="2" width="16" height="16" rx="4"/><circle cx="10" cy="10" r="4"/><path d="M14 5h1"/></svg>',
		'bolt' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="m11 2-7 9h5l-1 7 8-10h-5Z"/></svg>',
		'refresh' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="M16 6a7 7 0 1 0 1 7M16 2v5h-5"/></svg>',
		'shield' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="m10 2 7 3v5c0 4-4 7-7 8-3-1-7-4-7-8V5Z"/><path d="m6 10 3 3 5-6"/></svg>',
		'users' => '<svg aria-hidden="true" viewBox="0 0 20 20"><circle cx="7" cy="6" r="3"/><path d="M1 18v-3a6 6 0 0 1 12 0v3M14 3a3 3 0 0 1 0 6m1 3a5 5 0 0 1 4 5"/></svg>',
		'crosshair' => '<svg aria-hidden="true" viewBox="0 0 20 20"><circle cx="10" cy="10" r="7"/><circle cx="10" cy="10" r="3"/><path d="M10 0v4m0 12v4M0 10h4m12 0h4"/></svg>',
		'download' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="M10 2v11m-4-4 4 4 4-4M3 13v5h14v-5"/></svg>',
		'search' => '<svg aria-hidden="true" viewBox="0 0 20 20"><circle cx="8" cy="8" r="5.5"/><path d="m12 12 6 6"/></svg>',
		'settings' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="m8 2 4 0 1 3 3 1 2 4-2 3-1 3-4 2-3-2-3-1-2-4 2-3 1-3Z"/><circle cx="10" cy="10" r="3"/></svg>',
		'gamepad' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="M6 5h8c3 0 5 9 3 11-2 1-4-3-5-3H8c-1 0-3 4-5 3C1 14 3 5 6 5Z"/><path d="M5 9h4M7 7v4m6-2h1m1 2h1"/></svg>',
		'crown' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="m2 5 4 4 4-6 4 6 4-4-2 11H4Zm2 13h12"/></svg>',
		'gift' => '<svg aria-hidden="true" viewBox="0 0 20 20"><path d="M2 8h16v4H2Zm2 4v6h12v-6M10 8v10"/><path d="M10 8C2 8 3 1 7 3l3 5c8 0 7-7 3-5Z"/></svg>',
		'menu'  => '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></svg>',
	);
	return $icons[ $name ] ?? '';
}


/** Dedicated classic WooCommerce VIP checkout instead of the generic Checkout Block. */
add_filter( 'template_include', static function ( string $template ): string {
    if ( ! function_exists( 'wc_get_page_id' ) || ! is_page( wc_get_page_id( 'checkout' ) ) ) { return $template; }
    if ( function_exists( 'is_wc_endpoint_url' ) && ( is_wc_endpoint_url( 'order-pay' ) || is_wc_endpoint_url( 'order-received' ) ) ) { return $template; }
    $custom = get_template_directory() . '/page-tc-vip-checkout.php';
    return is_file( $custom ) ? $custom : $template;
}, 99 );

add_action( 'wp_enqueue_scripts', static function (): void {
    if ( function_exists( 'wc_get_page_id' ) && is_page( wc_get_page_id( 'checkout' ) ) ) {
        wp_enqueue_style( 'timonconfigs-checkout', get_template_directory_uri() . '/assets/css/checkout-premium.css', array( 'timonconfigs-woocommerce' ), TIMONCONFIGS_THEME_VERSION );
    }
}, 50 );
