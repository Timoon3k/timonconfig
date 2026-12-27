<?php
/**
 * Finishes a release after its files are replaced.
 *
 * Cached pages would otherwise mix two releases for days: old pages keep the old texts and have no
 * language script. The first uncached request that runs new files clears the page cache and queues the
 * one-time content steps, so they no longer wait for an administrator to open the dashboard.
 *
 * @package TimonConfigs_Core
 */

defined( 'ABSPATH' ) || exit;

final class TC_Upgrade {
	private const RELEASE = 'timonconfigs_release';
	private const HOOK    = 'timonconfigs_finish_release';
	/** SEO batches per run. The rest continues in the next run. */
	private const BATCHES = 5;

	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'detect' ), 99 );
		add_action( self::HOOK, array( __CLASS__, 'finish' ) );
	}

	/** Core and theme are uploaded separately, so either one starts a new release. */
	private static function release(): string {
		return TIMONCONFIGS_CORE_VERSION . '/' . ( defined( 'TIMONCONFIGS_THEME_VERSION' ) ? TIMONCONFIGS_THEME_VERSION : 'other' );
	}

	public static function detect(): void {
		if ( wp_installing() || is_customize_preview() || self::release() === get_option( self::RELEASE ) ) { return; }
		// Autoloaded, because every uncached request reads it.
		update_option( self::RELEASE, self::release(), true );
		do_action( 'litespeed_purge_all' );
		if ( ! wp_next_scheduled( self::HOOK ) ) { wp_schedule_single_event( time(), self::HOOK ); }
	}

	/** WP-Cron only. Takes no input and runs the steps an administrator visit would run. */
	public static function finish(): void {
		if ( ! wp_doing_cron() ) { return; }
		$administrators = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID' ) );
		if ( ! $administrators ) { return; }
		$previous = get_current_user_id();
		$complete = true;
		wp_set_current_user( (int) $administrators[0] );
		try {
			foreach ( array( array( 'TC_Site', 'maybe_publish_owner_legal_release' ), array( 'TC_Site', 'maybe_migrate_checkout_copy' ), array( 'TC_Lifetime_Release', 'finish' ), array( __CLASS__, 'seo' ), array( 'TC_Language', 'schedule_packs' ) ) as $step ) {
				try {
					if ( false === $step() ) { $complete = false; }
				} catch ( Throwable $error ) {
					// The next administrator visit retries this step. The others must still run.
					error_log( 'TimonConfigs release step ' . $step[1] . ': ' . $error->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}
			}
		} finally {
			wp_set_current_user( $previous );
		}
		do_action( 'litespeed_purge_all' );
		if ( ! $complete ) { wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK ); }
	}

	/** False while more pages wait for their prepared SEO fields. */
	private static function seo(): bool {
		for ( $batch = 0; $batch < self::BATCHES; ++$batch ) {
			$result = TC_Rank_Math_Pages::run_batch();
			if ( is_wp_error( $result ) || $result['done'] ) { return true; }
		}
		return false;
	}
}
