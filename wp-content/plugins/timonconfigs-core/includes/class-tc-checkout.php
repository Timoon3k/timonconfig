<?php
/**
 * Website membership checkout routes.
 *
 * @package TimonConfigs_Core
 */

defined( 'ABSPATH' ) || exit;

final class TC_Checkout {
	private const QUERY_VAR   = 'tc_checkout_plan';
	private const PLANS       = array( 'lifetime' );
	/** Addresses of the retired subscription. Old links and search results land on Lifetime. */
	private const RETIRED     = array( 'vip-monthly', 'checkout/monthly' );

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_var' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_retired' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ) );
	}

	/** Matched on the path, so it works whether or not the old page or rewrite rule still exists. */
	public static function redirect_retired(): void {
		$path = wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH );
		if ( ! self::is_retired_path( is_string( $path ) ? $path : '' ) || is_preview() ) {
			return;
		}
		wp_safe_redirect( home_url( '/vip-lifetime/' ), 301 );
		exit;
	}

	public static function is_retired_path( string $path ): bool {
		$base = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$path = trim( $path, '/' );
		if ( '' !== $base && str_starts_with( $path . '/', $base . '/' ) ) {
			$path = trim( substr( $path, strlen( $base ) ), '/' );
		}
		return in_array( strtolower( $path ), self::RETIRED, true );
	}

	public static function register_rewrite_rules(): void {
		add_rewrite_rule(
			'^checkout/(lifetime)/?$',
			'index.php?' . self::QUERY_VAR . '=$matches[1]',
			'top'
		);
	}

	/**
	 * @param string[] $query_vars Public query variables.
	 * @return string[]
	 */
	public static function register_query_var( array $query_vars ): array {
		$query_vars[] = self::QUERY_VAR;
		return $query_vars;
	}

	public static function maybe_redirect(): void {
		$raw_plan = get_query_var( self::QUERY_VAR );
		if ( ! is_scalar( $raw_plan ) ) {
			self::render_unavailable();
		}
		$plan = sanitize_key( (string) $raw_plan );

		if ( '' === $plan ) {
			return;
		}

		if ( ! in_array( $plan, self::PLANS, true ) ) {
			self::render_unavailable();
		}

		if ( class_exists( 'TC_Woo_Bridge' ) ) { TC_Woo_Bridge::checkout( $plan ); }
		self::render_unavailable();
	}

	public static function get_checkout_url( string $plan ): string {
		$plan = sanitize_key( $plan );
		if ( ! in_array( $plan, self::PLANS, true ) ) {
			return '';
		}

		return home_url( '/checkout/' . $plan . '/' );
	}

	public static function get_destination( string $plan ): string {
		// Retired external checkout API. Stored historical options are never used.
		return '';
	}

	public static function sanitize_checkout_url( $url ): string {
		// Compatibility only: new purchases cannot configure external destinations.
		return '';
	}

	private static function render_unavailable(): void {
		$status = 503;
		wp_die(
			esc_html__( 'Checkout is temporarily unavailable. Please contact us on Discord for help.', 'timonconfigs-core' ),
			esc_html__( 'Checkout unavailable', 'timonconfigs-core' ),
			array(
				'response' => $status,
				'link_url' => home_url( '/pricing/' ),
				'link_text' => esc_html__( 'Return to pricing', 'timonconfigs-core' ),
			)
		);
		exit;
	}
}

/**
 * Public theme helper for a controlled checkout URL.
 */
function timonconfigs_checkout_url( string $plan ): string {
	return TC_Checkout::get_checkout_url( $plan );
}

