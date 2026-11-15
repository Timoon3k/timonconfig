<?php
/** Owner-granted Monthly periods; billing stays separate and Discord-only expiry is narrowly scoped. */
defined( 'ABSPATH' ) || exit;

final class TC_Manual_Monthly {
    private const META = '_tc_woo_manual_monthly';
    private const STATE = 'tc_manual_monthly_audit_state';
    private const LOCK = '_tc_manual_monthly_audit_lock';
    private const MEMBERS = 'tc_manual_monthly_members';
    private const PERIOD = 2592000; // Thirty days from the actual Discord audit event.
    private const PAGE_SIZE = 100;
    private const MAX_PAGES = 3;

    public static function init(): void {
        add_filter( 'cron_schedules', static function ( array $s ): array {
            $s['tc_manual_monthly_5min'] = array( 'interval' => 300, 'display' => 'TimonConfigs manual Monthly periods' );
            return $s;
        } );
        add_action( 'init', array( __CLASS__, 'schedule' ), 21 );
        add_action( 'tc_manual_monthly_poll', array( __CLASS__, 'reconcile' ) );
        add_action( 'tc_manual_monthly_continue', array( __CLASS__, 'reconcile' ) );
        add_action( 'tc_manual_monthly_due', array( __CLASS__, 'due' ), 10, 2 );
        add_action( 'tc_manual_monthly_sync_discord', array( __CLASS__, 'sync_discord' ), 10, 1 );
    }

    private static function snowflake( mixed $value ): bool {
        return is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]{16,19}$/D', $value );
    }
    private static function token(): string {
        foreach ( array( 'TIMONCONFIGS_WOO_DISCORD_BOT_TOKEN', 'TIMONCONFIGS_BILLING_LIVE_DISCORD_BOT_TOKEN' ) as $name ) {
            if ( defined( $name ) && is_string( constant( $name ) ) && '' !== trim( constant( $name ) ) ) { return trim( constant( $name ) ); }
        }
        return '';
    }
    private static function config(): ?array {
        $saved = get_option( 'timonconfigs_discord', array() );
        if ( ! is_array( $saved ) || ! self::snowflake( $saved['guild_id'] ?? null ) || ! self::snowflake( $saved['monthly_role'] ?? null ) ) { return null; }
        $owners = array();
        foreach ( preg_split( '/[\s,]+/', is_string( $saved['owner_ids'] ?? null ) ? $saved['owner_ids'] : '' ) ?: array() as $id ) {
            if ( self::snowflake( $id ) ) { $owners[] = $id; }
        }
        $owners = array_values( array_unique( $owners ) ); sort( $owners, SORT_STRING );
        return array( 'guild' => $saved['guild_id'], 'role' => $saved['monthly_role'], 'owners' => $owners,
            'free' => self::snowflake( $saved['free_role'] ?? null ) ? $saved['free_role'] : '',
            'lifetime' => self::snowflake( $saved['lifetime_role'] ?? null ) ? $saved['lifetime_role'] : '' );
    }
    private static function same_config( array $config ): bool { return $config === self::config(); }
    public static function is_configured(): bool {
        $config = self::config();
        return (bool) ( $config && $config['owners'] && self::token() );
    }
    private static function identity( int $uid ): string {
        $id = $uid > 0 ? get_user_meta( $uid, '_tc_discord_id', true ) : '';
        return self::snowflake( $id ) && (int) get_option( '_tc_discord_binding_' . $id ) === $uid ? $id : '';
    }
    private static function record_key( array $config, string $id ): string {
        return '_tc_manual_monthly_' . hash( 'sha256', $config['guild'] . ':' . $config['role'] . ':' . $id );
    }
    private static function record( array $config, string $id ): array {
        $record = get_option( self::record_key( $config, $id ), array() );
        return is_array( $record ) ? $record : array();
    }
    private static function bound_user( string $id ): int {
        $uid = (int) get_option( '_tc_discord_binding_' . $id );
        return $uid > 0 && self::identity( $uid ) === $id ? $uid : 0;
    }
    private static function compare( string $left, string $right ): int {
        return strlen( $left ) <=> strlen( $right ) ?: strcmp( $left, $right );
    }
    /** Decimal division avoids casting unsigned Discord snowflakes to a PHP integer. */
    private static function event_time( string $id ): int {
        $quotient = ''; $carry = 0;
        foreach ( str_split( $id ) as $digit ) {
            $value = $carry * 10 + (int) $digit;
            $quotient .= (string) intdiv( $value, 4194304 ); $carry = $value % 4194304;
        }
        return 1420070400 + intdiv( (int) ltrim( $quotient, '0' ), 1000 );
    }

    /** A pure, local read. Null means this service does not own the manual period. */
    public static function status( int $uid ): ?array {
        $config = self::config(); $id = self::identity( $uid );
        return $config && $id ? self::record_status( self::record( $config, $id ), $config, $id ) : null;
    }
    private static function record_status( array $record, array $config, string $id ): ?array {
        if ( ! $config || ! $id || ! is_array( $record ) ||
             ( $record['guild'] ?? '' ) !== $config['guild'] || ( $record['role'] ?? '' ) !== $config['role'] ||
             ( $record['discord_id'] ?? '' ) !== $id || ! self::snowflake( $record['event_id'] ?? null ) ||
             ! self::snowflake( $record['grant_id'] ?? null ) || ! self::snowflake( $record['actor'] ?? null ) ||
             ! in_array( $record['kind'] ?? '', array( 'grant', 'removed' ), true ) ||
             (int) ( $record['grant_at'] ?? 0 ) !== self::event_time( $record['grant_id'] ) ||
             (int) ( $record['grant_until'] ?? 0 ) !== (int) $record['grant_at'] + self::PERIOD ) { return null; }
        $covered = self::covered( $record, self::state( $config ) );
        $until = 'grant' === $record['kind'] ? (int) $record['grant_until'] : 0;
        return array( 'active' => $covered && $until > time(), 'until' => $until, 'managed' => true, 'review_required' => ! $covered, 'unknown' => ! $covered,
            'source_event' => $record['event_id'], 'grant_event' => $record['grant_id'],
            'granted_at' => (int) $record['grant_at'], 'actor' => $record['actor'], 'state' => $record['kind'] );
    }
    private static function covered( array $record, array $state ): bool {
        return (int) ( $record['grant_at'] ?? 0 ) >= (int) ( $state['coverage_floor'] ?? 0 );
    }

    private static function lock_value(): string {
        global $wpdb;
        return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", self::LOCK ) );
    }
    private static function owns( string $lease ): bool { return (int) $lease > time() && hash_equals( $lease, self::lock_value() ); }
    private static function release( string $lease ): void {
        global $wpdb;
        $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s AND option_value = %s", self::LOCK, $lease ) );
        wp_cache_delete( self::LOCK, 'options' );
    }
    private static function acquire(): string {
        $lease = ( time() + 120 ) . ':' . bin2hex( random_bytes( 16 ) );
        if ( add_option( self::LOCK, $lease, '', false ) ) { return $lease; }
        $old = self::lock_value();
        if ( ! $old || (int) $old >= time() ) { return ''; }
        self::release( $old );
        return add_option( self::LOCK, $lease, '', false ) ? $lease : '';
    }
    private static function request( string $path, string $method = 'GET' ): array|WP_Error {
        $response = wp_remote_request( 'https://discord.com/api/v10' . $path, array( 'method' => $method, 'timeout' => 8, 'redirection' => 0,
            'headers' => array( 'Authorization' => 'Bot ' . self::token(), 'Accept' => 'application/json' ) ) );
        if ( is_wp_error( $response ) ) { return new WP_Error( 'manual_monthly_transport', 'Discord audit request failed.', array( 'retry' => 60 ) ); }
        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( $code < 200 || $code >= 300 ) {
            $retry = 403 === $code ? 300 : 60;
            if ( 429 === $code ) {
                $body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
                $retry = max( 1, min( 3600, max( (int) ceil( (float) ( is_array( $body ) ? ( $body['retry_after'] ?? 0 ) : 0 ) ), (int) wp_remote_retrieve_header( $response, 'retry-after' ) ) ) );
            }
            return new WP_Error( 'manual_monthly_http_' . $code, 'Discord audit request was refused.', array( 'retry' => $retry ) );
        }
        if ( 'GET' !== $method ) { return array(); }
        $data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
        return is_array( $data ) ? $data : new WP_Error( 'manual_monthly_response', 'Invalid Discord audit response.', array( 'retry' => 60 ) );
    }
    private static function state( array $config ): array {
        $state = get_option( self::STATE, array() );
        if ( ! is_array( $state ) || ( $state['guild'] ?? '' ) !== $config['guild'] || ( $state['role'] ?? '' ) !== $config['role'] ) {
            return array( 'guild' => $config['guild'], 'role' => $config['role'], 'cursor' => '0', 'pending' => array(), 'retry_at' => 0, 'error' => '', 'complete_at' => 0, 'coverage_floor' => time() - 45 * 86400 );
        }
        return $state;
    }
    private static function save_state( array $state, string $lease, array $config ): bool {
        if ( ! self::owns( $lease ) || ! self::same_config( $config ) ) { return false; }
        update_option( self::STATE, $state, false );
        return get_option( self::STATE ) === $state;
    }
    private static function retry( array $state, WP_Error $error, string $lease, array $config ): bool {
        $data = $error->get_error_data();
        $state['error'] = $error->get_error_code();
        $state['retry_at'] = time() + max( 1, min( 3600, (int) ( is_array( $data ) ? ( $data['retry'] ?? 60 ) : 60 ) ) );
        self::save_state( $state, $lease, $config );
        self::continue_at( $state['retry_at'] );
        return false;
    }
    private static function continue_at( int $at ): void {
        if ( ! wp_next_scheduled( 'tc_manual_monthly_continue' ) ) { wp_schedule_single_event( $at, 'tc_manual_monthly_continue' ); }
    }

    /** Each event is applied at most once; descending pages cannot replay an old grant. */
    private static function event( array $entry, array $config, string $lease, array &$actors ): bool|WP_Error {
        $added = false; $removed = false;
        if ( ! self::snowflake( $entry['target_id'] ?? null ) || ! is_array( $entry['changes'] ?? null ) ) { return new WP_Error( 'manual_monthly_response', 'Invalid Discord role change.' ); }
        foreach ( $entry['changes'] as $change ) {
            if ( ! is_array( $change ) || ! in_array( $change['key'] ?? '', array( '$add', '$remove' ), true ) || ! is_array( $change['new_value'] ?? null ) ) {
                return new WP_Error( 'manual_monthly_response', 'Invalid Discord role changes.' );
            }
            foreach ( $change['new_value'] as $role ) {
                if ( ! is_array( $role ) || ! self::snowflake( $role['id'] ?? null ) ) { return new WP_Error( 'manual_monthly_response', 'Invalid Discord role identifier.' ); }
                if ( $role['id'] === $config['role'] ) {
                    if ( '$add' === $change['key'] ) { $added = true; } else { $removed = true; }
                }
            }
        }
        if ( ! $added && ! $removed ) { return true; }
        if ( $added && $removed ) { return new WP_Error( 'manual_monthly_ambiguous_event', 'Ambiguous Discord role event.' ); }
        $id = $entry['target_id'] ?? '';
        if ( ! self::snowflake( $id ) ) { return true; }
        $uid = self::bound_user( $id );
        $old = self::record( $config, $id );
        $old = is_array( $old ) && ( $old['guild'] ?? '' ) === $config['guild'] && ( $old['role'] ?? '' ) === $config['role'] && ( $old['discord_id'] ?? '' ) === $id ? $old : array();
        $order = self::snowflake( $old['event_id'] ?? null ) ? self::compare( $entry['id'], $old['event_id'] ) : 1;
        $older = $order < 0;
        $pending_proof = in_array( $old['kind'] ?? '', array( 'service', 'removed_pending' ), true ) && ! self::snowflake( $old['grant_id'] ?? null );
        if ( 0 === $order || ( $older && ! $pending_proof ) ) { return true; }
        $record = array_merge( $old, array( 'guild' => $config['guild'], 'role' => $config['role'], 'discord_id' => $id,
            'event_id' => $older ? $old['event_id'] : $entry['id'], 'event_at' => $older ? $old['event_at'] : self::event_time( $entry['id'] ), 'kind' => 'ignored' ) );
        if ( $added ) {
            $actor = $entry['user_id'] ?? '';
            if ( ! self::snowflake( $actor ) ) { return new WP_Error( 'manual_monthly_actor_unknown', 'Cannot establish who assigned the Discord role.' ); }
            $owner = self::snowflake( $actor ) && in_array( $actor, $config['owners'], true );
            if ( $owner ) {
                if ( ! array_key_exists( $actor, $actors ) ) {
                    $actors[ $actor ] = self::request( '/guilds/' . $config['guild'] . '/members/' . $actor );
                }
                $member = $actors[ $actor ];
                if ( is_wp_error( $member ) ) { return $member; }
                if ( ( $member['user']['id'] ?? '' ) !== $actor || ! is_array( $member['roles'] ?? null ) ) { return new WP_Error( 'manual_monthly_actor_response', 'Cannot verify the Discord grant author.' ); }
                $owner = empty( $member['user']['bot'] );
            }
            $ours = false;
            if ( ! $owner && self::snowflake( $actor ) ) {
                if ( ! array_key_exists( '_self', $actors ) ) { $actors['_self'] = self::request( '/users/@me' ); }
                $self = $actors['_self'];
                if ( is_wp_error( $self ) ) { return $self; }
                if ( ! self::snowflake( $self['id'] ?? null ) || true !== ( $self['bot'] ?? false ) ) { return new WP_Error( 'manual_monthly_bot_response', 'Cannot verify the synchronization bot.' ); }
                $ours = $self['id'] === $actor;
            }
            if ( $owner ) {
                $record['kind'] = $older && 'removed_pending' === $old['kind'] ? 'removed' : 'grant'; $record['actor'] = $actor;
                $record['grant_id'] = $entry['id']; $record['grant_at'] = self::event_time( $entry['id'] );
                $record['grant_until'] = $record['grant_at'] + self::PERIOD;
            } elseif ( $ours && in_array( $old['kind'] ?? '', array( 'grant', 'removed' ), true ) ) {
                // Our confirmed bot can restore an existing role after rejoin; its original period never restarts.
                $record['kind'] = $old['kind'];
            } elseif ( $ours ) {
                // Descending backfill may discover the original Owner grant on an older page.
                $record['kind'] = $older && 'removed_pending' === $old['kind'] ? 'removed_pending' : 'service';
            } else {
                // A later external/bot add relinquishes ownership; never delete that role.
                $record['kind'] = 'external';
            }
        } elseif ( self::snowflake( $old['grant_id'] ?? null ) ) { $record['kind'] = 'removed'; }
        else { $record['kind'] = 'removed_pending'; }
        if ( ! self::owns( $lease ) || ! self::same_config( $config ) ) { return false; }
        $key = self::record_key( $config, $id );
        $index = get_option( self::MEMBERS, array() ); $index = is_array( $index ) ? $index : array();
        $index[ $key ] = array( 'guild' => $config['guild'], 'role' => $config['role'], 'discord_id' => $id );
        update_option( self::MEMBERS, $index, false );
        if ( get_option( self::MEMBERS ) !== $index ) { return new WP_Error( 'manual_monthly_write_failed', 'Could not index the manual access period.' ); }
        update_option( $key, $record, false );
        if ( get_option( $key ) !== $record ) { return new WP_Error( 'manual_monthly_write_failed', 'Could not save the manual access period.' ); }
        if ( $uid ) { update_user_meta( $uid, self::META, $record ); delete_user_meta( $uid, '_tc_discord_status' ); }
        self::notify( $id );
        if ( 'grant' === $record['kind'] && $record['grant_until'] > time() && ! wp_next_scheduled( 'tc_manual_monthly_due', array( $id, $record['event_id'] ) ) ) {
            wp_schedule_single_event( $record['grant_until'], 'tc_manual_monthly_due', array( $id, $record['event_id'] ) );
        }
        return true;
    }

    /** Returns true only after a fresh complete head scan, never on partial audit history. */
    private static function poll(): bool {
        $config = self::config();
        if ( ! $config || ! $config['owners'] || ! self::token() ) { return false; }
        $lease = self::acquire(); if ( '' === $lease ) { return false; }
        try {
            $state = self::state( $config );
            if ( (int) ( $state['retry_at'] ?? 0 ) > time() ) { return false; }
            if ( (int) ( $state['complete_at'] ?? 0 ) < time() - 45 * 86400 ) {
                $state['coverage_floor'] = max( (int) ( $state['coverage_floor'] ?? 0 ), time() - 45 * 86400 );
                // A gap exceeding Discord's retention cannot prove that an old role was never reassigned.
                if ( ! self::save_state( $state, $lease, $config ) ) { return false; }
            }
            $actors = array(); $started = microtime( true );
            for ( $page = 0; $page < self::MAX_PAGES && microtime( true ) - $started < 20; ++$page ) {
                if ( ! self::owns( $lease ) || ! self::same_config( $config ) ) { return false; }
                $pending = is_array( $state['pending'] ?? null ) ? $state['pending'] : array();
                $from_head = ! $pending;
                if ( ! $pending ) { $pending = array( 'before' => '', 'upper' => '', 'lower' => $state['cursor'], 'cutoff' => time() - 45 * 86400 ); }
                $path = '/guilds/' . $config['guild'] . '/audit-logs?action_type=25&limit=' . self::PAGE_SIZE;
                if ( '' !== $pending['before'] ) { $path .= '&before=' . rawurlencode( $pending['before'] ); }
                $response = self::request( $path );
                if ( is_wp_error( $response ) ) { return self::retry( $state, $response, $lease, $config ); }
                $entries = $response['audit_log_entries'] ?? null;
                if ( ! is_array( $entries ) || count( $entries ) > self::PAGE_SIZE ) { return self::retry( $state, new WP_Error( 'manual_monthly_response', 'Invalid Discord audit page.' ), $lease, $config ); }
                $previous = $pending['before'];
                foreach ( $entries as $entry ) {
                    if ( ! is_array( $entry ) || ! self::snowflake( $entry['id'] ?? null ) ||
                         25 !== ( $entry['action_type'] ?? null ) || self::event_time( $entry['id'] ) > time() + 60 ||
                         ( '' !== $previous && self::compare( $entry['id'], $previous ) >= 0 ) ) {
                        return self::retry( $state, new WP_Error( 'manual_monthly_response', 'Invalid Discord audit ordering.' ), $lease, $config );
                    }
                    $previous = $entry['id'];
                }
                if ( '' === $pending['upper'] && $entries ) { $pending['upper'] = $entries[0]['id']; }
                $finished = count( $entries ) < self::PAGE_SIZE;
                foreach ( $entries as $entry ) {
                    if ( self::compare( $entry['id'], $pending['lower'] ) <= 0 || self::event_time( $entry['id'] ) < $pending['cutoff'] ) { $finished = true; break; }
                    $result = self::event( $entry, $config, $lease, $actors );
                    if ( is_wp_error( $result ) ) { return self::retry( $state, $result, $lease, $config ); }
                    if ( ! $result ) { return false; }
                }
                $state['retry_at'] = 0; $state['error'] = '';
                if ( $finished ) {
                    if ( $pending['upper'] && self::compare( $pending['upper'], $state['cursor'] ) > 0 ) { $state['cursor'] = $pending['upper']; }
                    $state['pending'] = array();
                    if ( $from_head ) { $state['complete_at'] = time(); }
                    if ( ! self::save_state( $state, $lease, $config ) ) { return false; }
                    if ( $from_head ) { return true; }
                    // A completed backlog needs a new head read: grants may have arrived during pagination.
                } else {
                    $pending['before'] = $entries[ count( $entries ) - 1 ]['id'];
                    $state['pending'] = $pending;
                    if ( ! self::save_state( $state, $lease, $config ) ) { return false; }
                }
            }
            self::continue_at( time() + 15 );
            return false;
        } catch ( \Throwable $error ) {
            if ( isset( $state ) ) { self::retry( $state, new WP_Error( 'manual_monthly_unavailable', 'Manual period synchronization will be retried.' ), $lease, $config ); }
            return false;
        } finally { self::release( $lease ); }
    }

    /** Before role expiry, callers need a complete fresh audit checkpoint under the same poll lock. */
    public static function refresh_member( int $uid ): bool {
        $id = self::identity( $uid );
        return '' !== $id && self::fresh_discord( $id );
    }
    private static function fresh_discord( string $id ): bool {
        if ( ! self::poll() ) { return false; }
        $config = self::config(); if ( ! $config ) { return false; }
        $record = self::record( $config, $id );
        return ! in_array( $record['kind'] ?? '', array( 'grant', 'removed' ), true ) || self::covered( $record, self::state( $config ) );
    }
    private static function binding_exists( string $id ): bool {
        $missing = new \stdClass();
        return get_option( '_tc_discord_binding_' . $id, $missing ) !== $missing;
    }
    private static function notify( string $id ): void {
        $config = self::config(); if ( ! $config ) { return; }
        $uid = self::bound_user( $id );
        if ( $uid ) { do_action( 'tc_manual_monthly_changed', $uid ); return; }
        // An inconsistent existing binding must never be treated as an unpaid Discord-only member.
        if ( self::binding_exists( $id ) ) { return; }
        $status = self::record_status( self::record( $config, $id ), $config, $id );
        if ( $status && ! $status['active'] && ! wp_next_scheduled( 'tc_manual_monthly_sync_discord', array( $id ) ) ) {
            wp_schedule_single_event( time() + 5, 'tc_manual_monthly_sync_discord', array( $id ) );
        }
    }
    public static function due( string $id, string $event ): void {
        $config = self::config(); if ( ! $config || ! self::snowflake( $id ) ) { return; }
        $record = self::record( $config, $id );
        if ( ( $record['event_id'] ?? '' ) === $event ) { self::notify( $id ); }
    }
    public static function reconcile(): void {
        self::poll();
        $config = self::config(); if ( ! $config ) { return; }
        $index = get_option( self::MEMBERS, array() ); $index = is_array( $index ) ? $index : array();
        $offset = absint( get_option( 'tc_manual_monthly_due_offset', 0 ) );
        $batch = array_slice( $index, $offset, 100, true );
        foreach ( $batch as $entry ) {
            if ( ! is_array( $entry ) || ( $entry['guild'] ?? '' ) !== $config['guild'] || ( $entry['role'] ?? '' ) !== $config['role'] || ! self::snowflake( $entry['discord_id'] ?? null ) ) { continue; }
            // Active linked periods also retry pending rejoin/role synchronization.
            self::notify( $entry['discord_id'] );
        }
        update_option( 'tc_manual_monthly_due_offset', count( $batch ) < 100 ? 0 : $offset + count( $batch ), false );
    }

    private static function role_lock_value( string $key ): string {
        global $wpdb;
        return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name = %s", $key ) );
    }
    private static function release_role( string $key, string $lease ): void {
        global $wpdb;
        $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name = %s AND option_value = %s", $key, $lease ) );
        wp_cache_delete( $key, 'options' );
    }
    private static function owns_role( string $key, string $lease ): bool {
        return (int) $lease > time() && hash_equals( $lease, self::role_lock_value( $key ) );
    }
    private static function role_guard( string $id, array $config, string $event, string $key, string $lease ): bool {
        if ( ! self::owns_role( $key, $lease ) || ! self::same_config( $config ) ) { return false; }
        if ( self::binding_exists( $id ) ) { self::notify( $id ); return false; }
        $status = self::record_status( self::record( $config, $id ), $config, $id );
        return $status && ! $status['active'] && empty( $status['review_required'] ) && $event === $status['source_event'];
    }
    private static function member_roles( string $id, array $config ): array|WP_Error {
        $member = self::request( '/guilds/' . $config['guild'] . '/members/' . $id );
        if ( is_wp_error( $member ) ) { return $member; }
        if ( ( $member['user']['id'] ?? '' ) !== $id || ! is_array( $member['roles'] ?? null ) ) { return new WP_Error( 'manual_monthly_member_response', 'Cannot verify the Discord member.' ); }
        foreach ( $member['roles'] as $role ) { if ( ! self::snowflake( $role ) ) { return new WP_Error( 'manual_monthly_member_response', 'Cannot verify the Discord roles.' ); } }
        return array_fill_keys( $member['roles'], true );
    }
    private static function role_note( string $id, array $config, string $event, string $error, int $retry = 60 ): void {
        // Diagnostics are separate from the authoritative grant, so a concurrent new grant is never overwritten.
        update_option( self::record_key( $config, $id ) . '_sync', array( 'event' => $event, 'checked_at' => time(), 'error' => $error,
            'retry_at' => '' !== $error ? time() + max( 15, min( 3600, $retry ) ) : 0 ), false );
        if ( '' !== $error && ! wp_next_scheduled( 'tc_manual_monthly_sync_discord', array( $id ) ) ) {
            wp_schedule_single_event( time() + max( 15, min( 3600, $retry ) ), 'tc_manual_monthly_sync_discord', array( $id ) );
        }
    }
    private static function role_error( string $id, array $config, string $event, WP_Error $error ): void {
        $data = $error->get_error_data();
        self::role_note( $id, $config, $event, $error->get_error_code(), is_array( $data ) ? (int) ( $data['retry'] ?? 60 ) : 60 );
    }

    /** Discord-only expiry. A linked or even ambiguously bound account always defers to the Woo bridge. */
    public static function sync_discord( string $id ): void {
        $config = self::config();
        if ( ! $config || ! self::snowflake( $id ) || ! self::token() || ! self::snowflake( $config['free'] ) || ! self::snowflake( $config['lifetime'] ) ||
             count( array_unique( array( $config['role'], $config['free'], $config['lifetime'] ) ) ) !== 3 ) { return; }
        $key = self::record_key( $config, $id ) . '_lock';
        $lease = ( time() + 120 ) . ':' . bin2hex( random_bytes( 16 ) );
        if ( ! add_option( $key, $lease, '', false ) ) {
            $old = self::role_lock_value( $key );
            if ( ! $old || (int) $old >= time() ) { return; }
            self::release_role( $key, $old );
            if ( ! add_option( $key, $lease, '', false ) ) { return; }
        }
        $event = '';
        try {
            if ( self::binding_exists( $id ) ) { self::notify( $id ); return; }
            $note = get_option( self::record_key( $config, $id ) . '_sync', array() );
            $current = self::record( $config, $id );
            if ( is_array( $note ) && (int) ( $note['retry_at'] ?? 0 ) > time() && ( $note['event'] ?? '' ) === ( $current['event_id'] ?? '' ) ) { return; }
            if ( ! self::fresh_discord( $id ) ) { self::role_note( $id, $config, '', 'manual_monthly_audit_pending' ); return; }
            $status = self::record_status( self::record( $config, $id ), $config, $id );
            if ( ! $status || $status['active'] ) { return; }
            $event = $status['source_event'];
            if ( ! self::role_guard( $id, $config, $event, $key, $lease ) ) { return; }
            $path = '/guilds/' . $config['guild'] . '/members/' . $id;
            $roles = self::member_roles( $id, $config );
            if ( is_wp_error( $roles ) ) { self::role_error( $id, $config, $event, $roles ); return; }
            if ( ! isset( $roles[ $config['lifetime'] ] ) && ! isset( $roles[ $config['free'] ] ) ) {
                if ( ! self::role_guard( $id, $config, $event, $key, $lease ) ) { return; }
                $response = self::request( $path . '/roles/' . $config['free'], 'PUT' );
                if ( is_wp_error( $response ) ) { self::role_error( $id, $config, $event, $response ); return; }
                $roles = self::member_roles( $id, $config );
                if ( is_wp_error( $roles ) ) { self::role_error( $id, $config, $event, $roles ); return; }
                if ( ! isset( $roles[ $config['free'] ] ) && ! isset( $roles[ $config['lifetime'] ] ) ) {
                    self::role_note( $id, $config, $event, 'manual_monthly_free_not_confirmed' ); return;
                }
            }
            if ( isset( $roles[ $config['role'] ] ) ) {
                // Repeat the complete audit checkpoint and role read immediately before the destructive operation.
                if ( ! self::fresh_discord( $id ) || ! self::role_guard( $id, $config, $event, $key, $lease ) ) { return; }
                $roles = self::member_roles( $id, $config );
                if ( is_wp_error( $roles ) ) { self::role_error( $id, $config, $event, $roles ); return; }
                if ( ! isset( $roles[ $config['lifetime'] ] ) && ! isset( $roles[ $config['free'] ] ) ) {
                    self::role_note( $id, $config, $event, 'manual_monthly_free_not_confirmed' ); return;
                }
                if ( isset( $roles[ $config['role'] ] ) ) {
                    if ( ! self::role_guard( $id, $config, $event, $key, $lease ) ) { return; }
                    $response = self::request( $path . '/roles/' . $config['role'], 'DELETE' );
                    if ( is_wp_error( $response ) ) { self::role_error( $id, $config, $event, $response ); return; }
                    // A newly created account binding during HTTP belongs to Woo reconciliation, never this worker.
                    if ( self::binding_exists( $id ) ) { self::notify( $id ); return; }
                    $roles = self::member_roles( $id, $config );
                    if ( is_wp_error( $roles ) ) { self::role_error( $id, $config, $event, $roles ); return; }
                    if ( isset( $roles[ $config['role'] ] ) ) { self::role_note( $id, $config, $event, 'manual_monthly_role_change_unconfirmed' ); return; }
                }
            }
            if ( self::owns_role( $key, $lease ) && self::same_config( $config ) ) { self::role_note( $id, $config, $event, '' ); }
        } catch ( \Throwable $error ) {
            if ( self::owns_role( $key, $lease ) ) { self::role_note( $id, $config, $event, 'manual_monthly_role_sync_unavailable' ); }
        } finally { self::release_role( $key, $lease ); }
    }
    public static function schedule(): void {
        if ( self::config() && self::token() && ! wp_next_scheduled( 'tc_manual_monthly_poll' ) ) {
            wp_schedule_event( time() + 15, 'tc_manual_monthly_5min', 'tc_manual_monthly_poll' );
        }
    }
    public static function deactivate(): void {
        foreach ( array( 'tc_manual_monthly_poll', 'tc_manual_monthly_continue', 'tc_manual_monthly_due', 'tc_manual_monthly_sync_discord' ) as $hook ) { wp_unschedule_hook( $hook ); }
    }
    public static function health(): array {
        $config = self::config();
        $state = $config ? self::state( $config ) : array();
        $index = get_option( self::MEMBERS, array() ); $errors = 0; $latest = 0; $role_error = ''; $records = 0;
        foreach ( is_array( $index ) ? $index : array() as $key => $entry ) {
            if ( ! $config || ! is_array( $entry ) || ( $entry['guild'] ?? '' ) !== $config['guild'] || ( $entry['role'] ?? '' ) !== $config['role'] || ! self::snowflake( $entry['discord_id'] ?? null ) || $key !== self::record_key( $config, $entry['discord_id'] ) ) { continue; }
            ++$records; $note = get_option( $key . '_sync', array() ); $record = self::record( $config, $entry['discord_id'] );
            if ( ! is_array( $note ) || empty( $note['error'] ) || ( $note['event'] ?? '' ) !== ( $record['event_id'] ?? '' ) || ! preg_match( '/^[a-z0-9_]{1,100}$/D', (string) $note['error'] ) ) { continue; }
            ++$errors;
            if ( (int) ( $note['checked_at'] ?? 0 ) >= $latest ) { $latest = (int) $note['checked_at']; $role_error = $note['error']; }
        }
        return array( 'configured' => (bool) ( $config && $config['owners'] && self::token() ),
            'error' => (string) ( $state['error'] ?? '' ), 'retry_at' => (int) ( $state['retry_at'] ?? 0 ),
            'complete_at' => (int) ( $state['complete_at'] ?? 0 ), 'backlog' => ! empty( $state['pending'] ),
            'records' => $records, 'role_errors' => $errors, 'role_error' => $role_error,
            'next_check' => (int) wp_next_scheduled( 'tc_manual_monthly_poll' ) );
    }
    public static function diagnostics(): array { return self::health(); }
}
