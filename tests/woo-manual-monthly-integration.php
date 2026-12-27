<?php
/** Real Woo bridge with in-memory payments/roles and a controlled manual-entitlement service. */
declare( strict_types=1 );

/** Importer behavior has its own suite; this double isolates the bridge's entitlement decisions. */
final class TC_Manual_Monthly {
    public static function is_configured(): bool { return $GLOBALS['manual_configured'] ?? false; }
    public static function status( int $uid ): ?array {
        return $GLOBALS['manual_state'] ?? null;
    }
    public static function refresh_member( int $uid ): bool {
        $GLOBALS['manual_refresh_calls'] = ( $GLOBALS['manual_refresh_calls'] ?? 0 ) + 1;
        if ( is_callable( $GLOBALS['manual_refresh_callback'] ?? null ) ) {
            ( $GLOBALS['manual_refresh_callback'] )( $uid, $GLOBALS['manual_refresh_calls'] );
        }
        return $GLOBALS['manual_refresh_ok'] ?? true;
    }
    public static function diagnostics(): array { return array(); }
}

/** Simulate the already verified Discord badge without any extra provider calls. */
final class TC_Discord {
    public static function status( int $uid = 0, bool $force = false ): array {
        $roles = $GLOBALS['member_roles'] ?? array();
        return array( 'state' => in_array( TEST_LIFETIME, $roles, true ) ? 'lifetime' :
            ( in_array( TEST_MONTHLY, $roles, true ) ? 'monthly' :
                ( in_array( TEST_FREE, $roles, true ) ? 'free' : 'unverified' ) ) );
    }
    public static function is_ready(): bool { return true; }
}

// Run the existing payment/rejoin/moderation regression with no manual grant first.
require __DIR__ . '/woo-role-lifecycle-integration.php';
$manual_baseline = $GLOBALS['assertions'];

function manual_fixture( bool $active = true, bool $tracked = false, bool $owned = false ): void {
    reset_membership_fixture();
    $GLOBALS['manual_state'] = array(
        'active' => $active, 'until' => time() + ( $active ? 86400 : -10 ), 'managed' => true,
        'source_event' => '888888888888888881', 'grant_event' => '888888888888888881',
        'granted_at' => time() - 29 * 86400, 'actor' => TEST_STAFF, 'state' => 'grant',
    );
    $GLOBALS['manual_refresh_ok'] = true;
    $GLOBALS['manual_configured'] = true;
    $GLOBALS['manual_refresh_callback'] = null;
    $GLOBALS['manual_refresh_calls'] = 0;
    $GLOBALS['member_roles'] = array( TEST_MONTHLY );
    if ( $tracked ) { update_user_meta( TEST_USER, '_tc_woo_tracked', '1' ); }
    if ( $owned ) { update_user_meta( TEST_USER, '_tc_woo_owned_roles', array( TEST_MONTHLY => 1 ) ); }
}

manual_fixture();
$paid = TC_Woo_Bridge::paid_access( TEST_USER );
verify( ! $paid['monthly'] && ! $paid['lifetime'] && ! $paid['unknown'], 'Manual Monthly never masquerades as a paid subscription' );
verify( true === TC_Woo_Bridge::access_constraint( 'monthly', TEST_USER ), 'A valid manual Monthly period permits an already verified Monthly role' );
TC_Woo_Bridge::sync_user( TEST_USER );
verify( in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ) && ! in_array( TEST_FREE, $GLOBALS['member_roles'], true ), 'An active Owner grant retains Monthly without a paid order' );
verify( ! $GLOBALS['orders'] && ! $GLOBALS['subscriptions'] && ! $GLOBALS['cancellations'], 'Manual reconciliation creates or cancels no financial record' );
$account = TC_Woo_Bridge::account( TEST_USER );
verify( str_contains( $account, 'Granted access until' ) && ! str_contains( $account, 'Monthly' ) && str_contains( $account, wp_date( 'j M Y', $GLOBALS['manual_state']['until'] ) ), 'The member account displays the finite manual access period' );
verify( ! str_contains( $account, 'VIP Monthly is paid through' ) && ! str_contains( $account, 'Cancel monthly subscription' ), 'A manual-only period is not presented as paid recurring billing' );

manual_fixture( true, true, true );
monthly_fixture( time() - 100 );
$GLOBALS['subscriptions'][11]->post_status = 'arraysubs-cancelled';
$manual_orders_snapshot = serialize( $GLOBALS['orders'] );
TC_Woo_Bridge::sync_user( TEST_USER );
verify( in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ) && ! in_array( TEST_FREE, $GLOBALS['member_roles'], true ), 'An active manual period outlives the separately ended paid subscription' );
verify( ! TC_Woo_Bridge::paid_access( TEST_USER )['monthly'] && serialize( $GLOBALS['orders'] ) === $manual_orders_snapshot && ! $GLOBALS['cancellations'], 'A gift extension preserves the cancelled subscription and original order history' );

manual_fixture( false, true, true );
monthly_fixture( time() - 100 );
$manual_subscriptions_snapshot = serialize( $GLOBALS['subscriptions'] ); $manual_orders_snapshot = serialize( $GLOBALS['orders'] );
TC_Woo_Bridge::sync_user( TEST_USER );
verify( in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ) && ! in_array( TEST_FREE, $GLOBALS['member_roles'], true ), 'Paid active Monthly wins when the independent manual period expires' );
verify( true === TC_Woo_Bridge::access_constraint( 'monthly', TEST_USER ), 'Manual expiry cannot deny an independently paid Monthly entitlement' );
verify( serialize( $GLOBALS['subscriptions'] ) === $manual_subscriptions_snapshot && serialize( $GLOBALS['orders'] ) === $manual_orders_snapshot && ! $GLOBALS['cancellations'], 'Gift expiry leaves ongoing paid billing untouched' );
$account = TC_Woo_Bridge::account( TEST_USER );
verify( str_contains( $account, 'Stop subscription renewal' ) && str_contains( $account, 'VIP access is paid through' ), 'An earlier paid subscription retains its cancellation control and paid-through date' );

manual_fixture( false, true, false );
$GLOBALS['orders'][21] = new TestOrder( 430, time() - 100 );
$GLOBALS['member_roles'] = array( TEST_MONTHLY, TEST_LIFETIME );
TC_Woo_Bridge::sync_user( TEST_USER );
verify( in_array( TEST_LIFETIME, $GLOBALS['member_roles'], true ) && ! in_array( TEST_FREE, $GLOBALS['member_roles'], true ), 'Lifetime stays VIP when an unrelated manual Monthly period expires' );
verify( ! in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ) && ! $GLOBALS['cancellations'], 'Expired gift Monthly can end without removing Lifetime or cancelling payment' );
verify( true === TC_Woo_Bridge::access_constraint( 'monthly', TEST_USER ) && true === TC_Woo_Bridge::access_constraint( 'lifetime', TEST_USER ), 'Verified paid Lifetime continues to cover both VIP download tiers' );

manual_fixture( false );
verify( false === TC_Woo_Bridge::access_constraint( 'monthly', TEST_USER ), 'A proven expired manual Monthly cannot authorize a stale Discord role' );
TC_Woo_Bridge::sync_user( TEST_USER );
$writes = mutations();
verify( in_array( TEST_FREE, $GLOBALS['member_roles'], true ) && ! in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ), 'Manual expiry without paid access transitions Monthly to Free' );
verify( count( $writes ) === 2 && 'PUT' === $writes[0][0] && str_ends_with( $writes[0][1], '/roles/' . TEST_FREE ) && 'DELETE' === $writes[1][0] && str_ends_with( $writes[1][1], '/roles/' . TEST_MONTHLY ), 'Manual expiry establishes Free before deleting its Monthly role' );
verify( ! $GLOBALS['cancellations'] && ! $GLOBALS['orders'] && ! $GLOBALS['subscriptions'] && ! get_user_meta( TEST_USER, '_tc_woo_revoked', true ), 'Natural gift expiry never invokes moderation cancellation or invents a payment cutoff' );
$before = count( mutations() ); TC_Woo_Bridge::sync_user( TEST_USER );
verify( count( mutations() ) === $before, 'Repeated expiry reconciliation makes no redundant role changes' );

manual_fixture( false );
$GLOBALS['free_put_failure'] = true;
TC_Woo_Bridge::sync_user( TEST_USER );
verify( in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ) && ! in_array( TEST_FREE, $GLOBALS['member_roles'], true ), 'A failed Free fallback postpones deletion of the expiring manual role for retry' );
verify( ! array_filter( mutations(), static fn( $request ): bool => 'DELETE' === $request[0] ), 'Manual fallback failure cannot delete Monthly before Free exists' );
verify( ! $GLOBALS['cancellations'] && get_user_meta( TEST_USER, '_tc_woo_sync_error', true ), 'Fallback failure has a support diagnostic and does not cancel billing' );
$GLOBALS['free_put_failure'] = false;
TC_Woo_Bridge::sync_user( TEST_USER );
verify( in_array( TEST_FREE, $GLOBALS['member_roles'], true ) && ! in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ), 'The next successful synchronization completes the deferred gift expiry' );

manual_fixture( false );
$GLOBALS['manual_refresh_ok'] = false;
TC_Woo_Bridge::sync_user( TEST_USER );
verify( ! mutations() && in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ), 'Unknown or incomplete Discord grant history cannot trigger expiry role writes' );
verify( ! $GLOBALS['cancellations'], 'An audit failure never causes payment cancellation' );

manual_fixture( false );
$GLOBALS['subscription_failure'] = true;
TC_Woo_Bridge::sync_user( TEST_USER );
verify( ! mutations() && in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ), 'Unknown paid access cannot downgrade an expired gift holder' );
verify( ! $GLOBALS['cancellations'], 'Unknown billing state preserves all financial records' );

manual_fixture( false );
$GLOBALS['manual_refresh_callback'] = static function (): void {
    if ( in_array( TEST_FREE, $GLOBALS['member_roles'], true ) ) {
        $GLOBALS['manual_state']['active'] = true; $GLOBALS['manual_state']['until'] = time() + 30 * 86400;
        $GLOBALS['manual_state']['source_event'] = '888888888888888882';
    }
};
TC_Woo_Bridge::sync_user( TEST_USER );
verify( $GLOBALS['manual_refresh_calls'] >= 2 && in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ), 'A fresh Owner regrant discovered before DELETE preserves Monthly' );
verify( ! array_filter( mutations(), static fn( $request ): bool => 'DELETE' === $request[0] && str_ends_with( $request[1], '/roles/' . TEST_MONTHLY ) ), 'The expiry worker cannot delete a newly extended manual grant' );
verify( ! $GLOBALS['cancellations'], 'A new manual grant does not create or cancel a paid subscription' );

manual_fixture( false );
$GLOBALS['manual_refresh_callback'] = static function (): void {
    if ( in_array( TEST_FREE, $GLOBALS['member_roles'], true ) && ! $GLOBALS['orders'] ) { monthly_fixture( time() - 1 ); }
};
TC_Woo_Bridge::sync_user( TEST_USER );
verify( $GLOBALS['manual_refresh_calls'] >= 2 && in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ), 'A freshly verified paid renewal before DELETE preserves Monthly' );
verify( ! array_filter( mutations(), static fn( $request ): bool => 'DELETE' === $request[0] && str_ends_with( $request[1], '/roles/' . TEST_MONTHLY ) ), 'Manual expiry cannot delete a just-renewed paid Monthly role' );

manual_fixture( false );
$GLOBALS['manual_refresh_callback'] = static function (): void {
    if ( in_array( TEST_FREE, $GLOBALS['member_roles'], true ) ) { $GLOBALS['manual_state'] = null; }
};
TC_Woo_Bridge::sync_user( TEST_USER );
verify( in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ) && ! array_filter( mutations(), static fn( $request ): bool => 'DELETE' === $request[0] && str_ends_with( $request[1], '/roles/' . TEST_MONTHLY ) ), 'A later external grant which relinquishes manual ownership cannot be deleted by stale expiry work' );

manual_fixture();
$GLOBALS['manual_state'] = null;
$before = count( mutations() );
TC_Woo_Bridge::sync_user( TEST_USER );
verify( in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ) && ! array_filter( array_slice( mutations(), $before ), static fn( $request ): bool => 'DELETE' === $request[0] ), 'An unproven external Monthly role is not adopted or deleted' );
verify( null === TC_Woo_Bridge::access_constraint( 'monthly', TEST_USER ), 'Legacy untracked roles retain their existing external entitlement policy' );

manual_fixture( false );
$GLOBALS['member_roles'] = array( TEST_MONTHLY, TEST_LIFETIME );
verify( false !== TC_Woo_Bridge::access_constraint( 'monthly', TEST_USER ) && false !== TC_Woo_Bridge::access_constraint( 'lifetime', TEST_USER ), 'A separately verified external Lifetime badge is not denied solely by an expired Monthly gift' );
TC_Woo_Bridge::sync_user( TEST_USER );
verify( in_array( TEST_LIFETIME, $GLOBALS['member_roles'], true ) && ! in_array( TEST_FREE, $GLOBALS['member_roles'], true ) && ! in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ), 'External Lifetime remains VIP while only the expired manual Monthly role is removed' );

manual_fixture();
TC_Woo_Bridge::queue_manual_monthly( TEST_USER );
verify( '1' !== get_user_meta( TEST_USER, '_tc_woo_tracked', true ) && ! $GLOBALS['requests'], 'A manual grant queues synchronization without adopting the customer as paid or making inline Discord requests' );
verify( count( $GLOBALS['queue'] ) === 1 && count( $GLOBALS['as_queue'] ) === 1, 'Manual changes queue both the existing async worker and WP fallback' );
TC_Woo_Bridge::queue_manual_monthly( TEST_USER );
verify( count( $GLOBALS['queue'] ) === 1 && count( $GLOBALS['as_queue'] ) === 1, 'Repeated manual notifications do not duplicate queued work' );

manual_fixture( false, true, true );
$GLOBALS['manual_state'] = null;
update_user_meta( TEST_USER, '_tc_woo_manual_owned', '1' );
$GLOBALS['subscription_failure'] = true;
$manual_preserved_ownership = get_user_meta( TEST_USER, '_tc_woo_owned_roles', true );
TC_Woo_Bridge::sync_user( TEST_USER );
verify( ! mutations() && get_user_meta( TEST_USER, '_tc_woo_owned_roles', true ) === $manual_preserved_ownership && '1' === get_user_meta( TEST_USER, '_tc_woo_manual_owned', true ), 'Unknown billing preserves ownership metadata as well as Discord roles' );

foreach ( array( '', TEST_MONTHLY, TEST_LIFETIME ) as $manual_bad_free ) {
    manual_fixture( false );
    $GLOBALS['discord_override'] = array( 'free_role' => $manual_bad_free );
    TC_Woo_Bridge::sync_user( TEST_USER );
    verify( in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ) && ! mutations() && 'manual_monthly_free_unconfigured' === get_user_meta( TEST_USER, '_tc_woo_sync_error', true ), 'An invalid or overlapping Free role cannot leave an expired gift holder without the fallback' );
}
unset( $GLOBALS['discord_override'] );

manual_fixture( false, true, true );
$GLOBALS['manual_state'] = null;
$GLOBALS['manual_refresh_callback'] = static function (): void {
    $GLOBALS['manual_state'] = array( 'active' => true, 'until' => time() + 30 * 86400, 'managed' => true );
};
TC_Woo_Bridge::sync_user( TEST_USER );
verify( $GLOBALS['manual_refresh_calls'] > 0 && in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ) && ! mutations(), 'Paid expiry discovers a new Owner gift even when no manual record existed at the start' );

manual_fixture( false, true, true );
$GLOBALS['manual_state'] = null;
$GLOBALS['manual_refresh_ok'] = false;
TC_Woo_Bridge::sync_user( TEST_USER );
verify( ! mutations() && in_array( TEST_MONTHLY, $GLOBALS['member_roles'], true ), 'An incomplete first manual backfill cannot delete a paid-owned Monthly role' );

echo 'Manual Monthly bridge: ' . ( $GLOBALS['assertions'] - $manual_baseline ) . " assertions PASS (real bridge, isolated manual-service/payment/Discord fixtures).\n";
