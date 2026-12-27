<?php
/**
 * One-time move to the Lifetime-only offer.
 *
 * Code stops selling the retired subscription immediately. This class cleans up what an
 * existing site keeps in its database: the old landing page, menu links, saved theme texts,
 * stock sentences and SEO fields. It runs once, after an update or in an administrator session, keeps a copy of
 * everything it changes, and lists authored texts that a person should reword.
 *
 * Orders, products, subscriptions and member access are never changed here.
 *
 * @package TimonConfigs_Core
 */

defined( 'ABSPATH' ) || exit;

final class TC_Lifetime_Release {
	private const VERSION   = '1';
	private const STATE     = 'timonconfigs_lifetime_release';
	private const BACKUP    = 'timonconfigs_lifetime_release_backup';
	private const POST_COPY = '_tc_lifetime_release_backup';
	private const TYPES     = array( 'page', 'post', 'tc_faq', 'tc_config', 'tc_video', 'product', 'wp_block', 'wp_template', 'wp_template_part' );

	/** Sentences shipped by earlier versions. Anything else is authored text and is only reported. */
	private const STOCK = array(
		'Choose selected Free materials, a recurring VIP Monthly membership, or a one-time VIP Lifetime license. Compare the current website offer and review the price, renewal terms, and payment consent before secure hosted checkout.' => 'One package, one payment. VIP Lifetime unlocks the VIP config library, covered updates and private Discord channels. Pay with Stripe, a debit card or PayPal.',
		'VIP Lifetime is a one-time purchase for access under the Lifetime license accepted at checkout. It has no recurring monthly payment and includes only the materials and updates expressly covered by the purchased license.' => 'VIP Lifetime is a one-time purchase for access under the Lifetime license accepted at checkout. You pay once, and the license covers the materials and updates it names.',
		'Free, Monthly, and Lifetime options with clear terms.' => 'One Lifetime package with clear terms.',
		'Find answers about supported devices, compatibility, membership access, checkout, and support. Check each configuration’s listed requirements before choosing a plan.' => 'Find answers about supported devices, compatibility, membership access, checkout, and support. Check each configuration’s listed requirements before you buy.',
		'State whether this content is Free, VIP Monthly, or covered by a Lifetime license.' => 'State whether this content is free or covered by the Lifetime license.',
		'Review the Refund Policy for digital access, subscription cancellation, and support. Statutory consumer rights remain unaffected.' => 'Review the Refund Policy for digital access and support. Statutory consumer rights remain unaffected.',
	);

	public static function init(): void {
		// After the legal release and before the page SEO batch.
		add_action( 'admin_init', array( __CLASS__, 'maybe_apply' ), 20 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/** WooCommerce product of the retired subscription, or 0. */
	public static function retired_product_id(): int {
		if ( ! class_exists( 'TC_Woo_Bridge' ) ) { return 0; }
		$config = TC_Woo_Bridge::config();
		$id     = absint( $config['monthly_product'] ?? 0 );
		return $id && $id !== absint( $config['lifetime_product'] ?? 0 ) ? $id : 0;
	}

	public static function is_retired_post( WP_Post $post ): bool {
		return ( 'page' === $post->post_type && 'vip-monthly' === $post->post_name && 0 === (int) $post->post_parent )
			|| ( 'product' === $post->post_type && self::retired_product_id() === (int) $post->ID );
	}

	public static function mentions_retired( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/\bmonthly\b|\bper month\b|\/\s?month\b|29[.,]99|\brecurring\b|\bsubscriptions?\b|miesi(?:ę|e)czn|na miesi(?:ą|a)c|\babonament/iu', $value );
	}

	public static function maybe_apply(): void {
		if ( ! current_user_can( 'manage_options' ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) || wp_doing_ajax() || wp_doing_cron() || wp_installing() || is_network_admin() ) { return; }
		if ( self::VERSION === get_option( self::STATE ) ) { return; }
		self::apply();
	}

	/** Same step for the background run after an update. The caller has set an administrator. */
	public static function finish(): void {
		if ( current_user_can( 'manage_options' ) && self::VERSION !== get_option( self::STATE ) ) { self::apply(); }
	}

	/** @return array{page:int,menu:int,settings:int,texts:int,faq:int,seo:int} Number of changed records. */
	public static function apply(): array {
		$done = array( 'page' => 0, 'menu' => 0, 'settings' => 0, 'texts' => 0, 'faq' => 0, 'seo' => 0 );
		if ( ! current_user_can( 'manage_options' ) ) { return $done; }
		$backup = get_option( self::BACKUP, array() );
		$backup = is_array( $backup ) ? $backup : array();

		$page = get_page_by_path( 'vip-monthly', OBJECT, 'page' );
		if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
			$backup['page'] = array( 'id' => $page->ID, 'status' => $page->post_status );
			update_option( self::BACKUP, $backup, false );
			$done['page'] = is_wp_error( wp_update_post( array( 'ID' => $page->ID, 'post_status' => 'draft' ), true ) ) ? 0 : 1;
		}

		$removed = self::remove_menu_items( $page instanceof WP_Post ? $page->ID : 0 );
		if ( $removed ) { $backup['menu'] = array_merge( $backup['menu'] ?? array(), $removed ); $done['menu'] = count( $removed ); }

		foreach ( (array) get_theme_mods() as $name => $value ) {
			if ( ! is_string( $name ) || ! str_starts_with( $name, 'timonconfigs_' ) || ! is_string( $value ) ) { continue; }
			if ( str_starts_with( $name, 'timonconfigs_plan_monthly_' ) || 'timonconfigs_featured_plan' === $name ) {
				$backup['settings'][ $name ] = $value;
				remove_theme_mod( $name );
				++$done['settings'];
			} elseif ( self::replace_stock( $value ) !== $value ) {
				$backup['settings'][ $name ] = $value;
				set_theme_mod( $name, self::replace_stock( $value ) );
				++$done['settings'];
			}
		}
		update_option( self::BACKUP, $backup, false );

		foreach ( self::posts_mentioning( true ) as $post ) {
			if ( 'tc_faq' === $post->post_type && self::mentions_retired( $post->post_title ) ) {
				// A question about the retired plan has no answer any more. Drafts can be restored.
				update_post_meta( $post->ID, self::POST_COPY, wp_slash( array( 'status' => $post->post_status, 'content' => $post->post_content ) ) );
				if ( ! is_wp_error( wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'draft' ), true ) ) ) { ++$done['faq']; }
				continue;
			}
			$content = self::replace_stock( $post->post_content );
			if ( $content === $post->post_content ) { continue; }
			update_post_meta( $post->ID, self::POST_COPY, wp_slash( array( 'status' => $post->post_status, 'content' => $post->post_content ) ) );
			if ( ! is_wp_error( wp_update_post( array( 'ID' => $post->ID, 'post_content' => wp_slash( $content ) ), true ) ) ) { ++$done['texts']; }
		}

		$done['seo'] = self::clear_seo_fields();
		update_option( self::STATE, self::VERSION, false );
		// Cached public pages still show the old offer.
		do_action( 'litespeed_purge_all' );
		return $done;
	}

	private static function replace_stock( string $text ): string {
		$text = strtr( $text, self::STOCK );
		// The unchanged middle column of the shipped three-card pattern.
		return (string) preg_replace( '~<!-- wp:column --><div class="wp-block-column"><!-- wp:heading \{"level":3\} --><h3 class="wp-block-heading">VIP MONTHLY</h3>(?:(?!<!-- wp:column -->).)*?<!-- /wp:column -->~s', '', $text );
	}

	/** @return array<int,array{title:string,url:string,menu:int}> */
	private static function remove_menu_items( int $page_id ): array {
		$removed = array();
		$product = self::retired_product_id();
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = wp_get_nav_menu_items( $menu->term_id, array( 'post_status' => 'any' ) );
			foreach ( is_array( $items ) ? $items : array() as $item ) {
				$path    = wp_parse_url( (string) $item->url, PHP_URL_PATH );
				$host    = wp_parse_url( (string) $item->url, PHP_URL_HOST );
				$own     = ! $host || strtolower( (string) $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
				$object  = 'post_type' === $item->type ? (int) $item->object_id : 0;
				$retired = ( $object && ( $object === $page_id || $object === $product ) )
					|| ( 'custom' === $item->type && $own && TC_Checkout::is_retired_path( is_string( $path ) ? $path : '' ) );
				if ( ! $retired ) { continue; }
				foreach ( $items as $child ) {
					if ( (int) $child->menu_item_parent === (int) $item->ID ) { update_post_meta( $child->ID, '_menu_item_menu_item_parent', (string) $item->menu_item_parent ); }
				}
				if ( wp_delete_post( $item->ID, true ) ) { $removed[] = array( 'title' => (string) $item->title, 'url' => (string) $item->url, 'menu' => (int) $menu->term_id ); }
			}
		}
		return $removed;
	}

	/** Own SEO fields that still sell the plan go back to the reviewed defaults. Rank Math has its own importer. */
	private static function clear_seo_fields(): int {
		global $wpdb;
		$changed = 0;
		$rows    = $wpdb->get_results( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('tc_seo_title','tc_seo_description') AND meta_value <> ''" );
		foreach ( $rows as $row ) {
			if ( ! self::mentions_retired( $row->meta_value ) ) { continue; }
			update_post_meta( (int) $row->post_id, '_tc_retired_' . $row->meta_key, wp_slash( $row->meta_value ) );
			if ( delete_post_meta( (int) $row->post_id, $row->meta_key ) ) { ++$changed; }
		}
		return $changed;
	}

	/** @return WP_Post[] Published records whose text mentions the retired plan or, on request, still holds a shipped sentence. */
	private static function posts_mentioning( bool $with_stock = false ): array {
		global $wpdb;
		$types = "'" . implode( "','", self::TYPES ) . "'";
		$like  = array();
		foreach ( array( 'month', '29.99', '29,99', 'recurring', 'subscription', 'miesi', 'abonament', 'before choosing a plan.' ) as $needle ) {
			$pattern = '%' . $wpdb->esc_like( $needle ) . '%';
			$like[]  = $wpdb->prepare( '(post_title LIKE %s OR post_excerpt LIKE %s OR post_content LIKE %s)', $pattern, $pattern, $pattern );
		}
		$ids   = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($types) AND (" . implode( ' OR ', $like ) . ') ORDER BY ID ASC LIMIT 500' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed type list and prepared clauses.
		$posts = array();
		foreach ( $ids as $id ) {
			$post = get_post( (int) $id );
			if ( ! $post instanceof WP_Post || self::is_retired_post( $post ) ) { continue; }
			if ( self::mentions_retired( $post->post_title . "\n" . $post->post_excerpt . "\n" . $post->post_content ) || ( $with_stock && self::replace_stock( $post->post_content ) !== $post->post_content ) ) { $posts[] = $post; }
		}
		return $posts;
	}

	/** Authored places a person should reword. Published policies may name earlier purchases on purpose. */
	public static function review(): array {
		$rows  = array();
		$legal = class_exists( 'TC_Legal' ) ? array_keys( TC_Legal::pages() ) : array();
		foreach ( self::posts_mentioning() as $post ) {
			if ( 'page' === $post->post_type && in_array( $post->post_name, $legal, true ) && class_exists( 'TC_Legal' ) && TC_Legal::published() ) { continue; }
			$rows[] = array( 'label' => get_the_title( $post ) ?: '#' . $post->ID, 'type' => $post->post_type, 'url' => (string) get_edit_post_link( $post->ID, 'raw' ) );
		}
		foreach ( (array) get_theme_mods() as $name => $value ) {
			if ( is_string( $name ) && str_starts_with( $name, 'timonconfigs_' ) && self::mentions_retired( $value ) ) {
				$rows[] = array( 'label' => $name, 'type' => 'customizer', 'url' => admin_url( 'customize.php?autofocus[section]=timonconfigs_home' ) );
			}
		}
		$options = get_option( 'rank-math-options-titles', array() );
		foreach ( is_array( $options ) ? $options : array() as $name => $value ) {
			if ( self::mentions_retired( $value ) ) { $rows[] = array( 'label' => (string) $name, 'type' => 'rank-math', 'url' => admin_url( 'admin.php?page=rank-math-options-titles' ) ); }
		}
		return $rows;
	}

	public static function notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! current_user_can( 'manage_options' ) || ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'themes' ), true ) || self::VERSION !== get_option( self::STATE ) ) { return; }
		$count = count( self::review() );
		if ( ! $count ) { return; }
		echo '<div class="notice notice-info"><p>' . esc_html( sprintf( 'TimonConfigs now sells VIP Lifetime only. %d of your own texts still mention the retired subscription.', $count ) ) . ' <a href="' . esc_url( admin_url( 'tools.php?page=timonconfigs-setup#lifetime-review' ) ) . '">Review them</a></p></div>';
	}

	public static function render_review(): void {
		$rows = self::review();
		echo '<h2 id="lifetime-review">Lifetime-only offer</h2>';
		if ( ! $rows ) { echo '<p>No published text, theme setting or SEO field mentions the retired subscription.</p>'; return; }
		echo '<p>These texts were written by you, so they were not changed automatically. Reword them to describe VIP Lifetime.</p><ul style="list-style:disc;padding-left:20px">';
		foreach ( $rows as $row ) { echo '<li><a href="' . esc_url( $row['url'] ) . '">' . esc_html( $row['label'] ) . '</a> (' . esc_html( $row['type'] ) . ')</li>'; }
		echo '</ul>';
	}
}
