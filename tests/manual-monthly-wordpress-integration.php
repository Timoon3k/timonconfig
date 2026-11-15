<?php
/** Actual disposable WordPress/importer/access APIs; only Discord HTTP is simulated. */
defined( 'ABSPATH' ) || exit;
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'http://127.0.0.1:8080/' !== home_url( '/' ) ) {
    throw new RuntimeException( 'Disposable localhost WordPress on port 8080 required.' );
}
if ( ! class_exists( 'TC_Manual_Monthly' ) || ! class_exists( 'TC_Config_Content' ) || ! class_exists( 'TC_Downloads' ) ) {
    throw new RuntimeException( 'Load the current Core modules before this test.' );
}
if ( defined( 'TIMONCONFIGS_WOO_DISCORD_BOT_TOKEN' ) || defined( 'TIMONCONFIGS_BILLING_LIVE_DISCORD_BOT_TOKEN' ) ) {
    throw new RuntimeException( 'This fixture must not run with a configured real bot token.' );
}
define( 'TIMONCONFIGS_WOO_DISCORD_BOT_TOKEN', 'LOCAL_QA_ONLY_NO_REAL_DISCORD_TOKEN' );

$manual_wp_checks = 0;
$manual_wp_assert = static function ( bool $condition, string $message ) use ( &$manual_wp_checks ): void {
    if ( ! $condition ) { throw new RuntimeException( 'Manual Monthly WordPress: ' . $message ); }
    ++$manual_wp_checks;
};
$manual_wp_tag = 'manual-wp-' . bin2hex( random_bytes( 10 ) );
$manual_wp_uid = 0; $manual_wp_post = 0; $manual_wp_claims = array();
$manual_wp_discord = (string) random_int( 600000000000000000, 699999999999999999 );
$manual_wp_owner = (string) random_int( 700000000000000000, 799999999999999999 );
$manual_wp_bot = '899999999999999990';
$manual_wp_guild = '899999999999999991';
$manual_wp_roles = array( 'free' => '899999999999999992', 'monthly' => '899999999999999993', 'lifetime' => '899999999999999994', 'owner' => '899999999999999995' );
$manual_wp_original_user = get_current_user_id();
$manual_wp_original_cookie = $_COOKIE[ LOGGED_IN_COOKIE ] ?? null;
$manual_wp_original_get = $_GET;
$manual_wp_requests = array(); $manual_wp_mutations = 0; $manual_wp_notifications = 0;
$manual_wp_audits = array(); $manual_wp_replace_lease = null;
$manual_wp_binding_owned = false;
$manual_wp_hooks = array( 'tc_manual_monthly_poll', 'tc_manual_monthly_continue', 'tc_manual_monthly_due', 'tc_manual_monthly_sync_discord', 'tc_woo_sync_one', 'tc_download_cleanup' );
$manual_wp_cron = array();
foreach ( _get_cron_array() as $timestamp => $hooks ) {
    foreach ( $manual_wp_hooks as $hook ) {
        foreach ( $hooks[ $hook ] ?? array() as $event ) { $manual_wp_cron[] = array( $timestamp, $hook, $event ); }
    }
}

global $wpdb;
$manual_wp_option_names = array( 'timonconfigs_discord', 'timonconfigs_woo', 'timonconfigs_page_seo_queue', 'timonconfigs_page_seo_state', '_tc_page_seo_lock', '_transient_tc_discord_last_failure', '_transient_timeout_tc_discord_last_failure' );
$manual_wp_option_where = $wpdb->prepare(
    'option_name LIKE %s OR option_name LIKE %s OR option_name IN (' . implode( ',', array_fill( 0, count( $manual_wp_option_names ), '%s' ) ) . ')',
    array_merge( array( $wpdb->esc_like( '_tc_manual_monthly_' ) . '%', $wpdb->esc_like( 'tc_manual_monthly_' ) . '%' ), $manual_wp_option_names )
);
$manual_wp_read_options = static function () use ( $wpdb, $manual_wp_option_where ): array {
    return $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE $manual_wp_option_where ORDER BY option_name", ARRAY_A );
};
$manual_wp_options = $manual_wp_read_options();
if ( false !== get_option( '_tc_manual_monthly_audit_lock', false ) ) { throw new RuntimeException( 'An existing audit worker owns the local database; try after it finishes.' ); }

$manual_wp_encrypt = static function ( string $value ): string {
    return ( new ReflectionMethod( TC_Discord::class, 'encrypt' ) )->invoke( null, $value );
};
$manual_wp_snowflake = static fn( int $timestamp, int $sequence = 0 ): string => (string) ( ( $timestamp - 1420070400 ) * 1000 * 4194304 + $sequence );
$manual_wp_event = static function ( int $timestamp, int $sequence = 0 ) use ( $manual_wp_snowflake, $manual_wp_discord, $manual_wp_owner, $manual_wp_roles ): array {
    return array( 'id' => $manual_wp_snowflake( $timestamp, $sequence ), 'action_type' => 25, 'target_id' => $manual_wp_discord,
        'user_id' => $manual_wp_owner, 'changes' => array( array( 'key' => '$add', 'new_value' => array( array( 'id' => $manual_wp_roles['monthly'] ) ) ) ) );
};
$manual_wp_response = static fn( array $data ): array => array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( $data ), 'headers' => array() );
$manual_wp_http = static function ( $pre, $args, $url ) use ( &$manual_wp_requests, &$manual_wp_mutations, &$manual_wp_audits, &$manual_wp_replace_lease, $manual_wp_discord, $manual_wp_owner, $manual_wp_bot, $manual_wp_guild, $manual_wp_roles, $manual_wp_response ): array|WP_Error {
    $method = strtoupper( $args['method'] ?? 'GET' );
    $manual_wp_requests[] = array( $method, $url );
    if ( 'GET' !== $method ) { ++$manual_wp_mutations; return new WP_Error( 'manual_wp_unexpected_write', 'No Discord role writes are permitted in this integration fixture.' ); }
    $api = 'https://discord.com/api/v10';
    if ( str_starts_with( $url, $api . '/guilds/' . $manual_wp_guild . '/audit-logs?' ) ) {
        if ( $manual_wp_replace_lease ) { update_option( '_tc_manual_monthly_audit_lock', $manual_wp_replace_lease, false ); $manual_wp_replace_lease = null; }
        parse_str( wp_parse_url( $url, PHP_URL_QUERY ) ?: '', $query );
        $entries = array_values( array_filter( $manual_wp_audits, static fn( array $entry ): bool => empty( $query['before'] ) || strlen( $entry['id'] ) < strlen( $query['before'] ) || ( strlen( $entry['id'] ) === strlen( $query['before'] ) && strcmp( $entry['id'], $query['before'] ) < 0 ) ) );
        return $manual_wp_response( array( 'audit_log_entries' => array_slice( $entries, 0, 100 ) ) );
    }
    if ( $url === $api . '/guilds/' . $manual_wp_guild . '/members/' . $manual_wp_owner ) {
        return $manual_wp_response( array( 'user' => array( 'id' => $manual_wp_owner, 'bot' => false ), 'roles' => array( $manual_wp_roles['owner'] ) ) );
    }
    if ( $url === $api . '/users/@me' ) { return $manual_wp_response( array( 'id' => $manual_wp_bot, 'bot' => true ) ); }
    if ( $url === $api . '/users/@me/guilds/' . $manual_wp_guild . '/member' || $url === $api . '/guilds/' . $manual_wp_guild . '/members/' . $manual_wp_discord ) {
        return $manual_wp_response( array( 'user' => array( 'id' => $manual_wp_discord, 'bot' => false ), 'guild_id' => $manual_wp_guild, 'roles' => array( $manual_wp_roles['monthly'] ), 'joined_at' => '2026-01-01T00:00:00+00:00' ) );
    }
    throw new RuntimeException( 'Unexpected outbound request blocked by the manual Monthly fixture.' );
};
$manual_wp_home = static fn(): string => 'https://localhost:8080';
$manual_wp_observer = static function ( int $uid ) use ( &$manual_wp_notifications, &$manual_wp_uid ): void { if ( $uid === $manual_wp_uid ) { ++$manual_wp_notifications; } };
add_filter( 'option_home', $manual_wp_home );
add_filter( 'pre_http_request', $manual_wp_http, 1, 3 );
add_action( 'tc_manual_monthly_changed', $manual_wp_observer, 99, 1 );

try {
    // The snapshot is restored exactly, including each option's original autoload value.
    foreach ( $manual_wp_options as $row ) {
        if ( str_starts_with( $row['option_name'], '_tc_manual_monthly_' ) || str_starts_with( $row['option_name'], 'tc_manual_monthly_' ) ) { delete_option( $row['option_name'] ); }
    }
    update_option( 'timonconfigs_discord', array( 'enabled' => 1, 'staging_confirmed' => 1, 'client_id' => '899999999999999996', 'guild_id' => $manual_wp_guild,
        'free_role' => $manual_wp_roles['free'], 'monthly_role' => $manual_wp_roles['monthly'], 'lifetime_role' => $manual_wp_roles['lifetime'],
        'owner_role' => $manual_wp_roles['owner'], 'owner_ids' => $manual_wp_owner, 'secret_encrypted' => $manual_wp_encrypt( 'LOCAL-QA-OAUTH-SECRET' ) ), false );
    update_option( 'timonconfigs_woo', array( 'enabled' => 1, 'public_login' => 1, 'monthly_product' => 0, 'lifetime_product' => 0 ), false );
    $manual_wp_assert( false === get_option( '_tc_discord_binding_' . $manual_wp_discord, false ), 'the fixture identity is unused' );
    $manual_wp_binding_owned = true;
    wp_set_current_user( 0 );
    $bound = ( new ReflectionMethod( TC_Discord::class, 'bind' ) )->invoke( null, array( 'id' => $manual_wp_discord, 'username' => 'LOCAL QA manual Monthly member' ) );
    $manual_wp_assert( is_int( $bound ) && $bound > 0, 'the actual Discord binding creates a unique Subscriber' );
    $manual_wp_uid = $bound;
    update_user_meta( $manual_wp_uid, '_tc_manual_wordpress_fixture', $manual_wp_tag );
    $manual_wp_assert( array( 'subscriber' ) === get_userdata( $manual_wp_uid )->roles, 'the manual recipient has no WordPress administration role' );
    wp_set_current_user( $manual_wp_uid );
    $session = WP_Session_Tokens::get_instance( $manual_wp_uid )->create( time() + 3600 );
    $_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $manual_wp_uid, time() + 3600, 'logged_in', $session );
    update_user_meta( $manual_wp_uid, '_tc_discord_token', $manual_wp_encrypt( wp_json_encode( array( 'access_token' => 'LOCAL-QA-ACCESS', 'refresh_token' => 'LOCAL-QA-REFRESH', 'expires' => time() + 3600 ) ) ) );
    $manual_wp_assert( TC_Discord::is_ready(), 'real Discord entitlement validation is configured for the disposable fixture' );
    $manual_wp_post = wp_insert_post( array( 'post_type' => 'tc_config', 'post_status' => 'publish', 'post_title' => 'LOCAL QA manual Monthly access ' . $manual_wp_tag,
        'post_excerpt' => 'Disposable entitlement fixture.', 'meta_input' => array( 'tc_release_status' => 'available', 'tc_tier' => 'monthly', '_tc_manual_wordpress_fixture' => $manual_wp_tag ) ), true );
    $manual_wp_assert( is_int( $manual_wp_post ) && $manual_wp_post > 0, 'the disposable configuration is created' );
    $device = get_term_by( 'slug', 'xim-matrix', 'tc_device' );
    $manual_wp_assert( $device instanceof WP_Term && ! is_wp_error( wp_set_object_terms( $manual_wp_post, array( $device->term_id ), 'tc_device' ) ), 'an existing Matrix device term is assigned without seeding content' );
    $manual_wp_values = "LOCAL QA MATRIX VALUES\nA = <10>;\n  B = \\\"quoted\\\";\n";
    $manual_wp_assert( true === TC_Config_Content::save_fields( $manual_wp_post, array( 'tc_guide_content' => '<p>LOCAL QA Monthly guide</p>', 'tc_guide_visibility' => 'monthly', 'tc_values_content' => $manual_wp_values, 'tc_values_visibility' => 'monthly' ) ), 'real Guide/Values persistence accepts the synthetic release' );

    TC_Manual_Monthly::schedule();
    $manual_wp_assert( false !== wp_next_scheduled( 'tc_manual_monthly_poll' ), 'the real five-minute polling schedule is registered' );
    $manual_wp_assert( false !== has_action( 'tc_manual_monthly_poll', array( 'TC_Manual_Monthly', 'reconcile' ) ), 'WordPress cron dispatches the actual importer' );
    $manual_wp_audits = array( $manual_wp_event( time() - 30 * 86400 - 60 ) );
    do_action( 'tc_manual_monthly_poll' );
    $expired = TC_Manual_Monthly::status( $manual_wp_uid );
    $manual_wp_assert( is_array( $expired ) && false === $expired['active'] && $expired['until'] < time(), 'the actual Owner audit add imports a proven expired 30-day period' );
    $manual_wp_assert( $expired['until'] === $expired['granted_at'] + 30 * 86400, 'expiry derives from the original Discord event rather than first observation' );
    $manual_wp_assert( false === get_option( '_tc_manual_monthly_audit_lock', false ), 'the completed import releases its actual SQL lease' );
    $manual_wp_assert( $manual_wp_notifications > 0 && wp_next_scheduled( 'tc_woo_sync_one', array( $manual_wp_uid ) ), 'the linked imported grant queues the Woo role worker' );
    $discord_status = TC_Discord::status();
    $manual_wp_assert( 'monthly' === $discord_status['state'], 'the simulated Discord member still carries a real verified Monthly role' );
    $manual_wp_assert( false === TC_Woo_Bridge::access_constraint( 'monthly', $manual_wp_uid ), 'the expired manual period rejects that stale role before role cleanup' );
    foreach ( array( 'guide', 'values' ) as $kind ) {
        $content = TC_Config_Content::read( $manual_wp_post, $kind );
        $manual_wp_assert( is_wp_error( $content ) && 403 === ( $content->get_error_data()['status'] ?? 0 ), 'expired manual access denies protected ' . $kind . ' despite the stale Monthly role' );
    }
    $denied = TC_Downloads::mint( $manual_wp_post, TC_Downloads::MATRIX_TEXT_ID );
    $manual_wp_assert( is_wp_error( $denied ) && 'tc_download_access' === $denied->get_error_code(), 'the signed download entry point also denies the expired manual period' );
    update_post_meta( $manual_wp_post, '_tc_guide_visibility', 'free' );
    $manual_wp_assert( is_array( TC_Config_Content::read( $manual_wp_post, 'guide' ) ), 'explicit Free content remains available to the verified member' );
    update_post_meta( $manual_wp_post, '_tc_guide_visibility', 'monthly' );

    $manual_wp_audits = array( $manual_wp_event( time(), 1 ), $manual_wp_audits[0] );
    $manual_wp_assert( TC_Manual_Monthly::refresh_member( $manual_wp_uid ), 'a real fresh audit read imports the later Owner regrant' );
    $active = TC_Manual_Monthly::status( $manual_wp_uid );
    $manual_wp_assert( is_array( $active ) && true === $active['active'] && $active['source_event'] !== $expired['source_event'] && $active['until'] > time() + 29 * 86400, 'the new Owner add starts a distinct finite period' );
    $manual_wp_assert( false !== wp_next_scheduled( 'tc_manual_monthly_due', array( $manual_wp_discord, $active['source_event'] ) ), 'the actual grant expiration is scheduled with its source event' );
    delete_user_meta( $manual_wp_uid, '_tc_discord_attempt' ); delete_user_meta( $manual_wp_uid, '_tc_discord_status' );
    $manual_wp_assert( true === TC_Woo_Bridge::access_constraint( 'monthly', $manual_wp_uid ), 'the active manual period independently permits Monthly access' );
    $guide = TC_Config_Content::read( $manual_wp_post, 'guide' ); $values = TC_Config_Content::read( $manual_wp_post, 'values' );
    $manual_wp_assert( is_array( $guide ) && str_contains( $guide['html'], 'LOCAL QA Monthly guide' ), 'the active manual member can read the existing protected Guide' );
    $manual_wp_assert( is_array( $values ) && $values['text'] === $manual_wp_values && str_contains( $values['html'], '&lt;10&gt;' ), 'the active manual member receives exact Values copy text and escaped HTML' );
    $download = TC_Downloads::mint( $manual_wp_post, TC_Downloads::MATRIX_TEXT_ID );
    $manual_wp_assert( is_string( $download ), 'the active manual period can mint an actual session-bound Matrix TXT download' );
    $payload = json_decode( base64_decode( strtr( explode( '.', $download )[0], '-_', '+/' ) ), true );
    $manual_wp_claims[] = '_tc_download_claim_' . hash( 'sha256', $payload['n'] );
    $prepared = TC_Downloads::prepare( $download );
    $manual_wp_assert( is_array( $prepared ) && ( $prepared['text'] ?? '' ) === $manual_wp_values && ! isset( $prepared['path'] ), 'the real download preparation preserves original Values without a public file path' );
    $manual_wp_assert( is_wp_error( TC_Downloads::prepare( $download ) ), 'the manual member remains subject to one-use download claims' );
    $paid = TC_Woo_Bridge::paid_access( $manual_wp_uid );
    $manual_wp_assert( false === $paid['monthly'] && false === $paid['lifetime'], 'the actual importer creates no fake paid entitlement' );
    $until = $active['until'];
    $manual_wp_assert( TC_Manual_Monthly::refresh_member( $manual_wp_uid ) && $until === TC_Manual_Monthly::status( $manual_wp_uid )['until'], 'reimporting the same audit event does not extend its 30-day period' );

    $foreign = ( time() + 120 ) . ':' . bin2hex( random_bytes( 16 ) );
    add_option( '_tc_manual_monthly_audit_lock', $foreign, '', false );
    $before_http = count( $manual_wp_requests );
    $manual_wp_assert( ! TC_Manual_Monthly::refresh_member( $manual_wp_uid ) && get_option( '_tc_manual_monthly_audit_lock' ) === $foreign && count( $manual_wp_requests ) === $before_http, 'an existing live SQL lease blocks duplicate audit work without deleting the owner' );
    delete_option( '_tc_manual_monthly_audit_lock' );
    $replacement = ( time() + 120 ) . ':' . bin2hex( random_bytes( 16 ) );
    $manual_wp_replace_lease = $replacement;
    $manual_wp_assert( ! TC_Manual_Monthly::refresh_member( $manual_wp_uid ) && get_option( '_tc_manual_monthly_audit_lock' ) === $replacement, 'compare-and-delete preserves a replacement audit worker lease' );
    delete_option( '_tc_manual_monthly_audit_lock' );
    add_option( '_tc_manual_monthly_audit_lock', ( time() - 1 ) . ':' . bin2hex( random_bytes( 16 ) ), '', false );
    $manual_wp_assert( TC_Manual_Monthly::refresh_member( $manual_wp_uid ) && false === get_option( '_tc_manual_monthly_audit_lock', false ), 'an expired SQL lease is reclaimed and released by the successful new worker' );
    $manual_wp_assert( 0 === $manual_wp_mutations, 'all role operations remain queued; no Discord role PUT or DELETE occurs inline' );
    $manual_wp_assert( '1' !== get_user_meta( $manual_wp_uid, '_tc_woo_tracked', true ), 'manual imports do not label the recipient as a paid customer' );
} finally {
    remove_filter( 'pre_http_request', $manual_wp_http, 1 ); remove_filter( 'option_home', $manual_wp_home ); remove_action( 'tc_manual_monthly_changed', $manual_wp_observer, 99 );
    wp_set_current_user( 0 );
    foreach ( $manual_wp_claims as $claim ) { delete_option( $claim ); }
    if ( $manual_wp_uid ) {
        if ( class_exists( 'ActionScheduler' ) && function_exists( 'as_get_scheduled_actions' ) ) {
            foreach ( array( 'pending', 'in-progress', 'complete', 'failed', 'canceled' ) as $status ) {
                foreach ( as_get_scheduled_actions( array( 'hook' => 'tc_woo_sync_one', 'args' => array( $manual_wp_uid ), 'group' => 'timonconfigs', 'status' => $status, 'per_page' => 100 ), 'ids' ) as $action_id ) { ActionScheduler::store()->delete_action( $action_id ); }
            }
        }
        if ( $manual_wp_tag === get_user_meta( $manual_wp_uid, '_tc_manual_wordpress_fixture', true ) ) {
            WP_Session_Tokens::get_instance( $manual_wp_uid )->destroy_all();
            delete_option( '_tc_discord_lock_' . $manual_wp_uid );
            require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $manual_wp_uid );
        }
    }
    if ( is_int( $manual_wp_post ) && $manual_wp_post > 0 && $manual_wp_tag === get_post_meta( $manual_wp_post, '_tc_manual_wordpress_fixture', true ) ) { wp_delete_post( $manual_wp_post, true ); }
    if ( $manual_wp_binding_owned ) { delete_option( '_tc_discord_binding_' . $manual_wp_discord ); }
    foreach ( $manual_wp_hooks as $hook ) { wp_unschedule_hook( $hook ); }
    foreach ( $manual_wp_cron as [ $timestamp, $hook, $event ] ) {
        if ( $event['schedule'] ) { wp_schedule_event( $timestamp, $event['schedule'], $hook, $event['args'] ); }
        else { wp_schedule_single_event( $timestamp, $hook, $event['args'] ); }
    }
    foreach ( $manual_wp_read_options() as $row ) { delete_option( $row['option_name'] ); }
    foreach ( $manual_wp_options as $row ) {
        $wpdb->insert( $wpdb->options, $row, array( '%s', '%s', '%s' ) );
        wp_cache_delete( $row['option_name'], 'options' );
    }
    wp_cache_delete( 'alloptions', 'options' ); wp_cache_delete( 'notoptions', 'options' );
    $manual_wp_assert( $manual_wp_read_options() === $manual_wp_options, 'all private audit and settings options are restored byte-for-byte with original autoload metadata' );
    $manual_wp_assert( ! $manual_wp_uid || null === get_userdata( $manual_wp_uid ) || false === get_userdata( $manual_wp_uid ), 'the unique Subscriber fixture is removed' );
    $manual_wp_assert( ! $manual_wp_post || null === get_post( $manual_wp_post ), 'the marked configuration and revisions are removed' );
    $manual_wp_restored_cron = array();
    foreach ( _get_cron_array() as $timestamp => $hooks ) {
        foreach ( $manual_wp_hooks as $hook ) {
            foreach ( $hooks[ $hook ] ?? array() as $event ) { $manual_wp_restored_cron[] = serialize( array( $timestamp, $hook, $event ) ); }
        }
    }
    $manual_wp_expected_cron = array_map( 'serialize', $manual_wp_cron );
    sort( $manual_wp_restored_cron ); sort( $manual_wp_expected_cron );
    $manual_wp_assert( $manual_wp_restored_cron === $manual_wp_expected_cron, 'selected cron hooks and their original arguments are restored exactly' );
    $manual_wp_as_remaining = 0;
    if ( $manual_wp_uid && class_exists( 'ActionScheduler' ) && function_exists( 'as_get_scheduled_actions' ) ) {
        foreach ( array( 'pending', 'in-progress', 'complete', 'failed', 'canceled' ) as $status ) {
            $manual_wp_as_remaining += count( as_get_scheduled_actions( array( 'hook' => 'tc_woo_sync_one', 'args' => array( $manual_wp_uid ), 'group' => 'timonconfigs', 'status' => $status, 'per_page' => 100 ), 'ids' ) );
        }
    }
    $manual_wp_assert( 0 === $manual_wp_as_remaining, 'no Action Scheduler sync jobs remain for the unique fixture member' );
    wp_set_current_user( $manual_wp_original_user ); $_GET = $manual_wp_original_get;
    if ( null === $manual_wp_original_cookie ) { unset( $_COOKIE[ LOGGED_IN_COOKIE ] ); } else { $_COOKIE[ LOGGED_IN_COOKIE ] = $manual_wp_original_cookie; }
}
WP_CLI::success( "Manual Monthly WordPress: $manual_wp_checks assertions; actual importer, WordPress SQL/session/cron, protected fields and Matrix TXT; mocked Discord only; fixtures restored." );
