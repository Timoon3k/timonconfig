<?php
/** VIP Lifetime is the only package. Editable copy; the amount stays in the billing catalogue. @package TimonConfigs */
defined( 'ABSPATH' ) || exit;

function timonconfigs_plan_defaults(): array {
	return array(
		'lifetime' => array( 'name' => 'VIP Lifetime', 'tagline' => 'One payment. Lifetime license.', 'suffix' => 'one time', 'description' => 'Access unique VIP scripts with one payment under the Lifetime license.', 'features' => array( 'Access to unique VIP scripts', 'Updates covered by your license', 'Private VIP Discord channels', 'One-time payment' ), 'cta' => 'Get Lifetime Access' ),
	);
}

/** Library quantity and valuation supplied by the owner, separate from the purchase price. */
function timonconfigs_vip_library_copy(): string {
	return (string) get_theme_mod( 'timonconfigs_vip_library_copy', 'Access to 250 unique VIP scripts. Library valued at €10,000 by TimonConfigs.' );
}
