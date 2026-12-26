<?php
/**
 * Card Vault License Entitlement & Server-Side Quota Engine
 *
 * Resolves user license entitlements from Bazaar / Gatekeeper as the server-side
 * source of truth, with WordPress user meta cache fallback when Gatekeeper is
 * inactive or offline. Enforces per-user, per-period server-side scan and grade
 * quotas with atomic increment/check helpers.
 *
 * @package    Xophz_Compass_Card_Vault
 * @subpackage Xophz_Compass_Card_Vault/includes
 */

if ( ! defined( 'WPINC' ) && ! defined( 'ABSPATH' ) ) {
	die;
}

class Card_Vault_License {

	const PRODUCT_ID         = 'card-vault';
	const USER_META_KEY      = '_card_vault_license_cache';
	const ACCOUNT_META_KEY   = '_card_vault_gatekeeper_account';
	const GITHUB_META_KEY    = '_card_vault_github_user';
	const QUOTA_META_PREFIX  = '_card_vault_quota_';
	const FREE_SCAN_LIMIT    = 57;
	const FREE_GRADE_LIMIT   = 5;
	const QUOTA_COUNTER_TTL  = 3024000; // 35 days: constant window covering one UTC month.
	const PAID_TIERS         = array( 'single', 'team', 'node', 'turnkey' );
	const QUOTA_KINDS        = array( 'scan', 'grade' );

	const BASELINE_CAPABILITIES = array(
		'vault.manage',
		'catalog.browse',
		'pokedex.view',
		'portfolio.view',
		'trade.desk',
		'bid.board',
		'interests.manage',
		'csv.import',
		'csv.export',
		'share.qr',
		'showcase.public',
		'scan.lookup',
		'grading.ai',
		'analytics.market',
	);

	const PAID_CAPABILITIES = array(
		'label.print',
		'kiosk.display',
		'kiosk.pin',
		'kiosk.branding',
		'kiosk.bids',
		'consignment.manage',
		'sales.ledger',
		'intake.desk',
		'backup.cloud',
	);

	/** @var int|null Optional unix timestamp override for deterministic tests. */
	public static $now = null;

	/**
	 * Register Card Vault as a Gatekeeper license product when Gatekeeper is active.
	 */
	public static function init(): void {
		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'gatekeeper_license_products', array( __CLASS__, 'register_gatekeeper_product' ) );
		}
	}

	/**
	 * Gatekeeper product registry callback for `gatekeeper_license_products`.
	 *
	 * @param array $products Existing product definitions.
	 * @return array
	 */
	public static function register_gatekeeper_product( array $products ): array {
		$products[ self::PRODUCT_ID ] = array(
			'label'             => 'Card Vault',
			'app_name'          => 'My Card Vault',
			'account_param'     => 'user_id',
			'account_validator' => array( __CLASS__, 'is_valid_account_id' ),
			'option_prefix'     => 'gk_card_vault_',
			'route_prefix'      => 'card-vault',
			'key_prefix'        => 'CV-',
			'grace_seconds'     => 3 * 86400,
			'plans'             => array( __CLASS__, 'get_plan_catalog' ),
		);
		return $products;
	}

	/**
	 * Account validator accepting numeric WordPress user IDs or lowercase UUID v4 strings.
	 */
	public static function is_valid_account_id( string $account ): bool {
		$is_numeric_id = 1 === preg_match( '/\A[1-9][0-9]{0,19}\z/', $account );
		if ( $is_numeric_id ) {
			return true;
		}
		return 1 === preg_match( '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $account );
	}

	/**
	 * Plan catalog shared with Gatekeeper_License_Products.
	 *
	 * @return array
	 */
	public static function get_plan_catalog(): array {
		return array(
			'single-annual'   => array( 'mode' => 'subscription', 'interval' => 'year', 'tier' => 'single' ),
			'single-lifetime' => array( 'mode' => 'payment', 'interval' => 'lifetime', 'tier' => 'single' ),
			'team-annual'     => array( 'mode' => 'subscription', 'interval' => 'year', 'tier' => 'team' ),
			'team-lifetime'   => array( 'mode' => 'payment', 'interval' => 'lifetime', 'tier' => 'team' ),
			'node-annual'     => array( 'mode' => 'subscription', 'interval' => 'year', 'tier' => 'node' ),
			'turnkey-annual'  => array( 'mode' => 'subscription', 'interval' => 'year', 'tier' => 'turnkey' ),
		);
	}

	/**
	 * Persist a normalized license entitlement snapshot into WordPress user meta cache.
	 *
	 * @param int   $user_id WordPress user ID.
	 * @param array $payload Entitlement payload.
	 * @return bool
	 */
	public static function cache_user_license( int $user_id, array $payload ): bool {
		if ( $user_id <= 0 || ! function_exists( 'update_user_meta' ) ) {
			return false;
		}
		$now   = self::now();
		$cache = array(
			'tier'       => self::sanitize_tier( $payload['tier'] ?? 'free' ),
			'status'     => self::sanitize_status( $payload['status'] ?? 'inactive' ),
			'billing'    => self::sanitize_billing( $payload['billing'] ?? null ),
			'licenseKey' => isset( $payload['licenseKey'] ) && is_string( $payload['licenseKey'] ) ? $payload['licenseKey'] : null,
			'expiresAt'  => isset( $payload['expiresAt'] ) && is_string( $payload['expiresAt'] ) ? $payload['expiresAt'] : null,
			'source'     => isset( $payload['source'] ) && is_string( $payload['source'] ) ? $payload['source'] : 'user_meta_cache',
			'cachedAt'   => gmdate( 'Y-m-d\TH:i:s\Z', $now ),
		);
		return (bool) update_user_meta( $user_id, self::USER_META_KEY, $cache );
	}

	/**
	 * Resolve full license status, capabilities, and quota state for a user.
	 *
	 * @param int      $user_id WordPress user ID.
	 * @param int|null $now     Optional unix timestamp override.
	 * @return array{tier:string,status:string,billing:?string,licenseKey:?string,expiresAt:?string,source:string,validatedAt:string,capabilities:string[],quotas:array}
	 */
	public static function get_status( int $user_id, ?int $now = null ): array {
		$ts          = self::now( $now );
		$entitlement = self::resolve_entitlement( $user_id, $ts );
		$is_paid     = self::is_paid_active( $entitlement );
		$caps        = $is_paid
			? array_values( array_merge( self::BASELINE_CAPABILITIES, self::PAID_CAPABILITIES ) )
			: self::BASELINE_CAPABILITIES;

		$period    = self::quota_period( $ts );
		$resets_at = self::period_resets_at( $ts );

		$quotas = array(
			'scan'  => self::build_quota_snapshot( $user_id, 'scan', $is_paid, $period, $resets_at, $ts ),
			'grade' => self::build_quota_snapshot( $user_id, 'grade', $is_paid, $period, $resets_at, $ts ),
		);

		$result = array(
			'tier'         => $is_paid ? $entitlement['tier'] : 'free',
			'status'       => $entitlement['status'],
			'billing'      => $is_paid ? $entitlement['billing'] : null,
			'licenseKey'   => $is_paid ? $entitlement['licenseKey'] : null,
			'expiresAt'    => $entitlement['expiresAt'],
			'source'       => $entitlement['source'],
			'validatedAt'  => gmdate( 'Y-m-d\TH:i:s\Z', $ts ),
			'capabilities' => $caps,
			'quotas'       => $quotas,
		);

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'card_vault_license_status', $result, $user_id );
			if ( is_array( $filtered ) ) {
				return $filtered;
			}
		}

		return $result;
	}

	/**
	 * Atomically check and consume one unit of scan or grade quota for a user.
	 *
	 * Paid active tiers pass immediately without consuming free quota. Free, expired,
	 * or inactive users are metered per UTC month using Gatekeeper atomic counters
	 * when active, or atomic WP user meta updates when Gatekeeper is inactive.
	 *
	 * @param int      $user_id WordPress user ID.
	 * @param string   $kind    Quota kind: 'scan' or 'grade'.
	 * @param int|null $now     Optional unix timestamp override.
	 * @return array{allowed:bool,code:string,kind:string,unlimited:bool,limit:?int,used:int,remaining:?int,period:string,resetsAt:string}
	 */
	public static function check_and_consume_quota( int $user_id, string $kind, ?int $now = null ): array {
		$ts        = self::now( $now );
		$period    = self::quota_period( $ts );
		$resets_at = self::period_resets_at( $ts );

		if ( ! in_array( $kind, self::QUOTA_KINDS, true ) ) {
			return array(
				'allowed'   => false,
				'code'      => 'invalid_kind',
				'kind'      => $kind,
				'unlimited' => false,
				'limit'     => 0,
				'used'      => 0,
				'remaining' => 0,
				'period'    => $period,
				'resetsAt'  => $resets_at,
			);
		}

		if ( $user_id <= 0 ) {
			return array(
				'allowed'   => false,
				'code'      => 'unauthenticated',
				'kind'      => $kind,
				'unlimited' => false,
				'limit'     => self::get_free_quota_limit( $kind ),
				'used'      => 0,
				'remaining' => 0,
				'period'    => $period,
				'resetsAt'  => $resets_at,
			);
		}

		$entitlement = self::resolve_entitlement( $user_id, $ts );
		$is_paid     = self::is_paid_active( $entitlement );
		if ( $is_paid ) {
			$used = self::read_quota_used( $user_id, $kind, $period );
			return array(
				'allowed'   => true,
				'code'      => 'ok',
				'kind'      => $kind,
				'unlimited' => true,
				'limit'     => null,
				'used'      => $used,
				'remaining' => null,
				'period'    => $period,
				'resetsAt'  => $resets_at,
			);
		}

		$limit = self::get_free_quota_limit( $kind );
		if ( $limit <= 0 ) {
			return array(
				'allowed'   => false,
				'code'      => 'quota_exceeded',
				'kind'      => $kind,
				'unlimited' => false,
				'limit'     => 0,
				'used'      => 0,
				'remaining' => 0,
				'period'    => $period,
				'resetsAt'  => $resets_at,
			);
		}

		$increment = self::atomic_consume( $user_id, $kind, $period, $limit );

		return array(
			'allowed'   => $increment['allowed'],
			'code'      => $increment['allowed'] ? 'ok' : 'quota_exceeded',
			'kind'      => $kind,
			'unlimited' => false,
			'limit'     => $limit,
			'used'      => $increment['used'],
			'remaining' => max( 0, $limit - $increment['used'] ),
			'period'    => $period,
			'resetsAt'  => $resets_at,
		);
	}

	/**
	 * Convenience REST guard returning null when allowed or a WP_REST_Response when denied.
	 *
	 * @param int      $user_id WordPress user ID.
	 * @param string   $kind    'scan' or 'grade'.
	 * @param int|null $now     Optional unix timestamp override.
	 * @return WP_REST_Response|null
	 */
	public static function enforce_quota_response( int $user_id, string $kind, ?int $now = null ) {
		$result = self::check_and_consume_quota( $user_id, $kind, $now );
		if ( $result['allowed'] ) {
			return null;
		}

		$http_status = 429;
		$message     = sprintf( 'Monthly %s quota reached. Upgrade your Card Vault license for unlimited access.', $kind );
		if ( 'unauthenticated' === $result['code'] ) {
			$http_status = 401;
			$message     = 'Authentication required.';
		} elseif ( 'invalid_kind' === $result['code'] ) {
			$http_status = 400;
			$message     = 'Unsupported quota kind.';
		}

		return new WP_REST_Response(
			array(
				'error' => $message,
				'code'  => $result['code'],
				'quota' => $result,
			),
			$http_status
		);
	}

	/**
	 * REST handler ready to register on `GET /wp-json/xophz-card-vault/v1/license/status`.
	 *
	 * Strictly derives entitlement from server-side state for the authenticated user;
	 * never trusts tier or billing query parameters from the request.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function handle_license_status( $request ) {
		$user_id  = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$status   = self::get_status( $user_id );
		$response = new WP_REST_Response( $status, 200 );

		if ( method_exists( $response, 'header' ) ) {
			$response->header( 'Cache-Control', 'no-store, private' );
		}

		return $response;
	}

	/* ---- Entitlement resolution -------------------------------------------------------------- */

	private static function resolve_entitlement( int $user_id, int $now ): array {
		if ( $user_id <= 0 ) {
			return self::free_entitlement( 'inactive', null, 'none' );
		}

		if ( self::is_gatekeeper_available() ) {
			$lookup = self::lookup_gatekeeper_record( $user_id );
			if ( $lookup['ok'] ) {
				if ( is_array( $lookup['record'] ) ) {
					$normalized = self::normalize_record( $lookup['record'], $now, 'gatekeeper' );
					self::cache_user_license( $user_id, $normalized );
					return $normalized;
				}
				// Gatekeeper is online and authoritatively holds no record for this user.
				$inactive = self::free_entitlement( 'inactive', null, 'gatekeeper' );
				self::clear_stale_cache( $user_id );
				return $inactive;
			}
		}

		// Fallback to WordPress user meta cache when Gatekeeper is inactive or offline.
		return self::resolve_from_user_meta_cache( $user_id, $now );
	}

	private static function is_gatekeeper_available(): bool {
		return function_exists( 'gatekeeper_license_record' )
			|| class_exists( 'Gatekeeper_License_Store' )
			|| class_exists( 'Gatekeeper_Licenses' );
	}

	/**
	 * Query Gatekeeper across product store, email index, license key, and legacy registries.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return array{ok:bool,record:?array}
	 */
	private static function lookup_gatekeeper_record( int $user_id ): array {
		try {
			$accounts = self::candidate_account_ids( $user_id );

			foreach ( $accounts as $account ) {
				$record = null;
				if ( function_exists( 'gatekeeper_license_record' ) ) {
					$record = gatekeeper_license_record( self::PRODUCT_ID, $account );
				} elseif ( class_exists( 'Gatekeeper_License_Store' ) ) {
					$record = Gatekeeper_License_Store::get( self::PRODUCT_ID, $account );
				}

				if ( function_exists( 'is_wp_error' ) && is_wp_error( $record ) ) {
					return array( 'ok' => false, 'record' => null );
				}
				if ( is_array( $record ) ) {
					return array( 'ok' => true, 'record' => $record );
				}
			}

			if ( class_exists( 'Gatekeeper_License_Store' ) ) {
				$cached = self::read_raw_user_meta_cache( $user_id );
				$key    = is_array( $cached ) && isset( $cached['licenseKey'] ) && is_string( $cached['licenseKey'] )
					? trim( $cached['licenseKey'] )
					: '';
				if ( '' !== $key && method_exists( 'Gatekeeper_License_Store', 'find_by_key' ) ) {
					$by_key = Gatekeeper_License_Store::find_by_key( self::PRODUCT_ID, $key );
					if ( function_exists( 'is_wp_error' ) && is_wp_error( $by_key ) ) {
						return array( 'ok' => false, 'record' => null );
					}
					if ( is_array( $by_key ) ) {
						return array( 'ok' => true, 'record' => $by_key );
					}
				}

				$email = self::user_email_for( $user_id );
				if ( '' !== $email && method_exists( 'Gatekeeper_License_Store', 'find_by_email' ) ) {
					$matches = Gatekeeper_License_Store::find_by_email( self::PRODUCT_ID, $email );
					if ( function_exists( 'is_wp_error' ) && is_wp_error( $matches ) ) {
						return array( 'ok' => false, 'record' => null );
					}
					if ( is_array( $matches ) && ! empty( $matches ) ) {
						return array( 'ok' => true, 'record' => self::select_best_record( $matches ) );
					}
				}
			}

			if ( class_exists( 'Gatekeeper_Licenses' ) && method_exists( 'Gatekeeper_Licenses', 'validate' ) ) {
				$cached = self::read_raw_user_meta_cache( $user_id );
				$key    = is_array( $cached ) && isset( $cached['licenseKey'] ) && is_string( $cached['licenseKey'] )
					? trim( $cached['licenseKey'] )
					: '';
				if ( '' !== $key ) {
					$validated = Gatekeeper_Licenses::validate( $key, null, self::PRODUCT_ID );
					if ( function_exists( 'is_wp_error' ) && is_wp_error( $validated ) ) {
						return array( 'ok' => false, 'record' => null );
					}
					if ( is_array( $validated ) && ! empty( $validated['valid'] ) ) {
						return array(
							'ok'     => true,
							'record' => array(
								'status'      => 'active',
								'plan'        => (string) ( $validated['tier'] ?? 'single-annual' ),
								'license_key' => $key,
								'expires_at'  => $validated['expires_at'] ?? null,
							),
						);
					}
				}
			}

			if ( class_exists( 'Gatekeeper_Entitlements' ) && method_exists( 'Gatekeeper_Entitlements', 'get_sponsor' ) ) {
				$github_user = function_exists( 'get_user_meta' )
					? trim( (string) get_user_meta( $user_id, self::GITHUB_META_KEY, true ) )
					: '';
				if ( '' !== $github_user ) {
					$sponsor = Gatekeeper_Entitlements::get_sponsor( $github_user );
					if ( is_array( $sponsor ) ) {
						return array(
							'ok'     => true,
							'record' => array(
								'status'      => (string) ( $sponsor['status'] ?? 'inactive' ),
								'plan'        => (string) ( $sponsor['tier'] ?? 'single' ),
								'license_key' => $sponsor['license_key'] ?? null,
								'expires_at'  => $sponsor['expires_at'] ?? null,
							),
						);
					}
				}
			}

			return array( 'ok' => true, 'record' => null );
		} catch ( Throwable $e ) {
			return array( 'ok' => false, 'record' => null );
		}
	}

	private static function resolve_from_user_meta_cache( int $user_id, int $now ): array {
		$cached = self::read_raw_user_meta_cache( $user_id );
		if ( ! is_array( $cached ) ) {
			return self::free_entitlement( 'inactive', null, 'none' );
		}
		return self::normalize_record( $cached, $now, 'user_meta_cache' );
	}

	private static function normalize_record( array $record, int $now, string $source ): array {
		$raw_status = strtolower( trim( (string) ( $record['status'] ?? 'inactive' ) ) );
		$plan_info  = self::parse_plan(
			(string) ( $record['plan'] ?? ( $record['tier'] ?? '' ) ),
			isset( $record['billing'] ) && is_string( $record['billing'] ) ? $record['billing'] : null
		);
		$license_key = isset( $record['license_key'] ) && is_string( $record['license_key'] )
			? trim( $record['license_key'] )
			: ( isset( $record['licenseKey'] ) && is_string( $record['licenseKey'] ) ? trim( $record['licenseKey'] ) : null );

		$raw_expires = array_key_exists( 'expires_at', $record )
			? $record['expires_at']
			: ( array_key_exists( 'expiresAt', $record ) ? $record['expiresAt'] : null );

		$expires_iso = null;
		$has_expiry  = null !== $raw_expires && '' !== $raw_expires;
		$expires_ts  = null;

		if ( $has_expiry ) {
			$parsed_ts = is_int( $raw_expires )
				? $raw_expires
				: ( is_string( $raw_expires ) ? strtotime( $raw_expires ) : false );
			if ( false === $parsed_ts ) {
				return self::free_entitlement( 'expired', null, $source );
			}
			$expires_ts  = (int) $parsed_ts;
			$expires_iso = gmdate( 'Y-m-d\TH:i:s\Z', $expires_ts );
		}

		$is_active_status = 'active' === $raw_status;
		if ( ! $is_active_status ) {
			$resolved_status = 'expired' === $raw_status ? 'expired' : 'inactive';
			return self::free_entitlement( $resolved_status, $expires_iso, $source );
		}

		$is_entitled = true;
		if ( $has_expiry ) {
			$use_store_entitled = 'gatekeeper' === $source
				&& class_exists( 'Gatekeeper_License_Store' )
				&& method_exists( 'Gatekeeper_License_Store', 'is_entitled' )
				&& class_exists( 'Gatekeeper_License_Products' )
				&& null !== Gatekeeper_License_Products::get( self::PRODUCT_ID );

			if ( $use_store_entitled ) {
				$is_entitled = (bool) Gatekeeper_License_Store::is_entitled( self::PRODUCT_ID, $record, $now );
			} else {
				$is_entitled = $expires_ts > $now;
			}
		}

		if ( ! $is_entitled ) {
			return self::free_entitlement( 'expired', $expires_iso, $source );
		}

		if ( ! in_array( $plan_info['tier'], self::PAID_TIERS, true ) ) {
			return self::free_entitlement( 'inactive', $expires_iso, $source );
		}

		return array(
			'tier'       => $plan_info['tier'],
			'status'     => 'active',
			'billing'    => $plan_info['billing'],
			'licenseKey' => '' !== (string) $license_key ? $license_key : null,
			'expiresAt'  => $expires_iso,
			'source'     => $source,
		);
	}

	private static function free_entitlement( string $status, ?string $expires_at, string $source ): array {
		return array(
			'tier'       => 'free',
			'status'     => $status,
			'billing'    => null,
			'licenseKey' => null,
			'expiresAt'  => $expires_at,
			'source'     => $source,
		);
	}

	private static function is_paid_active( array $entitlement ): bool {
		return 'active' === ( $entitlement['status'] ?? '' )
			&& in_array( $entitlement['tier'] ?? '', self::PAID_TIERS, true );
	}

	private static function parse_plan( string $raw_plan, ?string $explicit_billing ): array {
		$plan    = strtolower( trim( $raw_plan ) );
		$billing = self::sanitize_billing( $explicit_billing );

		if ( '' === $plan || 'free' === $plan ) {
			return array( 'tier' => 'free', 'billing' => null );
		}

		if ( null === $billing ) {
			$billing = false !== strpos( $plan, 'lifetime' ) ? 'lifetime' : 'annual';
		}

		if ( false !== strpos( $plan, 'turnkey' ) ) {
			return array( 'tier' => 'turnkey', 'billing' => $billing );
		}
		if ( false !== strpos( $plan, 'node' ) ) {
			return array( 'tier' => 'node', 'billing' => $billing );
		}
		if ( false !== strpos( $plan, 'team' ) || 'enterprise' === $plan || 'vip_bundle' === $plan ) {
			return array( 'tier' => 'team', 'billing' => $billing );
		}
		if ( false !== strpos( $plan, 'single' ) || 'solo_sponsor' === $plan || 'standard' === $plan ) {
			return array( 'tier' => 'single', 'billing' => $billing );
		}

		return array( 'tier' => 'free', 'billing' => null );
	}

	private static function select_best_record( array $records ): ?array {
		$fallback = null;
		foreach ( $records as $record ) {
			if ( ! is_array( $record ) ) {
				continue;
			}
			if ( 'active' === strtolower( (string) ( $record['status'] ?? '' ) ) ) {
				return $record;
			}
			if ( null === $fallback ) {
				$fallback = $record;
			}
		}
		return $fallback;
	}

	private static function candidate_account_ids( int $user_id ): array {
		$accounts = array();
		if ( function_exists( 'get_user_meta' ) ) {
			$stored = trim( (string) get_user_meta( $user_id, self::ACCOUNT_META_KEY, true ) );
			if ( '' !== $stored ) {
				$accounts[] = $stored;
			}
		}
		$uid_str = (string) $user_id;
		if ( ! in_array( $uid_str, $accounts, true ) ) {
			$accounts[] = $uid_str;
		}
		return $accounts;
	}

	private static function user_email_for( int $user_id ): string {
		if ( ! function_exists( 'get_userdata' ) ) {
			return '';
		}
		$user = get_userdata( $user_id );
		return ( is_object( $user ) && ! empty( $user->user_email ) ) ? strtolower( trim( (string) $user->user_email ) ) : '';
	}

	private static function read_raw_user_meta_cache( int $user_id ): ?array {
		if ( $user_id <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return null;
		}
		$raw = get_user_meta( $user_id, self::USER_META_KEY, true );
		return is_array( $raw ) ? $raw : null;
	}

	private static function clear_stale_cache( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		if ( function_exists( 'delete_user_meta' ) ) {
			delete_user_meta( $user_id, self::USER_META_KEY );
		} elseif ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, self::USER_META_KEY, array( 'tier' => 'free', 'status' => 'inactive' ) );
		}
	}

	/* ---- Server-side quota helpers ----------------------------------------------------------- */

	private static function build_quota_snapshot(
		int $user_id,
		string $kind,
		bool $is_unlimited,
		string $period,
		string $resets_at,
		int $ts
	): array {
		$limit = self::get_free_quota_limit( $kind );
		$used  = $user_id > 0 ? self::read_quota_used( $user_id, $kind, $period ) : 0;

		return array(
			'limit'     => $is_unlimited ? null : $limit,
			'used'      => $used,
			'remaining' => $is_unlimited ? null : max( 0, $limit - $used ),
			'unlimited' => $is_unlimited,
			'period'    => $period,
			'resetsAt'  => $resets_at,
		);
	}

	private static function get_free_quota_limit( string $kind ): int {
		$default = 'grade' === $kind ? self::FREE_GRADE_LIMIT : self::FREE_SCAN_LIMIT;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'card_vault_free_quota_limit', $default, $kind );
			if ( is_numeric( $filtered ) ) {
				return max( 0, (int) $filtered );
			}
		}
		return $default;
	}

	private static function quota_counter_name( int $user_id, string $kind, string $period ): string {
		return 'card_vault_' . $kind . '_u' . $user_id . '_' . $period;
	}

	private static function quota_meta_key( string $kind, string $period ): string {
		return self::QUOTA_META_PREFIX . $kind . '_' . $period;
	}

	private static function read_quota_used( int $user_id, string $kind, string $period ): int {
		$meta_val = 0;
		if ( function_exists( 'get_user_meta' ) ) {
			$meta_val = max( 0, (int) get_user_meta( $user_id, self::quota_meta_key( $kind, $period ), true ) );
		}

		if ( class_exists( 'Gatekeeper_License_Db' )
			&& method_exists( 'Gatekeeper_License_Db', 'counter' )
			&& method_exists( 'Gatekeeper_License_Db', 'read' )
		) {
			$row    = Gatekeeper_License_Db::counter( self::quota_counter_name( $user_id, $kind, $period ), self::QUOTA_COUNTER_TTL );
			$db_val = max( 0, (int) Gatekeeper_License_Db::read( $row ) );
			return max( $db_val, $meta_val );
		}

		return $meta_val;
	}

	private static function atomic_consume( int $user_id, string $kind, string $period, int $limit ): array {
		$meta_key = self::quota_meta_key( $kind, $period );

		// Path A: Gatekeeper atomic fixed-window counter with rollback on overflow.
		if ( function_exists( 'gatekeeper_counter_bump' ) ) {
			$counter_name = self::quota_counter_name( $user_id, $kind, $period );
			$after        = (int) gatekeeper_counter_bump( $counter_name, self::QUOTA_COUNTER_TTL, 1 );
			if ( $after > $limit ) {
				gatekeeper_counter_bump( $counter_name, self::QUOTA_COUNTER_TTL, -1 );
				$clamped = min( $limit, max( 0, $after - 1 ) );
				self::sync_quota_meta( $user_id, $meta_key, $clamped );
				return array( 'allowed' => false, 'used' => $clamped );
			}
			self::sync_quota_meta( $user_id, $meta_key, $after );
			return array( 'allowed' => true, 'used' => $after );
		}

		// Path B: Atomic MySQL conditional increment on wp_usermeta when $wpdb is available.
		global $wpdb;
		if ( is_object( $wpdb )
			&& ! empty( $wpdb->usermeta )
			&& method_exists( $wpdb, 'prepare' )
			&& method_exists( $wpdb, 'query' )
			&& method_exists( $wpdb, 'get_var' )
		) {
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s LIMIT 1",
					$user_id,
					$meta_key
				)
			);

			if ( null === $existing ) {
				if ( function_exists( 'add_user_meta' ) ) {
					add_user_meta( $user_id, $meta_key, 0, true );
				} else {
					$wpdb->query(
						$wpdb->prepare(
							"INSERT INTO {$wpdb->usermeta} (user_id, meta_key, meta_value) VALUES (%d, %s, '0')",
							$user_id,
							$meta_key
						)
					);
				}
			}

			$updated = (int) $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->usermeta} SET meta_value = CAST(meta_value AS UNSIGNED) + 1 WHERE user_id = %d AND meta_key = %s AND CAST(meta_value AS UNSIGNED) < %d",
					$user_id,
					$meta_key,
					$limit
				)
			);

			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $user_id, 'user_meta' );
			}

			$current = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key = %s LIMIT 1",
					$user_id,
					$meta_key
				)
			);

			return array(
				'allowed' => $updated > 0,
				'used'    => max( 0, $current ),
			);
		}

		// Path C: Standard WP user meta fallback (standalone/unit environments).
		$current = function_exists( 'get_user_meta' )
			? max( 0, (int) get_user_meta( $user_id, $meta_key, true ) )
			: 0;
		if ( $current >= $limit ) {
			return array( 'allowed' => false, 'used' => $current );
		}
		$after = $current + 1;
		self::sync_quota_meta( $user_id, $meta_key, $after );
		return array( 'allowed' => true, 'used' => $after );
	}

	private static function sync_quota_meta( int $user_id, string $meta_key, int $value ): void {
		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, $meta_key, max( 0, $value ) );
		}
	}

	/* ---- Time and sanitization helpers ------------------------------------------------------- */

	private static function now( ?int $override = null ): int {
		if ( null !== $override ) {
			return $override;
		}
		if ( null !== self::$now ) {
			return (int) self::$now;
		}
		return time();
	}

	private static function quota_period( int $ts ): string {
		return gmdate( 'Y-m', $ts );
	}

	private static function period_resets_at( int $ts ): string {
		$year  = (int) gmdate( 'Y', $ts );
		$month = (int) gmdate( 'n', $ts );
		$next  = gmmktime( 0, 0, 0, $month + 1, 1, $year );
		return gmdate( 'Y-m-d\TH:i:s\Z', $next );
	}

	private static function sanitize_tier( $tier ): string {
		$clean = strtolower( trim( (string) $tier ) );
		return in_array( $clean, self::PAID_TIERS, true ) ? $clean : 'free';
	}

	private static function sanitize_status( $status ): string {
		$clean = strtolower( trim( (string) $status ) );
		if ( in_array( $clean, array( 'active', 'expired', 'inactive' ), true ) ) {
			return $clean;
		}
		return 'inactive';
	}

	private static function sanitize_billing( $billing ): ?string {
		if ( ! is_string( $billing ) ) {
			return null;
		}
		$clean = strtolower( trim( $billing ) );
		return in_array( $clean, array( 'annual', 'lifetime' ), true ) ? $clean : null;
	}
}
