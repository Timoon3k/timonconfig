<?php
/** Isolated real service code; in-memory WordPress/Discord fixtures, no users, HTTP, payments or database. */
declare( strict_types=1 );
define( 'ABSPATH', __DIR__ . '/' );
define( 'TIMONCONFIGS_WOO_DISCORD_BOT_TOKEN', 'LOCAL_QA_SYNTHETIC_TOKEN' );
const GUILD = '111111111111111111';
const MONTHLY = '222222222222222222';
const FREE_ROLE = '333333333333333333';
const LIFETIME = '444444444444444444';
const OWNER = '555555555555555555';
const BOT = '666666666666666666';
const OTHER = '777777777777777777';
const LINKED = '888888888888888888';
const UNLINKED = '999999999999999999';
const MEMBER_UID = 42;

class WP_Error {
    public function __construct( private string $code, private string $message = '', private mixed $data = null ) {}
    public function get_error_code(): string { return $this->code; }
    public function get_error_data(): mixed { return $this->data; }
}
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function absint( $value ): int { return abs( (int) $value ); }
function add_filter( ...$args ): void {}
function add_action( ...$args ): void { $GLOBALS['hooks'][] = $args; }
function do_action( $hook, ...$args ): void { $GLOBALS['actions'][] = array( $hook, $args ); }
function get_option( $key, $default = false ): mixed { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value, ...$args ): bool { $GLOBALS['options'][ $key ] = $value; return true; }
function add_option( $key, $value, ...$args ): bool { if ( array_key_exists( $key, $GLOBALS['options'] ) ) { return false; } $GLOBALS['options'][ $key ] = $value; return true; }
function get_user_meta( $uid, $key, ...$args ): mixed { return $GLOBALS['meta'][ $uid ][ $key ] ?? ''; }
function update_user_meta( $uid, $key, $value ): bool { $GLOBALS['meta'][ $uid ][ $key ] = $value; return true; }
function delete_user_meta( $uid, $key ): bool { unset( $GLOBALS['meta'][ $uid ][ $key ] ); return true; }
function wp_cache_delete( ...$args ): bool { return true; }
function wp_next_scheduled( $hook, $args = array() ): int|false { return $GLOBALS['queue'][ $hook . serialize( $args ) ] ?? false; }
function wp_schedule_single_event( $at, $hook, $args = array() ): bool { $GLOBALS['queue'][ $hook . serialize( $args ) ] = $at; return true; }
function wp_schedule_event( $at, $schedule, $hook, $args = array() ): bool { return wp_schedule_single_event( $at, $hook, $args ); }
function wp_unschedule_hook( $hook ): void { foreach ( array_keys( $GLOBALS['queue'] ) as $key ) { if ( str_starts_with( $key, $hook ) ) { unset( $GLOBALS['queue'][ $key ] ); } } }
function wp_remote_retrieve_response_code( $response ): int { return $response['code']; }
function wp_remote_retrieve_body( $response ): string { return $response['body']; }
function wp_remote_retrieve_header( $response, $key ): string { return (string) ( $response['headers'][ $key ] ?? '' ); }

final class MemoryWpdb {
    public string $options = 'wp_options';
    public function prepare( string $sql, ...$args ): string { return json_encode( array( $sql, $args ), JSON_THROW_ON_ERROR ); }
    public function get_var( string $prepared ): mixed {
        list( $sql, $args ) = json_decode( $prepared, true, 512, JSON_THROW_ON_ERROR );
        if ( ! str_starts_with( $sql, 'SELECT option_value FROM wp_options WHERE option_name = %s' ) ) { throw new RuntimeException( 'Unexpected fixture SQL.' ); }
        return $GLOBALS['options'][ $args[0] ] ?? null;
    }
    public function query( string $prepared ): int {
        list( $sql, $args ) = json_decode( $prepared, true, 512, JSON_THROW_ON_ERROR );
        if ( ! str_starts_with( $sql, 'DELETE FROM wp_options WHERE option_name = %s AND option_value = %s' ) ) { throw new RuntimeException( 'Unexpected fixture mutation SQL.' ); }
        if ( ( $GLOBALS['options'][ $args[0] ] ?? null ) !== $args[1] ) { return 0; }
        unset( $GLOBALS['options'][ $args[0] ] ); return 1;
    }
}
$GLOBALS['wpdb'] = new MemoryWpdb();
$checks = 0;
function check( bool $ok, string $message ): void {
    global $checks; ++$checks;
    if ( ! $ok ) { throw new RuntimeException( $message ); }
}
function event_id( int $at, int $sequence = 0 ): string { return (string) ( ( $at - 1420070400 ) * 1000 * 4194304 + $sequence ); }
function event( string $target, int $at, string $actor = OWNER, string $kind = '$add', string $role = MONTHLY, int $sequence = 0 ): array {
    return array( 'id' => event_id( $at, $sequence ), 'action_type' => 25, 'target_id' => $target, 'user_id' => $actor,
        'changes' => array( array( 'key' => $kind, 'new_value' => array( array( 'id' => $role ) ) ) ) );
}
function add_event( array $event ): void { $GLOBALS['events'][] = $event; }
function compare_id( string $a, string $b ): int { return strlen( $a ) <=> strlen( $b ) ?: strcmp( $a, $b ); }
function record_key( string $id = UNLINKED ): string { return '_tc_manual_monthly_' . hash( 'sha256', GUILD . ':' . MONTHLY . ':' . $id ); }
function record( string $id = UNLINKED ): array { return get_option( record_key( $id ), array() ); }
function writes(): array { return array_values( array_filter( $GLOBALS['requests'], static fn( array $r ): bool => 'GET' !== $r[0] ) ); }
function reset_fixture(): void {
    $GLOBALS['options'] = array( 'timonconfigs_discord' => array( 'guild_id' => GUILD, 'monthly_role' => MONTHLY, 'free_role' => FREE_ROLE, 'lifetime_role' => LIFETIME, 'owner_ids' => OWNER ), '_tc_discord_binding_' . LINKED => MEMBER_UID );
    $GLOBALS['meta'] = array( MEMBER_UID => array( '_tc_discord_id' => LINKED ) );
    $GLOBALS['events'] = array(); $GLOBALS['queue'] = array(); $GLOBALS['actions'] = array(); $GLOBALS['requests'] = array();
    $GLOBALS['roles'] = array( UNLINKED => array( MONTHLY ), LINKED => array( MONTHLY ) );
    $GLOBALS['audit_error'] = 0; $GLOBALS['audit_malformed'] = false; $GLOBALS['owner_bot'] = false;
    $GLOBALS['fail_put'] = false; $GLOBALS['ignore_put'] = false; $GLOBALS['member_error'] = 0;
    $GLOBALS['intercept'] = null; $GLOBALS['hooks'] = array();
}
function wp_remote_request( string $url, array $args ): array|WP_Error {
    $method = $args['method']; $GLOBALS['requests'][] = array( $method, $url );
    if ( $GLOBALS['intercept'] ) { ( $GLOBALS['intercept'] )( $method, $url ); }
    if ( str_contains( $url, '/audit-logs?' ) ) {
        if ( $GLOBALS['audit_error'] ) { return array( 'code' => $GLOBALS['audit_error'], 'body' => '{"retry_after":123}', 'headers' => array() ); }
        if ( $GLOBALS['audit_malformed'] ) { return array( 'code' => 200, 'body' => '{"audit_log_entries":"bad"}' ); }
        parse_str( parse_url( $url, PHP_URL_QUERY ), $query );
        $entries = $GLOBALS['events']; usort( $entries, static fn( array $a, array $b ): int => -compare_id( $a['id'], $b['id'] ) );
        if ( ! empty( $query['before'] ) ) { $entries = array_values( array_filter( $entries, static fn( array $e ): bool => compare_id( $e['id'], $query['before'] ) < 0 ) ); }
        return array( 'code' => 200, 'body' => json_encode( array( 'audit_log_entries' => array_slice( $entries, 0, 100 ) ) ) );
    }
    if ( str_ends_with( $url, '/users/@me' ) ) { return array( 'code' => 200, 'body' => json_encode( array( 'id' => BOT, 'bot' => true ) ) ); }
    if ( str_ends_with( $url, '/members/' . OWNER ) ) { return array( 'code' => 200, 'body' => json_encode( array( 'user' => array( 'id' => OWNER, 'bot' => $GLOBALS['owner_bot'] ), 'roles' => array() ) ) ); }
    if ( preg_match( '~/members/([0-9]+)(?:/roles/([0-9]+))?$~D', $url, $match ) ) {
        $id = $match[1];
        if ( 'GET' === $method ) {
            if ( $GLOBALS['member_error'] ) { return array( 'code' => $GLOBALS['member_error'], 'body' => '{}' ); }
            return array( 'code' => 200, 'body' => json_encode( array( 'user' => array( 'id' => $id ), 'roles' => $GLOBALS['roles'][ $id ] ?? array() ) ) );
        }
        if ( ! isset( $match[2] ) || ! in_array( $match[2], array( FREE_ROLE, MONTHLY ), true ) ) { throw new RuntimeException( 'Out-of-scope role mutation.' ); }
        if ( 'PUT' === $method ) {
            if ( $GLOBALS['fail_put'] ) { return array( 'code' => 403, 'body' => '{}' ); }
            if ( ! $GLOBALS['ignore_put'] ) { $GLOBALS['roles'][ $id ][] = $match[2]; $GLOBALS['roles'][ $id ] = array_values( array_unique( $GLOBALS['roles'][ $id ] ) ); }
        } elseif ( 'DELETE' === $method ) { $GLOBALS['roles'][ $id ] = array_values( array_diff( $GLOBALS['roles'][ $id ], array( $match[2] ) ) ); }
        else { throw new RuntimeException( 'Unexpected role method.' ); }
        return array( 'code' => 204, 'body' => '' );
    }
    throw new RuntimeException( 'Unexpected external fixture request.' );
}
require __DIR__ . '/../wp-content/plugins/timonconfigs-core/includes/class-tc-manual-monthly.php';
$poll_method = new ReflectionMethod( TC_Manual_Monthly::class, 'poll' );
function poll(): bool { global $poll_method; return $poll_method->invoke( null ); }

reset_fixture();
$grant = event( LINKED, time() - 100 ); add_event( $grant );
check( poll(), 'A complete Owner audit scan succeeds.' );
$status = TC_Manual_Monthly::status( MEMBER_UID );
check( $status && $status['active'] && $status['until'] === event_time_fixture( $grant ) + 30 * 86400, 'Linked manual period starts at the actual Owner event and lasts thirty days.' );
check( ! writes() && count( $GLOBALS['actions'] ) === 1, 'Audit import only queues linked synchronization; it does not write roles.' );
$before = count( $GLOBALS['requests'] ); TC_Manual_Monthly::status( MEMBER_UID );
check( count( $GLOBALS['requests'] ) === $before, 'Status getter performs no inline HTTP.' );
check( poll() && TC_Manual_Monthly::status( MEMBER_UID )['until'] === $status['until'], 'Repeated import never extends a period.' );
add_event( event( LINKED, time() - 99, BOT ) ); check( poll(), 'Confirmed own-bot restoration is imported.' );
check( TC_Manual_Monthly::status( MEMBER_UID )['until'] === $status['until'], 'Own bot restores the role without restarting the Owner period.' );
add_event( event( LINKED, time() - 98, OTHER ) ); check( poll() && null === TC_Manual_Monthly::status( MEMBER_UID ), 'A later unrelated actor add disowns the manual period.' );
add_event( event( LINKED, time() - 97 ) ); check( poll() && TC_Manual_Monthly::status( MEMBER_UID )['until'] > $status['until'], 'A later verified Owner regrant starts its own new period.' );
add_event( event( LINKED, time() - 96, OWNER, '$remove' ) );
check( poll() && TC_Manual_Monthly::status( MEMBER_UID )['active'] === false && TC_Manual_Monthly::status( MEMBER_UID )['managed'], 'A role removal clears manual access without losing expiry ownership.' );
TC_Manual_Monthly::sync_discord( LINKED ); check( ! writes(), 'Linked members never enter Discord-only role mutations.' );

reset_fixture();
$original = event( LINKED, time() - 200 ); add_event( $original ); add_event( event( LINKED, time() - 100, BOT ) );
check( poll() && TC_Manual_Monthly::status( MEMBER_UID )['until'] === event_time_fixture( $original ) + 30 * 86400, 'First descending backfill recovers Owner provenance below an own-bot add.' );
reset_fixture(); add_event( $original ); add_event( event( LINKED, time() - 100, OWNER, '$remove' ) );
check( poll() && TC_Manual_Monthly::status( MEMBER_UID )['active'] === false, 'First descending backfill recovers the inactive Owner period below a removal.' );
reset_fixture(); add_event( $original ); add_event( event( LINKED, time() - 150, OTHER ) ); add_event( event( LINKED, time() - 100, BOT ) );
check( poll() && null === TC_Manual_Monthly::status( MEMBER_UID ), 'An intervening external grant blocks adoption of an older Owner period.' );
reset_fixture(); $GLOBALS['owner_bot'] = true; add_event( event( LINKED, time() - 100 ) );
check( poll() && null === TC_Manual_Monthly::status( MEMBER_UID ), 'An allowlisted actor which is actually a bot is not adopted as an Owner gift.' );

reset_fixture();
$expired = event( UNLINKED, time() - 31 * 86400 ); add_event( $expired );
check( poll() && record()['kind'] === 'grant', 'A Discord-only Owner grant is persisted without a WordPress account.' );
TC_Manual_Monthly::sync_discord( UNLINKED );
$changes = writes();
check( count( $changes ) === 2 && $changes[0][0] === 'PUT' && str_ends_with( $changes[0][1], '/roles/' . FREE_ROLE ) && $changes[1][0] === 'DELETE' && str_ends_with( $changes[1][1], '/roles/' . MONTHLY ), 'Expired Discord-only Monthly establishes Free before removing Monthly.' );
check( $GLOBALS['roles'][ UNLINKED ] === array( FREE_ROLE ), 'Discord-only expiry ends with Free Member.' );
$before = count( writes() ); TC_Manual_Monthly::sync_discord( UNLINKED );
check( count( writes() ) === $before, 'A repeated expiry run is idempotent.' );
check( count( $GLOBALS['meta'] ) === 1 && count( array_filter( array_keys( $GLOBALS['options'] ), static fn( string $key ): bool => str_starts_with( $key, '_tc_discord_binding_' ) ) ) === 1, 'Discord-only import creates no fake website accounts or bindings.' );

foreach ( array( 'failure', 'unconfirmed', 'lifetime', 'bound', 'mismatch', 'new-grant', 'new-binding', 'new-lease', 'audit-error', 'member-error' ) as $scenario ) {
    reset_fixture(); add_event( event( UNLINKED, time() - 31 * 86400 ) ); check( poll(), 'Scenario import: ' . $scenario );
    if ( 'failure' === $scenario ) { $GLOBALS['fail_put'] = true; }
    if ( 'unconfirmed' === $scenario ) { $GLOBALS['ignore_put'] = true; }
    if ( 'lifetime' === $scenario ) { $GLOBALS['roles'][ UNLINKED ][] = LIFETIME; }
    if ( in_array( $scenario, array( 'bound', 'mismatch' ), true ) ) {
        $GLOBALS['options']['_tc_discord_binding_' . UNLINKED] = 99;
        if ( 'bound' === $scenario ) { $GLOBALS['meta'][99]['_tc_discord_id'] = UNLINKED; }
    }
    if ( 'audit-error' === $scenario ) { $GLOBALS['audit_error'] = 403; }
    if ( 'member-error' === $scenario ) { $GLOBALS['member_error'] = 404; }
    if ( in_array( $scenario, array( 'new-grant', 'new-binding', 'new-lease' ), true ) ) {
        $GLOBALS['intercept'] = static function ( string $method, string $url ) use ( $scenario ): void {
            if ( 'PUT' !== $method || ! str_ends_with( $url, '/roles/' . FREE_ROLE ) ) { return; }
            if ( 'new-grant' === $scenario ) { add_event( event( UNLINKED, time() - 1 ) ); }
            if ( 'new-binding' === $scenario ) { $GLOBALS['options']['_tc_discord_binding_' . UNLINKED] = 99; $GLOBALS['meta'][99]['_tc_discord_id'] = UNLINKED; }
            if ( 'new-lease' === $scenario ) { $GLOBALS['options'][record_key() . '_lock'] = ( time() + 120 ) . ':replacement'; }
        };
    }
    TC_Manual_Monthly::sync_discord( UNLINKED );
    if ( 'lifetime' === $scenario ) {
        check( count( writes() ) === 1 && writes()[0][0] === 'DELETE' && in_array( LIFETIME, $GLOBALS['roles'][ UNLINKED ], true ) && ! in_array( FREE_ROLE, $GLOBALS['roles'][ UNLINKED ], true ), 'Lifetime stays VIP while expired Monthly is removed, with no Free grant.' );
    } else {
        check( count( array_filter( writes(), static fn( array $r ): bool => 'DELETE' === $r[0] ) ) === 0, $scenario . ' prevents the destructive Monthly removal.' );
        check( in_array( MONTHLY, $GLOBALS['roles'][ UNLINKED ], true ), $scenario . ' preserves Monthly for safe retry or paid reconciliation.' );
    }
    if ( 'new-lease' === $scenario ) { check( str_ends_with( get_option( record_key() . '_lock' ), ':replacement' ), 'An old expiry worker cannot release a replacement worker lease.' ); }
    if ( 'member-error' === $scenario ) {
        $before = count( $GLOBALS['requests'] ); TC_Manual_Monthly::sync_discord( UNLINKED );
        check( count( $GLOBALS['requests'] ) === $before, 'A member/API failure backs off even when another expiry callback runs early.' );
    }
    if ( 'failure' === $scenario ) {
        $health = TC_Manual_Monthly::diagnostics();
        check( $health['error'] === '' && $health['role_errors'] === 1 && $health['role_error'] === 'manual_monthly_http_403', 'Role permission failures remain visible separately from a successful audit import.' );
    }
}

foreach ( array( 'changes', 'new_value', 'role_id', 'action_type', 'actor' ) as $malformed ) {
    reset_fixture(); add_event( event( UNLINKED, time() - 31 * 86400 ) ); check( poll(), 'Malformed-response fixture has an old proven lease.' );
    $new = event( UNLINKED, time() - 1 );
    if ( 'changes' === $malformed ) { $new['changes'] = 'bad'; }
    if ( 'new_value' === $malformed ) { $new['changes'][0]['new_value'] = 'bad'; }
    if ( 'role_id' === $malformed ) { $new['changes'][0]['new_value'][0]['id'] = 'bad'; }
    if ( 'action_type' === $malformed ) { unset( $new['action_type'] ); }
    if ( 'actor' === $malformed ) { $new['user_id'] = null; }
    add_event( $new ); TC_Manual_Monthly::sync_discord( UNLINKED );
    check( ! writes(), 'Malformed ' . $malformed . ' never proves there is no newer grant.' );
    check( get_option( 'tc_manual_monthly_audit_state' )['error'] !== '', 'Malformed ' . $malformed . ' records safe retry diagnostics.' );
}

reset_fixture(); add_event( event( UNLINKED, time() - 31 * 86400 ) ); check( poll(), 'Retention-gap fixture starts from a proven period.' );
$state = get_option( 'tc_manual_monthly_audit_state' ); $state['complete_at'] = time() - 46 * 86400; update_option( 'tc_manual_monthly_audit_state', $state );
// Its actual source is outside retained coverage; no later role owner can now be established.
$stored = record(); $stored['grant_at'] = time() - 60 * 86400; $stored['grant_id'] = event_id( $stored['grant_at'] ); $stored['grant_until'] = $stored['grant_at'] + 30 * 86400; update_option( record_key(), $stored );
$GLOBALS['events'] = array(); TC_Manual_Monthly::sync_discord( UNLINKED );
check( ! writes(), 'A polling gap exceeding audit retention never deletes an unprovable current role.' );
$GLOBALS['options']['_tc_discord_binding_' . UNLINKED] = 99; $GLOBALS['meta'][99]['_tc_discord_id'] = UNLINKED;
$uncertain = TC_Manual_Monthly::status( 99 );
check( $uncertain && $uncertain['managed'] && ! $uncertain['active'] && $uncertain['review_required'], 'A known expired gift keeps website access locked while remote role ownership requires review.' );
check( ! TC_Manual_Monthly::refresh_member( 99 ), 'Fresh head reads cannot reconstruct events missing from retention.' );
add_event( event( UNLINKED, time() - 1 ) );
check( TC_Manual_Monthly::refresh_member( 99 ) && TC_Manual_Monthly::status( 99 )['active'], 'A new proven Owner grant resolves old retention uncertainty.' );

reset_fixture();
for ( $i = 0; $i < 301; ++$i ) { add_event( event( UNLINKED, time() - 1000 + $i, OTHER, '$add', FREE_ROLE ) ); }
$oldest = event( LINKED, time() - 1100 ); add_event( $oldest );
check( ! poll() && TC_Manual_Monthly::health()['backlog'], 'More than three audit pages create a durable resumable backlog.' );
$fresh = event( LINKED, time() - 1 ); add_event( $fresh );
check( poll() && ! TC_Manual_Monthly::health()['backlog'], 'A resumed backlog finishes and then reads the fresh head before proving completeness.' );
check( TC_Manual_Monthly::status( MEMBER_UID )['grant_event'] === $fresh['id'], 'New grants arriving during pagination are not skipped.' );

reset_fixture(); $GLOBALS['audit_error'] = 429;
check( ! poll() && get_option( 'tc_manual_monthly_audit_state' )['retry_at'] >= time() + 120, 'Discord rate limits preserve Retry-After backoff.' );
$before = count( $GLOBALS['requests'] ); check( ! poll() && count( $GLOBALS['requests'] ) === $before, 'Backoff prevents repeated rate-limited requests.' );
check( ! str_contains( json_encode( TC_Manual_Monthly::diagnostics() ), 'LOCAL_QA_SYNTHETIC_TOKEN' ), 'Diagnostics never expose the bot token.' );

reset_fixture(); add_event( event( LINKED, time() - 1 ) ); check( poll(), 'Lifecycle fixture imports its manual period.' );
$saved_record = record( LINKED );
TC_Manual_Monthly::init(); TC_Manual_Monthly::schedule();
$first_schedule = wp_next_scheduled( 'tc_manual_monthly_poll' ); TC_Manual_Monthly::schedule();
check( $first_schedule && $first_schedule === wp_next_scheduled( 'tc_manual_monthly_poll' ), 'Repeated initialization does not move or duplicate the reconciliation schedule.' );
wp_schedule_single_event( time() + 60, 'tc_manual_monthly_sync_discord', array( UNLINKED ) );
wp_schedule_single_event( time() + 60, 'tc_manual_monthly_continue' );
TC_Manual_Monthly::deactivate();
check( ! $GLOBALS['queue'], 'Deactivation removes all service jobs, including jobs with member arguments.' );
check( record( LINKED ) === $saved_record, 'Deactivation preserves the original grant deadline and audit proof.' );
$GLOBALS['options']['_tc_manual_monthly_audit_lock'] = ( time() + 60 ) . ':another-worker';
$before = count( $GLOBALS['requests'] );
check( ! poll() && count( $GLOBALS['requests'] ) === $before, 'A concurrent global audit worker prevents duplicate requests and imports.' );

echo 'Manual Monthly service: ' . $checks . " assertions passed; in-memory fixtures only, no accounts, payments or external requests.\n";
function event_time_fixture( array $event ): int { return 1420070400 + intdiv( (int) $event['id'], 4194304000 ); }
