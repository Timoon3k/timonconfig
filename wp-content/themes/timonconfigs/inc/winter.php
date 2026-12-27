<?php
/**
 * Seasonal decoration: falling snow and a Santa hat on the header logo.
 *
 * Both parts are independent switches in Appearance → Customize → TimonConfigs site content.
 *
 * @package TimonConfigs
 */

defined( 'ABSPATH' ) || exit;

function timonconfigs_winter_enabled( string $part ): bool {
	$enabled = in_array( $part, array( 'snow', 'hat' ), true ) && (bool) get_theme_mod( 'timonconfigs_winter_' . $part, true );
	return (bool) apply_filters( 'timonconfigs_winter_enabled', $enabled, $part );
}

/** Decorative inline hat, so it needs no request and stays sharp at every logo size. */
function timonconfigs_santa_hat(): string {
	return '<svg class="tc-santa-hat" viewBox="0 0 96 72" aria-hidden="true" focusable="false">'
		. '<path fill="#c8102e" d="M13 54C15 30 30 7 52 6c19-1 30 12 32 33-7-9-15-13-22-11 6 8 10 17 11 26z"/>'
		. '<path fill="#8f0a20" d="M62 28c-6-7-13-9-20-8 12 5 19 17 20 34h11c-1-9-5-18-11-26z"/>'
		. '<path fill="#e8354f" d="M20 47c3-16 12-29 25-34-17 3-28 17-31 34z" opacity=".75"/>'
		. '<path fill="#f7f4f2" d="M8 51c4-4 8-2 11-4 4-3 7 0 11-1 4-2 8 0 12-1 5-1 8 1 12 1 5 0 8 1 12 1 5 0 10 2 12 6 3 5 1 12-5 13-5 1-8-1-13 1-4 1-8-1-12 0-5 1-9-1-13 0-4 1-8 0-12 1-5 1-9 0-12-1-7-1-8-11-3-16z"/>'
		. '<path fill="#d9d2d4" d="M7 62c3 4 8 3 12 4 5 0 9-1 14-1 5 1 9 0 14 0 5 1 9-1 14 0 5 0 10-1 16-2-1 3-3 3-5 4-5 1-8-1-13 1-4 1-8-1-12 0-5 1-9-1-13 0-4 1-8 0-12 1-5 1-9 0-12-1-2-1-3-3-3-6z"/>'
		. '<circle cx="85" cy="42" r="9" fill="#f7f4f2"/><path fill="#d9d2d4" d="M78 47c4 3 10 2 14-3-1 5-4 7-8 7-3 0-5-2-6-4z"/>'
		. '</svg>';
}

add_action(
	'wp_enqueue_scripts',
	static function (): void {
		if ( timonconfigs_winter_enabled( 'snow' ) || timonconfigs_winter_enabled( 'hat' ) ) {
			wp_enqueue_style( 'timonconfigs-winter', get_template_directory_uri() . '/assets/css/winter.css', array( 'timonconfigs-crimson' ), TIMONCONFIGS_THEME_VERSION );
		}
		if ( timonconfigs_winter_enabled( 'snow' ) ) {
			wp_enqueue_script( 'timonconfigs-winter', get_template_directory_uri() . '/assets/js/winter.js', array(), TIMONCONFIGS_THEME_VERSION, true );
			wp_script_add_data( 'timonconfigs-winter', 'strategy', 'defer' );
		}
	},
	20
);

/** Moving decoration needs a visible off switch. The script reveals it only where snow can run. */
function timonconfigs_snow_toggle(): void {
	if ( ! timonconfigs_winter_enabled( 'snow' ) ) { return; }
	echo '<button class="tc-snow-toggle" type="button" data-snow-toggle aria-pressed="true" hidden><span aria-hidden="true">❄</span> <span data-snow-label>Turn snow off</span></button>';
}
