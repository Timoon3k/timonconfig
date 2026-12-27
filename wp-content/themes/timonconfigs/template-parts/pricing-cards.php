<?php
/** The single VIP Lifetime package, shared by home and pricing page. @package TimonConfigs */
defined( 'ABSPATH' ) || exit;

$plan = timonconfigs_plan_defaults()['lifetime'];
foreach ( array( 'name', 'tagline', 'suffix', 'description', 'cta' ) as $field ) {
	$plan[ $field ] = (string) get_theme_mod( 'timonconfigs_plan_lifetime_' . $field, $plan[ $field ] );
}
$feature_text     = (string) get_theme_mod( 'timonconfigs_plan_lifetime_features', implode( "\n", $plan['features'] ) );
$plan['features'] = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $feature_text ) ?: array() ) ) );
$free_url         = is_callable( array( 'TC_Collections', 'free_url' ) ) ? TC_Collections::free_url() : home_url( '/configs/?tier=free' );
?>
<div class="tc-pricing-grid tc-pricing-grid--single">
	<article class="tc-price-card tc-price-card--lifetime tc-price-card--featured">
		<div class="tc-price-card__offer">
			<div class="tc-price-card__heading"><?php echo timonconfigs_icon( 'crown' ); // phpcs:ignore ?><div><p class="tc-price-card__name"><?php echo esc_html( $plan['name'] ); ?></p><p class="tc-price-card__tagline"><?php echo esc_html( $plan['tagline'] ); ?></p></div></div>
			<p class="tc-price"><strong><?php echo esc_html( timonconfigs_display_price( 'lifetime' ) ); ?></strong><span><?php echo esc_html( $plan['suffix'] ); ?></span></p>
			<p class="tc-price-card__description"><?php echo esc_html( $plan['description'] ); ?></p>
			<a class="tc-button" href="<?php echo esc_url( timonconfigs_plan_url( 'lifetime' ) ); ?>"><?php echo esc_html( $plan['cta'] ); ?><?php echo timonconfigs_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
			<a class="tc-plan-details" href="<?php echo esc_url( home_url( '/vip-lifetime/' ) ); ?>">View VIP Lifetime details</a>
		</div>
		<div class="tc-price-card__scope">
			<p class="tc-price-card__library"><?php echo esc_html( timonconfigs_vip_library_copy() ); ?></p>
			<ul><?php foreach ( $plan['features'] as $feature ) : ?><li><?php echo timonconfigs_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( $feature ); ?></li><?php endforeach; ?></ul>
		</div>
	</article>
	<p class="tc-pricing-free">Want to look around first? <a href="<?php echo esc_url( $free_url ); ?>">Browse the free configs</a></p>
</div>
