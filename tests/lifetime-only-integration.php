<?php
/** Disposable localhost WordPress: one-time move to the single VIP Lifetime package. Rolled back at the end. */
defined( 'ABSPATH' ) || exit;
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) { throw new RuntimeException( 'Disposable localhost WordPress is required.' ); }
if ( ! class_exists( 'TC_Lifetime_Release' ) ) { throw new RuntimeException( 'Activate TimonConfigs Core.' ); }

global $wpdb;
$checks = 0; $requests = 0; $purged = 0; $old_user = get_current_user_id(); $old_method = $_SERVER['REQUEST_METHOD'] ?? null;
$assert = static function ( bool $ok, string $message ) use ( &$checks ): void { if ( ! $ok ) { throw new RuntimeException( 'Lifetime only: ' . $message ); } ++$checks; };
$must = static function ( mixed $value ): int { if ( is_wp_error( $value ) || ! $value ) { throw new RuntimeException( 'Fixture failed: ' . ( is_wp_error( $value ) ? $value->get_error_code() : 'empty' ) ); } return (int) $value; };
$no_http = static function () use ( &$requests ): WP_Error { ++$requests; return new WP_Error( 'offline', 'No external requests.' ); };
$count_purge = static function () use ( &$purged ): void { ++$purged; };
$page = static function ( string $slug, string $content, string $type = 'page', string $title = '' ) use ( $must ): int {
	$existing = get_page_by_path( $slug, OBJECT, $type );
	return $must( wp_insert_post( wp_slash( array( 'ID' => $existing ? $existing->ID : 0, 'post_type' => $type, 'post_name' => $slug, 'post_title' => $title ?: $slug, 'post_content' => $content, 'post_status' => 'publish' ) ), true ) );
};
add_filter( 'pre_http_request', $no_http, 1 ); add_action( 'litespeed_purge_all', $count_purge );
$wpdb->query( 'START TRANSACTION' );
try {
	$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) ); $admin = $must( $admins[0] ?? 0 );
	$member = $must( wp_insert_user( array( 'user_login' => 'tc_lifetime_' . bin2hex( random_bytes( 5 ) ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) ) );

	// Wording detection.
	foreach ( array( 'VIP Monthly', '€29.99 / month', '29,99 €', 'recurring payment', 'your subscription', 'pakiet miesięczny', 'abonament' ) as $text ) { $assert( TC_Lifetime_Release::mentions_retired( $text ), 'Recognised as the old offer: ' . $text ); }
	foreach ( array( 'VIP Lifetime', 'We play every month.', 'One payment of €80', '', null, array( 'monthly' ) ) as $text ) { $assert( ! TC_Lifetime_Release::mentions_retired( $text ), 'Not the old offer: ' . wp_json_encode( $text ) ); }

	// An older site.
	delete_option( 'timonconfigs_lifetime_release' ); delete_option( 'timonconfigs_lifetime_release_backup' );
	$retired  = $page( 'vip-monthly', '<!-- wp:paragraph --><p>VIP Monthly is a recurring plan.</p><!-- /wp:paragraph -->' );
	$faq_page = $page( 'faq', '<!-- wp:paragraph --><p>Find answers about supported devices, compatibility, membership access, checkout, and support. Check each configuration’s listed requirements before choosing a plan.</p><!-- /wp:paragraph -->' );
	$authored = $page( 'tc-lifetime-authored', '<!-- wp:paragraph --><p>I wrote this about the monthly plan myself.</p><!-- /wp:paragraph -->' );
	$neutral  = $page( 'tc-lifetime-neutral', '<!-- wp:paragraph --><p>We play every month.</p><!-- /wp:paragraph -->' );
	$old_faq  = $must( wp_insert_post( array( 'post_type' => 'tc_faq', 'post_status' => 'publish', 'post_title' => 'How do I cancel VIP Monthly?', 'post_content' => 'Use Cancel Auto-Renewal.' ), true ) );
	$kept_faq = $must( wp_insert_post( array( 'post_type' => 'tc_faq', 'post_status' => 'publish', 'post_title' => 'What do I get?', 'post_content' => 'Free, Monthly, and Lifetime options with clear terms.' ), true ) );
	$config   = $must( wp_insert_post( array( 'post_type' => 'tc_config', 'post_status' => 'publish', 'post_title' => 'LOCAL older VIP release', 'meta_input' => array( 'tc_tier' => 'monthly', 'tc_release_status' => 'available' ) ), true ) );
	update_post_meta( $neutral, 'tc_seo_description', 'Compare VIP Monthly billing.' ); update_post_meta( $authored, 'tc_seo_title', 'My own title' );
	$menu = $must( wp_create_nav_menu( 'LOCAL lifetime menu ' . bin2hex( random_bytes( 4 ) ) ) );
	$link = static fn( array $item ): int => $must( wp_update_nav_menu_item( $menu, 0, $item + array( 'menu-item-status' => 'publish' ) ) );
	$parent   = $link( array( 'menu-item-title' => 'VIP Monthly', 'menu-item-url' => home_url( '/vip-monthly/' ) ) );
	$child    = $link( array( 'menu-item-title' => 'Child', 'menu-item-url' => home_url( '/faq/' ), 'menu-item-parent-id' => $parent ) );
	$paged    = $link( array( 'menu-item-title' => 'Plan page', 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $retired ) );
	$external = $link( array( 'menu-item-title' => 'Elsewhere', 'menu-item-url' => 'https://example.com/vip-monthly/' ) );
	set_theme_mod( 'timonconfigs_plan_monthly_name', 'VIP Monthly' ); set_theme_mod( 'timonconfigs_featured_plan', 'monthly' ); set_theme_mod( 'timonconfigs_plan_lifetime_name', 'VIP Lifetime' );
	$discord = get_option( 'timonconfigs_discord' ); $woo = get_option( 'timonconfigs_woo' );

	// Only an administrator page view applies it.
	$_SERVER['REQUEST_METHOD'] = 'GET'; wp_set_current_user( $member ); TC_Lifetime_Release::maybe_apply();
	$assert( 'publish' === get_post_status( $retired ) && false === get_option( 'timonconfigs_lifetime_release' ), 'A member cannot start the change.' );
	wp_set_current_user( $admin ); $_SERVER['REQUEST_METHOD'] = 'POST'; TC_Lifetime_Release::maybe_apply();
	$assert( 'publish' === get_post_status( $retired ), 'A form submission is never interrupted by it.' );
	$_SERVER['REQUEST_METHOD'] = 'GET'; TC_Lifetime_Release::maybe_apply();

	$assert( 'draft' === get_post_status( $retired ) && str_contains( get_post_field( 'post_content', $retired ), 'recurring plan' ), 'The old plan page is unpublished with its text kept.' );
	$assert( str_contains( get_post_field( 'post_content', $faq_page ), 'before you buy.' ) && is_array( get_post_meta( $faq_page, '_tc_lifetime_release_backup', true ) ), 'A shipped sentence is replaced after a backup.' );
	$assert( str_contains( get_post_field( 'post_content', $authored ), 'monthly plan myself' ) && str_contains( get_post_field( 'post_content', $neutral ), 'every month' ), 'Authored texts are never rewritten.' );
	$assert( 'draft' === get_post_status( $old_faq ) && 'publish' === get_post_status( $kept_faq ) && 'One Lifetime package with clear terms.' === get_post_field( 'post_content', $kept_faq ), 'Only a question about the old plan is hidden.' );
	$assert( '' === get_post_meta( $neutral, 'tc_seo_description', true ) && 'Compare VIP Monthly billing.' === get_post_meta( $neutral, '_tc_retired_tc_seo_description', true ) && 'My own title' === get_post_meta( $authored, 'tc_seo_title', true ), 'Only search texts about the old plan are cleared, with a copy.' );
	$assert( ! get_post( $parent ) && ! get_post( $paged ) && get_post( $external ) && get_post( $child ) && '0' === (string) get_post_meta( $child, '_menu_item_menu_item_parent', true ), 'Menu links to the old plan disappear; their child and other sites stay.' );
	$assert( false === get_theme_mod( 'timonconfigs_plan_monthly_name' ) && false === get_theme_mod( 'timonconfigs_featured_plan' ) && 'VIP Lifetime' === get_theme_mod( 'timonconfigs_plan_lifetime_name' ), 'Only settings of the old plan are removed.' );
	$assert( 'VIP Monthly' === ( get_option( 'timonconfigs_lifetime_release_backup' )['settings']['timonconfigs_plan_monthly_name'] ?? '' ), 'Removed settings have a backup.' );
	$assert( 'monthly' === get_post_meta( $config, 'tc_tier', true ) && 'VIP Lifetime' === TC_Catalog::tier_label( 'monthly' ), 'Stored release access is not rewritten.' );
	$assert( $discord === get_option( 'timonconfigs_discord' ) && $woo === get_option( 'timonconfigs_woo' ), 'Discord roles and payment settings are untouched.' );
	$labels = array_column( TC_Lifetime_Release::review(), 'label' );
	$assert( in_array( 'tc-lifetime-authored', $labels, true ) && ! in_array( 'tc-lifetime-neutral', $labels, true ) && ! in_array( 'vip-monthly', $labels, true ), 'The owner gets a list of own texts to reword.' );
	$assert( 1 === $purged, 'The page cache is cleared once.' );

	$snapshot = $wpdb->get_var( "SELECT MD5(GROUP_CONCAT(ID, post_status, MD5(post_content) ORDER BY ID)) FROM {$wpdb->posts}" );
	wp_update_post( array( 'ID' => $old_faq, 'post_status' => 'publish' ) ); TC_Lifetime_Release::maybe_apply();
	$assert( 'publish' === get_post_status( $old_faq ) && 1 === $purged, 'It runs once, so later owner decisions stay.' );
	wp_update_post( array( 'ID' => $old_faq, 'post_status' => 'draft' ) );
	$assert( $snapshot === $wpdb->get_var( "SELECT MD5(GROUP_CONCAT(ID, post_status, MD5(post_content) ORDER BY ID)) FROM {$wpdb->posts}" ), 'A second visit changes no content.' );

	// An update finishes without an administrator visit.
	delete_option( 'timonconfigs_release' ); delete_option( 'timonconfigs_lifetime_release' ); delete_option( 'timonconfigs_owner_legal_release' ); wp_clear_scheduled_hook( 'timonconfigs_finish_release' );
	wp_update_post( array( 'ID' => $retired, 'post_status' => 'publish' ) ); wp_set_current_user( 0 ); $purged = 0;
	TC_Upgrade::detect();
	$assert( 1 === $purged && wp_next_scheduled( 'timonconfigs_finish_release' ), 'The first visit after an update clears the page cache and queues the content steps.' );
	wp_clear_scheduled_hook( 'timonconfigs_finish_release' ); TC_Upgrade::detect();
	$assert( 1 === $purged && ! wp_next_scheduled( 'timonconfigs_finish_release' ), 'Later visits do nothing.' );
	TC_Upgrade::finish();
	$assert( 'publish' === get_post_status( $retired ) && 1 === $purged, 'The content steps run only in WP-Cron.' );
	add_filter( 'wp_doing_cron', '__return_true' );
	try { TC_Upgrade::finish(); } finally { remove_filter( 'wp_doing_cron', '__return_true' ); }
	$assert( 'draft' === get_post_status( $retired ) && '1' === get_option( 'timonconfigs_lifetime_release' ), 'The queued run switches the content.' );
	$assert( 0 === get_current_user_id() && 3 === $purged, 'It leaves no administrator session and clears the cache again.' );

	// What visitors and editors can see.
	$assert( array( 'free', 'lifetime' ) === array_keys( TC_Catalog::tier_labels() ) && ! array_key_exists( 'vip-monthly', TC_Site::pages() ), 'No setting offers the old plan.' );
	$seo = TC_Rank_Math_Pages::catalogue();
	array_walk_recursive( $seo, static function ( mixed $value ) use ( $assert ): void { $assert( ! TC_Lifetime_Release::mentions_retired( $value ), 'Search texts never mention the old plan.' ); } );
	$assert( TC_SEO::object_noindex( get_post( $retired ) ), 'The old page is excluded from search even if published again.' );
	$assert( array( 'lifetime' ) === array_keys( timonconfigs_plan_defaults() ), 'The theme sells one package.' );
	$assert( 0 === $requests, 'No payment provider or Discord request is made.' );
	WP_CLI::success( "Lifetime only: $checks assertions; transaction rolled back." );
} finally {
	$wpdb->query( 'ROLLBACK' ); wp_cache_flush();
	remove_filter( 'pre_http_request', $no_http, 1 ); remove_action( 'litespeed_purge_all', $count_purge );
	if ( null === $old_method ) { unset( $_SERVER['REQUEST_METHOD'] ); } else { $_SERVER['REQUEST_METHOD'] = $old_method; }
	wp_set_current_user( $old_user );
}
