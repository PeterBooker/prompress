<?php
/**
 * Monitor Class.
 *
 * @package PromPress
 */

declare( strict_types = 1 );

namespace PromPress;

use Prometheus\CollectorRegistry;
use Prometheus\Exception\StorageException;
use Prometheus\Storage\Redis;

use function PromPress\get_settings;

/**
 * Monitor Class.
 *
 * Manages collecting metrics.
 */
class Monitor {
	/**
	 * Instance.
	 *
	 * @var self|null
	 */
	protected static self|null $instance = null;

	/**
	 * Registry.
	 *
	 * @var CollectorRegistry
	 */
	private CollectorRegistry $registry;

	/**
	 * Redis key prefix.
	 *
	 * @var string
	 */
	private string $redis_prefix;

	/**
	 * Redis database that held metrics before WP_REDIS_DATABASE was supported.
	 *
	 * @var int|null
	 */
	private ?int $legacy_database;

	/**
	 * Get Instance.
	 */
	public static function get_instance(): static {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}

		return static::$instance;
	}

	/**
	 * Set Instance.
	 */
	public static function set_instance( self $instance ): void {
		static::$instance = $instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		$settings = get_settings(); // phpcs:ignore WordPress.WP.DeprecatedFunctions.get_settingsFound

		// Return early if we should not be monitoring.
		if ( ! $settings['active'] ) {
			return;
		}

		$this->setup_redis();

		try {
			$this->registry = CollectorRegistry::getDefault();
		} catch ( \Exception $e ) {
			// TODO: Perhaps display this on the settings page?
			\error_log( 'PromPress Error: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return;
		}

		\add_action( 'prompress_wipe_legacy_storage', [ $this, 'wipe_legacy_storage' ] );

		if ( self::legacy_redis_prefix() !== $this->redis_prefix && ! \get_option( 'prompress_legacy_storage_wiped' ) && ! \wp_next_scheduled( 'prompress_wipe_legacy_storage' ) ) {
			\wp_schedule_single_event( \time(), 'prompress_wipe_legacy_storage' );
		}

		$namespace = \apply_filters( 'prompress_metric_namespace', 'prompress' );

		if ( $settings['features']['emails'] ) {
			new Emails( $this->registry, $namespace );
		}
		if ( $settings['features']['errors'] ) {
			new Errors( $this->registry, $namespace );
		}
		if ( $settings['features']['requests'] ) {
			new Requests( $this->registry, $namespace );
		}
		if ( $settings['features']['remote_requests'] ) {
			new Remote_Requests( $this->registry, $namespace );
		}
		if ( $settings['features']['options'] ) {
			new Options( $this->registry, $namespace );
		}
		if ( $settings['features']['queries'] ) {
			new Queries( $this->registry, $namespace );
		}
		if ( $settings['features']['posts'] ) {
			new Posts( $this->registry, $namespace );
		}
		if ( $settings['features']['users'] ) {
			new Users( $this->registry, $namespace );
		}

		new Misc( $this->registry, $namespace );
		new CLI( $this->registry );
	}

	/**
	 * Setup Redis connection.
	 */
	private function setup_redis(): void {
		if ( ! \defined( 'WP_REDIS_HOST' ) ) {
			\define( 'WP_REDIS_HOST', '127.0.0.1' );
		}
		if ( ! \defined( 'WP_REDIS_PORT' ) ) {
			\define( 'WP_REDIS_PORT', 6379 );
		}
		if ( ! \defined( 'WP_REDIS_PASSWORD' ) ) {
			\define( 'WP_REDIS_PASSWORD', null );
		}
		if ( ! \defined( 'WP_REDIS_TIMEOUT' ) ) {
			\define( 'WP_REDIS_TIMEOUT', 0.1 );
		}
		if ( ! \defined( 'WP_REDIS_READ_TIMEOUT' ) ) {
			\define( 'WP_REDIS_READ_TIMEOUT', 5 );
		}
		if ( ! \defined( 'WP_REDIS_PERSISTENT' ) ) {
			\define( 'WP_REDIS_PERSISTENT', false );
		}

		$this->redis_prefix = \apply_filters( 'prompress_redis_prefix', self::redis_prefix() );
		$database           = \defined( 'WP_REDIS_DATABASE' ) ? (int) \WP_REDIS_DATABASE : null;

		$options = \apply_filters(
			'prompress_redis_options',
			[
				'host'                   => \WP_REDIS_HOST,
				'port'                   => \WP_REDIS_PORT,
				'password'               => \WP_REDIS_PASSWORD,
				'timeout'                => \WP_REDIS_TIMEOUT,
				'read_timeout'           => \WP_REDIS_READ_TIMEOUT,
				'persistent_connections' => \WP_REDIS_PERSISTENT,
				'database'               => $database,
			]
		);

		// Earlier versions always used database 0, unless a filter chose one.
		$this->legacy_database = ( $options['database'] ?? null ) === $database ? 0 : $options['database'];

		Redis::setDefaultOptions( $options );
		Redis::setPrefix( $this->redis_prefix );
	}

	/**
	 * Redis key prefix, unique per install and per site in a multisite network.
	 *
	 * Installs commonly share the default table prefix, so the database identity is included too.
	 */
	private static function redis_prefix(): string {
		global $wpdb;

		$identity = [
			\defined( 'DB_HOST' ) ? \DB_HOST : '',
			\defined( 'DB_NAME' ) ? \DB_NAME : '',
			$wpdb->prefix,
			\defined( 'WP_CACHE_KEY_SALT' ) ? (string) \WP_CACHE_KEY_SALT : '',
		];

		return 'prompress:' . \substr( \hash( 'sha256', \implode( '|', $identity ) ), 0, 16 ) . ':';
	}

	/**
	 * Hostname based prefix used up to 1.2.3.
	 */
	private static function legacy_redis_prefix(): string {
		$site_url = \wp_parse_url( \get_site_url() );
		$path     = ! empty( $site_url['path'] ) ? \sanitize_key( \trim( $site_url['path'], '/' ) ) : '';

		return 'wp_site_' . \sanitize_key( $site_url['host'] ?? '' ) . ( $path ? "_{$path}" : '' ) . '_' . \get_current_blog_id() . ':';
	}

	/**
	 * Remove metrics left under the legacy prefix, which nothing reads any more and Redis never expires.
	 */
	public function wipe_legacy_storage(): void {
		$legacy_prefix = self::legacy_redis_prefix();

		if ( $legacy_prefix === $this->redis_prefix || ! \add_option( 'prompress_legacy_storage_wiped', 1 ) ) {
			return;
		}

		try {
			Redis::setPrefix( $legacy_prefix );
			( new Redis( [ 'database' => $this->legacy_database ] ) )->wipeStorage();
		} catch ( StorageException $e ) {
			\delete_option( 'prompress_legacy_storage_wiped' );
			\error_log( 'PromPress Error: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		} finally {
			Redis::setPrefix( $this->redis_prefix );
		}
	}

	/**
	 * Wipe Storage.
	 */
	public function wipe_storage(): void {
		$this->registry->wipeStorage();
	}

	/**
	 * Get Registry
	 */
	public function get_registry(): CollectorRegistry {
		return $this->registry;
	}
}

new Monitor();
