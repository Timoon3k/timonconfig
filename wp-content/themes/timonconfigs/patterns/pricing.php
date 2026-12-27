<?php
/**
 * Title: TimonConfigs VIP Lifetime card
 * Slug: timonconfigs/pricing-cards
 * Categories: call-to-action
 * Description: Editable card for the single VIP Lifetime package.
 */
?>
<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} --><div class="wp-block-group alignwide"><!-- wp:heading --><h2 class="wp-block-heading">One Package. Lifetime.</h2><!-- /wp:heading --><!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column"><!-- wp:heading {"level":3} --><h3 class="wp-block-heading">VIP LIFETIME</h3><!-- /wp:heading --><!-- wp:heading --><h2 class="wp-block-heading"><?php echo esc_html( timonconfigs_display_price( 'lifetime' ) ); ?> one time</h2><!-- /wp:heading --><!-- wp:paragraph --><p><?php echo esc_html( timonconfigs_vip_library_copy() ); ?> Access under the Lifetime license terms.</p><!-- /wp:paragraph --><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( timonconfigs_plan_url( 'lifetime' ) ); ?>">Get VIP Lifetime</a></div><!-- /wp:button --></div><!-- /wp:column --></div><!-- /wp:columns --></div><!-- /wp:group -->
