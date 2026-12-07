<?php
namespace VNSPO\Services\Core;

defined( 'ABSPATH' ) || exit;

/**
 * OptionsMigration - runs once after updating option keys.
 *
 * Migrates the legacy community option to its canonical key when needed.
 *
 * @since 2.0.0
 */
class OptionsMigration {

    private const FLAG = 'vnspo_options_migrated_v2';

    public static function run(): void {
        // Migrate the legacy sharing token to the canonical Edge credential at this migration boundary.
        self::migrate_edge_tokens();

        $opts = \get_option( 'vnspo_options', [] );
        if ( \is_array( $opts ) && ! \array_key_exists( 'community_acceleration', $opts )
            && \array_key_exists( 'community_cdn', $opts ) ) {
            $opts['community_acceleration'] = $opts['community_cdn'];
            \update_option( 'vnspo_options', $opts );
        }

        if ( \get_option( self::FLAG ) ) {
            return;
        }

        \update_option( self::FLAG, '2.0' );
    }

    /**
     * Migrate the legacy sharing token to the canonical Edge credential.
     * Only writes when canonical is empty and legacy exists.
     *
     * @return bool True if migration took place, false otherwise.
     */
    public static function migrate_edge_tokens(): bool {
        $canonical = (string) \get_option( 'vnspo_edge_token', '' );
        $legacy    = (string) \get_option( 'vnspo_p2p_token', '' );

        if ( '' === $canonical && '' !== $legacy ) {
            \update_option( 'vnspo_edge_token', $legacy );
            return true;
        }

        return false;
    }
}
