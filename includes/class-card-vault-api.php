<?php
/**
 * REST API Controller for My Card Vault.
 * Provides endpoints for card scanning, grading, catalog search, offline delta sync, and consignor portal.
 *
 * @package    Xophz_Compass_Card_Vault
 * @subpackage Xophz_Compass_Card_Vault/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class Card_Vault_API {

	/**
	 * REST namespace.
	 */
	const NAMESPACE = 'xophz-card-vault/v1';

	/**
	 * Macro photo bounds for /grade-card (aligned with client VaultApiClient.gradeCard).
	 */
	const MAX_MACRO_IMAGES_PER_GROUP = 4;
	const MAX_MACRO_IMAGE_CHARS      = 2000000;

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		// 1. Vision Card Scanning
		register_rest_route( self::NAMESPACE, '/scan-card', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_scan_card' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		// 2. Optical Grading & Defect Mapping
		register_rest_route( self::NAMESPACE, '/grade-card', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_grade_card' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		// 3. Master Catalog Search
		register_rest_route( self::NAMESPACE, '/pokemon/search', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'handle_pokemon_search' ),
			'permission_callback' => '__return_true',
		) );

		// 4. Offline Delta Sync & Auto-Delist
		register_rest_route( self::NAMESPACE, '/sync/delta', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_sync_delta' ),
			'permission_callback' => array( $this, 'check_dealer_permission' ),
		) );

		// 5. Scoped Consignor Dashboard Data
		register_rest_route( self::NAMESPACE, '/consignor/dashboard', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'handle_consignor_dashboard' ),
			'permission_callback' => array( $this, 'check_consignor_or_dealer_permission' ),
		) );

		// 6. Dealer Portal Aggregate Summary
		register_rest_route( self::NAMESPACE, '/dealer/summary', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'handle_dealer_summary' ),
			'permission_callback' => array( $this, 'check_dealer_permission' ),
		) );

		// 7. Consignors List & Creation
		register_rest_route( self::NAMESPACE, '/consignors', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_get_consignors' ),
				'permission_callback' => array( $this, 'check_dealer_permission' ),
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_create_consignor' ),
				'permission_callback' => array( $this, 'check_dealer_permission' ),
			),
		) );

		// 8. Payouts Ledger & Settlement
		register_rest_route( self::NAMESPACE, '/payouts', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'handle_get_payouts' ),
			'permission_callback' => array( $this, 'check_dealer_permission' ),
		) );

		register_rest_route( self::NAMESPACE, '/payouts/settle', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_settle_payout' ),
			'permission_callback' => array( $this, 'check_dealer_permission' ),
		) );

		// 9. Community Collector Collection
		register_rest_route( self::NAMESPACE, '/collector/collection', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'handle_get_collector_collection' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		register_rest_route( self::NAMESPACE, '/collector/collection/sync', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_sync_collector_collection' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		// 10. Consignment Intake Pipeline
		register_rest_route( self::NAMESPACE, '/intake/submit', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_submit_intake' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		register_rest_route( self::NAMESPACE, '/intake/batches', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'handle_get_intake_batches' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		register_rest_route( self::NAMESPACE, '/intake/appraise', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_appraise_intake' ),
			'permission_callback' => array( $this, 'check_dealer_permission' ),
		) );

		register_rest_route( self::NAMESPACE, '/intake/accept', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_accept_intake' ),
			'permission_callback' => array( $this, 'check_dealer_permission' ),
		) );

		// 11. Card Show Public Showcase & Vendor Bids
		register_rest_route( self::NAMESPACE, '/showcase/(?P<slug>[^/]+)', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'handle_get_showcase' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( self::NAMESPACE, '/showcase/(?P<slug>[^/]+)/bid', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_submit_show_bid' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( self::NAMESPACE, '/collector/bids', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'handle_get_collector_bids' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		register_rest_route( self::NAMESPACE, '/collector/bids/(?P<id>\d+)/action', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_action_collector_bid' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		// 12. Community Settings
		register_rest_route( self::NAMESPACE, '/settings/community', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_get_community_settings' ),
				'permission_callback' => '__return_true',
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_update_community_settings' ),
				'permission_callback' => array( $this, 'check_dealer_permission' ),
			),
		) );

		// 12b. Trade Desk & WooCommerce Sync Settings
		register_rest_route( self::NAMESPACE, '/settings/trade', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_get_trade_settings' ),
				'permission_callback' => array( $this, 'check_authenticated_permission' ),
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_update_trade_settings' ),
				'permission_callback' => array( $this, 'check_dealer_permission' ),
			),
		) );

		// 13. POS Checkout & Stripe Connectors
		register_rest_route( self::NAMESPACE, '/pos/config', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'handle_get_pos_config' ),
			'permission_callback' => '__return_true',
		) );

		// Staff only: this route creates orders and completes cash, split and store-credit sales.
		register_rest_route( self::NAMESPACE, '/pos/checkout', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_pos_checkout' ),
			'permission_callback' => array( $this, 'check_dealer_permission' ),
		) );

		// Authenticated users only: settles the POS order bound to the Stripe session id once Stripe confirms it.
		register_rest_route( self::NAMESPACE, '/pos/verify-payment', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_pos_verify_payment' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		// 14. Shop Products (Bazaar WooCommerce Parity)
		register_rest_route( self::NAMESPACE, '/products', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_get_products' ),
				'permission_callback' => '__return_true',
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_save_product' ),
				'permission_callback' => array( $this, 'check_dealer_permission' ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/products/stock', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_update_product_stock' ),
			'permission_callback' => array( $this, 'check_dealer_permission' ),
		) );

		register_rest_route( self::NAMESPACE, '/products/lookup-barcode', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_lookup_barcode' ),
			'permission_callback' => array( $this, 'check_dealer_permission' ),
		) );

		// 15. Card Vault License Checkout Session (Bazaar Integration) & Server Entitlement Status
		register_rest_route( self::NAMESPACE, '/license/checkout', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_license_checkout' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( self::NAMESPACE, '/license/status', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( 'Card_Vault_License', 'handle_license_status' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		// 15b. Floor Rep & Partner Referral Summary
		register_rest_route( self::NAMESPACE, '/referrals/summary', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'handle_referral_summary' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		// 16. Dedicated Authentication Endpoints (Bypasses wp-login.php Turnstile)
		add_filter( 'rest_authentication_errors', array( $this, 'bypass_cookie_check_for_auth' ), 999 );

		register_rest_route( self::NAMESPACE, '/auth/login', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_auth_login' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( self::NAMESPACE, '/auth/register', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_auth_register' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( self::NAMESPACE, '/auth/logout', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( $this, 'handle_auth_logout' ),
			'permission_callback' => array( $this, 'check_authenticated_permission' ),
		) );

		register_rest_route( self::NAMESPACE, '/auth/me', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( $this, 'handle_auth_me' ),
			'permission_callback' => '__return_true',
		) );
	}

	/**
	 * Permission check for authenticated users.
	 *
	 * @return bool
	 */
	public function check_authenticated_permission() {
		return is_user_logged_in() && get_current_user_id() > 0;
	}

	/**
	 * Gate a Gemini-backed request: payload size cap and a per-user, per-IP rate limit.
	 *
	 * Guarantees: an oversized payload is rejected before any Gemini call, and one
	 * user or one IP is limited to the filtered number of AI calls per window.
	 * Not guaranteed: the counter is a transient read then write, so simultaneous
	 * requests can slip a few calls past the limit; and it is not a monthly quota
	 * or a licence entitlement.
	 *
	 * @param string[] $images            Raw image strings as sent by the client (may carry a data URI header).
	 * @param int|null $default_max_bytes Optional default byte cap before applying card_vault_ai_max_image_bytes filter.
	 * @return WP_REST_Response|null Error response, or null when the request may proceed.
	 */
	private function guard_ai_request( $images, $default_max_bytes = null ) {
		$base_cap  = null !== $default_max_bytes ? (int) $default_max_bytes : 8 * MB_IN_BYTES;
		$max_bytes = (int) apply_filters( 'card_vault_ai_max_image_bytes', $base_cap );
		$total     = 0;
		foreach ( $images as $image ) {
			$total += is_string( $image ) ? strlen( $image ) : 0;
		}
		if ( $total > $max_bytes ) {
			return new WP_REST_Response( array(
				'error' => 'Image payload is too large.',
				'code'  => 'payload_too_large',
			), 413 );
		}

		$limit  = (int) apply_filters( 'card_vault_ai_rate_limit', 30 );
		$window = (int) apply_filters( 'card_vault_ai_rate_window', HOUR_IN_SECONDS );
		if ( $limit < 1 || $window < 1 ) {
			return null;
		}

		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$buckets = array(
			'u' . get_current_user_id(),
			'ip' . md5( $ip ),
		);
		$keys    = array();
		foreach ( $buckets as $bucket ) {
			$key   = 'cv_ai_rl_' . $bucket;
			$count = (int) get_transient( $key );
			if ( $count >= $limit ) {
				$response = new WP_REST_Response( array(
					'error' => 'Too many scan or grade requests. Try again later.',
					'code'  => 'rate_limited',
				), 429 );
				$response->header( 'Retry-After', (string) $window );
				return $response;
			}
			$keys[ $key ] = $count;
		}
		foreach ( $keys as $key => $count ) {
			set_transient( $key, $count + 1, $window );
		}

		return null;
	}

	/**
	 * Per-IP transient rate limiter for intentionally public write endpoints.
	 *
	 * @param string $key_prefix     Transient key prefix.
	 * @param int    $default_limit  Max requests per window.
	 * @param int    $default_window Window in seconds.
	 * @param string $filter_prefix  Filter hook prefix for limit and window overrides.
	 * @return WP_REST_Response|null 429 response when throttled, or null when allowed.
	 */
	private function guard_public_rate_limit( string $key_prefix, int $default_limit, int $default_window, string $filter_prefix ) {
		$limit  = (int) apply_filters( $filter_prefix . '_rate_limit', $default_limit );
		$window = (int) apply_filters( $filter_prefix . '_rate_window', $default_window );
		if ( $limit < 1 || $window < 1 ) {
			return null;
		}

		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key   = $key_prefix . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			$response = new WP_REST_Response( array(
				'success' => false,
				'error'   => 'Too many requests. Please try again later.',
				'code'    => 'rate_limited',
			), 429 );
			if ( method_exists( $response, 'header' ) ) {
				$response->header( 'Retry-After', (string) $window );
			}
			return $response;
		}

		set_transient( $key, $count + 1, $window );
		return null;
	}

	/**
	 * Validate an optional macro photo group (cornerImages or surfaceImages) on /grade-card.
	 *
	 * @param mixed  $raw_value  Incoming JSON field value.
	 * @param string $field_name Field name for error messages.
	 * @return array<int, string>|WP_REST_Response Validated image strings or 400/413 error response.
	 */
	private function validate_macro_images( $raw_value, string $field_name ) {
		if ( null === $raw_value ) {
			return array();
		}

		if ( ! is_array( $raw_value ) ) {
			return new WP_REST_Response( array(
				'error' => sprintf( '%s must be an array of image strings.', $field_name ),
				'code'  => 'invalid_macro_images',
			), 400 );
		}

		if ( count( $raw_value ) > self::MAX_MACRO_IMAGES_PER_GROUP ) {
			return new WP_REST_Response( array(
				'error' => sprintf( '%s accepts at most %d images per request.', $field_name, self::MAX_MACRO_IMAGES_PER_GROUP ),
				'code'  => 'too_many_macro_images',
			), 400 );
		}

		$validated = array();
		foreach ( $raw_value as $idx => $entry ) {
			if ( ! is_string( $entry ) || '' === trim( $entry ) ) {
				return new WP_REST_Response( array(
					'error' => sprintf( '%s[%d] must be a non-empty base64 image string.', $field_name, $idx ),
					'code'  => 'invalid_macro_image',
				), 400 );
			}

			if ( strlen( $entry ) > self::MAX_MACRO_IMAGE_CHARS ) {
				return new WP_REST_Response( array(
					'error' => sprintf( '%s[%d] exceeds the maximum allowed image size (%d characters).', $field_name, $idx, self::MAX_MACRO_IMAGE_CHARS ),
					'code'  => 'macro_image_too_large',
				), 413 );
			}

			$validated[] = $entry;
		}

		return $validated;
	}

	/**
	 * Permission check for dealer operations.
	 *
	 * @return bool
	 */
	public function check_dealer_permission() {
		return current_user_can( 'manage_card_vault' ) || current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Permission check for consignor dashboard.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function check_consignor_or_dealer_permission( $request ) {
		$user = wp_get_current_user();
		if ( ! $user || 0 === $user->ID ) {
			return false;
		}

		if ( current_user_can( 'manage_card_vault' ) || current_user_can( 'manage_options' ) || current_user_can( 'view_consignor_dashboard' ) ) {
			return true;
		}

		return in_array( 'card_vault_consignor', (array) $user->roles, true );
	}

	/**
	 * Handle POST /scan-card: Vision model card identification.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_scan_card( $request ) {
		$params     = $request->get_json_params();
		$params     = is_array( $params ) ? $params : array();
		$image_b64  = $params['imageBase64'] ?? $params['image'] ?? '';
		$mime_type  = $params['mimeType'] ?? 'image/jpeg';
		$text_hint  = sanitize_text_field( is_scalar( $params['textHint'] ?? $params['query'] ?? '' ) ? (string) ( $params['textHint'] ?? $params['query'] ?? '' ) : '' );

		if ( ! is_string( $image_b64 ) || '' === trim( $image_b64 ) ) {
			return new WP_REST_Response( array( 'error' => 'No image data provided.' ), 400 );
		}

		$allowed_mimes = class_exists( 'Card_Vault_Gemini' )
			? Card_Vault_Gemini::ALLOWED_IMAGE_MIMES
			: array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );
		if ( ! is_string( $mime_type ) || ! in_array( strtolower( trim( $mime_type ) ), $allowed_mimes, true ) ) {
			return new WP_REST_Response( array(
				'error' => 'Unsupported image MIME type.',
				'code'  => 'invalid_mime_type',
			), 400 );
		}
		$mime_type = strtolower( trim( $mime_type ) );

		$blocked = $this->guard_ai_request( array( $image_b64 ) );
		if ( $blocked ) {
			return $blocked;
		}

		if ( class_exists( 'Card_Vault_License' ) ) {
			if ( $quota_err = Card_Vault_License::enforce_quota_response( get_current_user_id(), 'scan' ) ) {
				return $quota_err;
			}
		}

		// Strip data URI header if present
		if ( strpos( $image_b64, 'base64,' ) !== false ) {
			$parts     = explode( 'base64,', $image_b64 );
			$image_b64 = $parts[1];
		}

		$system_instruction = 'You are an expert Pokemon card authenticator and cataloger for My Card Vault. Inspect the provided card photo and extract: cardName, setName, cardNumber, rarity, finish (Holo, Reverse Holo, Non-Holo), estimatedCondition (NM, LP, MP, HP, DMG), confidence (number 0-1), and visualNotes. Output valid JSON matching this schema exactly.';

		$prompt_text = 'Identify this Pokemon card.';
		if ( ! empty( $text_hint ) ) {
			$prompt_text .= sprintf( ' User text context/hint: %s.', $text_hint );
		}
		$prompt_text .= ' Return JSON with keys: cardName, setName, cardNumber, rarity, finish, estimatedCondition, confidence, visualNotes.';

		$prompt_parts = array(
			array(
				'inlineData' => array(
					'mimeType' => $mime_type,
					'data'     => $image_b64,
				),
			),
			array(
				'text' => $prompt_text,
			),
		);

		$result = Card_Vault_Gemini::generate_content( $prompt_parts, $system_instruction );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'error'   => $result->get_error_message(),
				'code'    => $result->get_error_code(),
			), 500 );
		}

		// Attempt catalog match if database is available
		$matched_card = null;
		$card_name    = $result['cardName'] ?? '';
		$card_number  = $result['cardNumber'] ?? '';
		$set_name     = $result['setName'] ?? '';

		if ( class_exists( 'Card_Vault_Catalog_DB' ) ) {
			$matched_cards = array();
			if ( ! empty( $card_name ) ) {
				$search_q = trim( $card_name . ' ' . $card_number );
				$matched_cards = Card_Vault_Catalog_DB::search_cards( $search_q, array(), 1 );
				if ( empty( $matched_cards ) ) {
					$matched_cards = Card_Vault_Catalog_DB::search_cards( $card_name, array(), 1 );
				}
			}
			// If still empty and text_hint was provided, search by text_hint
			if ( empty( $matched_cards ) && ! empty( $text_hint ) ) {
				$matched_cards = Card_Vault_Catalog_DB::search_cards( $text_hint, array(), 1 );
			}
			if ( ! empty( $matched_cards[0] ) ) {
				$card_row = $matched_cards[0];
				$matched_card = array(
					'id'             => (string) $card_row['id'],
					'name'           => $card_row['name'],
					'supertype'      => $card_row['stage_or_subtype'] ?: 'Pokémon',
					'subtypes'       => ! empty( $card_row['sub_type_name'] ) ? array( $card_row['sub_type_name'] ) : array( 'Basic' ),
					'hp'             => ! empty( $card_row['hp'] ) ? (string) $card_row['hp'] : null,
					'types'          => ! empty( $card_row['card_type'] ) ? array( $card_row['card_type'] ) : array(),
					'setName'        => $card_row['group_name'] ?: $set_name,
					'setCode'        => $card_row['group_abbrev'] ?: (string) $card_row['group_id'],
					'setSeries'      => $card_row['group_name'] ?: $set_name,
					'setReleaseYear' => ! empty( $card_row['updated_at'] ) ? (int) date( 'Y', $card_row['updated_at'] ) : (int) date( 'Y' ),
					'number'         => (string) ( $card_row['clean_number'] ?: $card_row['raw_number'] ?: $card_number ),
					'totalSetNumber' => ! empty( $card_row['total_set_number'] ) ? (string) $card_row['total_set_number'] : '',
					'rarity'         => $card_row['rarity'] ?: ( $result['rarity'] ?? 'Common' ),
					'artist'         => '',
					'imageUrl'       => $card_row['image_url'] ?: '',
					'smallImageUrl'  => $card_row['image_url'] ?: '',
					'pricing'        => array(
						'rawMarketPrice'        => (float) ( $card_row['market_price'] ?? 0.0 ),
						'rawLowPrice'           => (float) ( $card_row['low_price'] ?? 0.0 ),
						'rawMidPrice'           => (float) ( $card_row['mid_price'] ?? 0.0 ),
						'rawHighPrice'          => (float) ( $card_row['high_price'] ?? 0.0 ),
						'psa9Price'             => (float) ( $card_row['psa9_price'] ?? 0.0 ),
						'psa10Price'            => (float) ( $card_row['psa10_price'] ?? 0.0 ),
						'lastUpdated'           => ! empty( $card_row['updated_at'] ) ? gmdate( 'c', (int) $card_row['updated_at'] ) : '',
						'source'                => $card_row['pricing_source'] ?: 'TCGPlayer',
						'thirtyDayTrendPercent' => 0.0,
					),
				);
			}
		}

		// If no DB match, construct a valid domain PokemonCard envelope from Gemini scan data
		if ( ! $matched_card && ! empty( $card_name ) ) {
			$clean_num = trim( explode( '/', $card_number )[0] );
			$total_num = strpos( $card_number, '/' ) !== false ? trim( explode( '/', $card_number )[1] ) : '';
			$matched_card = array(
				'id'             => 'scan-' . sanitize_title( $card_name ) . '-' . ( $clean_num ?: '0' ),
				'name'           => $card_name,
				'supertype'      => 'Pokémon',
				'subtypes'       => array( 'Basic' ),
				'hp'             => null,
				'types'          => array(),
				'setName'        => $set_name ?: 'Scanned Set',
				'setCode'        => 'SCAN',
				'setSeries'      => $set_name ?: 'Scanned Set',
				'setReleaseYear' => (int) date( 'Y' ),
				'number'         => $clean_num ?: $card_number,
				'totalSetNumber' => $total_num,
				'rarity'         => $result['rarity'] ?? 'Common',
				'artist'         => '',
				'imageUrl'       => '',
				'smallImageUrl'  => '',
				'pricing'        => array(
					'rawMarketPrice'        => 0.0,
					'rawLowPrice'           => 0.0,
					'rawMidPrice'           => 0.0,
					'rawHighPrice'          => 0.0,
					'psa9Price'             => 0.0,
					'psa10Price'            => 0.0,
					'lastUpdated'           => gmdate( 'c' ),
					'source'                => 'Gemini Vision Scan',
					'thirtyDayTrendPercent' => 0.0,
				),
			);
		}

		$result['matchedCard'] = $matched_card;

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Handle POST /grade-card: Optical grading evaluation, defect mapping, subgrades, and ROI.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_grade_card( $request ) {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : array();

		$front_image = $params['frontImage'] ?? '';
		$back_image  = $params['backImage'] ?? '';
		$card_name   = isset( $params['cardName'] ) && is_scalar( $params['cardName'] ) ? (string) $params['cardName'] : 'Pokemon Card';
		$set_name    = isset( $params['setName'] ) && is_scalar( $params['setName'] ) ? (string) $params['setName'] : '';
		$card_number = isset( $params['cardNumber'] ) && is_scalar( $params['cardNumber'] ) ? (string) $params['cardNumber'] : '';
		$raw_price   = isset( $params['rawMarketPrice'] ) ? floatval( $params['rawMarketPrice'] ) : 0.00;
		$psa10_price = isset( $params['psa10Price'] ) ? floatval( $params['psa10Price'] ) : 0.00;
		$psa9_price  = isset( $params['psa9Price'] ) ? floatval( $params['psa9Price'] ) : 0.00;

		if ( ! is_string( $front_image ) || '' === trim( $front_image ) ) {
			return new WP_REST_Response( array( 'error' => 'Front card image is required for optical grading.' ), 400 );
		}

		if ( ! is_string( $back_image ) ) {
			return new WP_REST_Response( array( 'error' => 'Back card image must be a base64 image string.' ), 400 );
		}

		$corner_images = $this->validate_macro_images( $params['cornerImages'] ?? null, 'cornerImages' );
		if ( $corner_images instanceof WP_REST_Response ) {
			return $corner_images;
		}

		$surface_images = $this->validate_macro_images( $params['surfaceImages'] ?? null, 'surfaceImages' );
		if ( $surface_images instanceof WP_REST_Response ) {
			return $surface_images;
		}

		$all_images  = array_merge( array( $front_image, $back_image ), $corner_images, $surface_images );
		$macro_count = count( $corner_images ) + count( $surface_images );
		$size_cap    = ( 8 * MB_IN_BYTES ) + ( $macro_count * self::MAX_MACRO_IMAGE_CHARS );

		$blocked = $this->guard_ai_request( $all_images, $size_cap );
		if ( $blocked ) {
			return $blocked;
		}

		if ( class_exists( 'Card_Vault_License' ) ) {
			if ( $quota_err = Card_Vault_License::enforce_quota_response( get_current_user_id(), 'grade' ) ) {
				return $quota_err;
			}
		}

		$system_instruction = 'You are an optical trading card grading engine applying PSA, BGS, and CGC standards. Analyze the images for: centering, corners, edges, and surface. Predict an integer grade 1-10, gradeLabel (e.g. Gem Mint 10, Mint 9, Near Mint-Mint 8), subgrades (centering, corners, edges, surface), defects array (with id, title, category, severity [minor, moderate, severe], xPercent [0-100], yPercent [0-100], notes), recommendation (SUBMIT_PSA_GEM_10, SUBMIT_BGS_TRUE_GEM, or SELL_AS_NM_RAW), and overallSummary.';

		// A price of 0 means the client had no price: do not feed the model made-up ROI inputs.
		if ( $raw_price > 0 && $psa10_price > 0 && $psa9_price > 0 ) {
			$price_text = sprintf(
				'Raw market price: $%0.2f, PSA 10 price: $%0.2f, PSA 9 price: $%0.2f.',
				$raw_price,
				$psa10_price,
				$psa9_price
			);
		} else {
			$price_text = 'Market prices are unknown: set every roi dollar figure to null and state in overallSummary that ROI is unavailable.';
		}

		$macro_text = '';
		if ( $macro_count > 0 ) {
			$macro_text = sprintf(
				' Additional close-up macro photos are attached (%d corner, %d surface); incorporate macro evidence into the corners and surface subgrades and defects.',
				count( $corner_images ),
				count( $surface_images )
			);
		}

		$prompt_text = sprintf(
			'Perform optical grading for %s (%s #%s). %s%s Output strict JSON with: predictedGrade, gradeLabel, subgrades, defects, roi, overallSummary.',
			'' !== $card_name ? $card_name : 'an unidentified card',
			$set_name,
			$card_number,
			$price_text,
			$macro_text
		);

		$parts = Card_Vault_Gemini::build_grade_parts(
			$front_image,
			$back_image,
			$corner_images,
			$surface_images,
			$prompt_text
		);

		$result = Card_Vault_Gemini::generate_content( $parts, $system_instruction );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'error' => $result->get_error_message(),
				'code'  => $result->get_error_code(),
			), 500 );
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Handle GET /pokemon/search: Master Pokémon catalog query without creating empty WooCommerce products.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_pokemon_search( $request ) {
		$q      = strtolower( trim( $request->get_param( 'q' ) ?: '' ) );
		$set    = strtolower( trim( $request->get_param( 'set' ) ?: '' ) );
		$rarity = strtolower( trim( $request->get_param( 'rarity' ) ?: '' ) );
		$page   = max( 1, (int) ( $request->get_param( 'page' ) ?: 1 ) );
		$limit  = max( 1, min( 100, (int) ( $request->get_param( 'limit' ) ?: 50 ) ) );

		$catalog_file = XOPHZ_COMPASS_CARD_VAULT_PATH . 'includes/data/pokemon-catalog.json';
		$cards = array();

		if ( file_exists( $catalog_file ) ) {
			$raw_data = file_get_contents( $catalog_file );
			$cards    = json_decode( $raw_data, true ) ?: array();
		}

		$filtered = array();
		foreach ( $cards as $card ) {
			if ( ! empty( $q ) ) {
				$name_match   = strpos( strtolower( $card['name'] ?? '' ), $q ) !== false;
				$number_match = strpos( strtolower( $card['number'] ?? '' ), $q ) !== false;
				$id_match     = strpos( strtolower( $card['id'] ?? '' ), $q ) !== false;
				if ( ! $name_match && ! $number_match && ! $id_match ) {
					continue;
				}
			}

			if ( ! empty( $set ) && strtolower( $card['setName'] ?? '' ) !== $set ) {
				continue;
			}

			if ( ! empty( $rarity ) && strtolower( $card['rarity'] ?? '' ) !== $rarity ) {
				continue;
			}

			$filtered[] = $card;
		}

		$total = count( $filtered );
		$paged = array_slice( $filtered, ( $page - 1 ) * $limit, $limit );

		return new WP_REST_Response( array(
			'count' => $total,
			'cards' => $paged,
		), 200 );
	}

	/**
	 * Handle POST /sync/delta: Offline queue synchronization and WooCommerce auto-delist.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_sync_delta( $request ) {
		$params            = $request->get_json_params();
		$params            = is_array( $params ) ? $params : array();
		$sales             = $params['sales'] ?? array();
		$inventory_updates = $params['inventoryUpdates'] ?? array();
		$inventory_deletes = $params['inventoryDeletes'] ?? array();

		$synced_sales      = 0;
		$synced_inventory  = 0;
		$skipped_inventory = 0;
		$deleted_inventory = 0;
		$delisted_products = array();
		$errors            = array();

		// 1. Process sales deltas (stock deductions, auto-delisting, consignment payouts)
		if ( ! empty( $sales ) && is_array( $sales ) ) {
			$sales_result = Card_Vault_WC_Sync::process_sales_delta( $sales );
			$synced_sales = $sales_result['synced_sales'];
			$delisted_products = $sales_result['delisted_products'];
			if ( ! empty( $sales_result['errors'] ) ) {
				$errors = array_merge( $errors, $sales_result['errors'] );
			}
		}

		// 2. Process inventory updates (new acquisitions or restocks pushed to WooCommerce)
		if ( ! empty( $inventory_updates ) && is_array( $inventory_updates ) ) {
			foreach ( $inventory_updates as $item ) {
				$result = Card_Vault_WC_Sync::sync_inventory_item( $item );
				if ( is_wp_error( $result ) ) {
					$errors[] = $result->get_error_message();
				} elseif ( 0 === $result ) {
					$skipped_inventory++;
				} else {
					$synced_inventory++;
				}
			}
		}

		// 3. Process inventory deletes (delist/draft matching WooCommerce products by vault ID)
		if ( ! empty( $inventory_deletes ) && is_array( $inventory_deletes ) ) {
			$seen_deletes = array();
			foreach ( $inventory_deletes as $raw_vault_id ) {
				if ( ! is_scalar( $raw_vault_id ) ) {
					continue;
				}
				$vault_id = sanitize_text_field( (string) $raw_vault_id );
				if ( '' === $vault_id || isset( $seen_deletes[ $vault_id ] ) ) {
					continue;
				}
				$seen_deletes[ $vault_id ] = true;

				$delisted_id = Card_Vault_WC_Sync::delist_inventory_item_by_vault_id( $vault_id );
				if ( is_wp_error( $delisted_id ) ) {
					$errors[] = $delisted_id->get_error_message();
				} elseif ( $delisted_id > 0 ) {
					$deleted_inventory++;
					$delisted_products[] = (int) $delisted_id;
				}
			}
		}

		return new WP_REST_Response( array(
			'success'          => empty( $errors ),
			'syncedSales'      => $synced_sales,
			'syncedInventory'  => $synced_inventory,
			'skippedInventory' => $skipped_inventory,
			'deletedInventory' => $deleted_inventory,
			'delistedProducts' => array_values( array_unique( $delisted_products ) ),
			'errors'           => $errors,
		), 200 );
	}

	/**
	 * Handle GET /consignor/dashboard: Scoped consignor data endpoint.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_consignor_dashboard( $request ) {
		$user      = wp_get_current_user();
		$is_dealer = current_user_can( 'manage_card_vault' ) || current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );

		$requested_id = $request->get_param( 'consignor_id' );

		if ( $is_dealer && ! empty( $requested_id ) ) {
			$consignor = Card_Vault_Consignments::get_consignor( $requested_id );
		} else {
			// Find consignor linked to current user
			$consignor = Card_Vault_Consignments::get_consignor_by_user_id( $user->ID );
			if ( ! $consignor && ! empty( $user->user_email ) ) {
				$consignor = Card_Vault_Consignments::get_consignor_by_email( $user->user_email, $user->ID );
			}
		}

		if ( ! $consignor ) {
			return new WP_REST_Response( array(
				'consignor'       => null,
				'summary'         => null,
				'activeInventory' => array(),
				'sales'           => array(),
				'message'         => 'No linked consignor profile found.',
			), 200 );
		}

		$consignor_id = $consignor['consignor_id'];
		$summary      = Card_Vault_Consignments::get_consignor_summary( $consignor_id );
		$inventory    = Card_Vault_WC_Sync::get_consignor_active_inventory( $consignor_id );
		$payouts      = Card_Vault_Consignments::get_payouts( array(
			'consignor_id' => $consignor_id,
			'limit'        => 100,
		) );

		return new WP_REST_Response( array(
			'consignor'       => $consignor,
			'summary'         => $summary,
			'activeInventory' => $inventory,
			'sales'           => $payouts,
		), 200 );
	}

	/**
	 * Handle GET /dealer/summary.
	 */
	public function handle_dealer_summary( $request ) {
		$summary = Card_Vault_Consignments::get_dealer_aggregate_summary();
		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $summary,
		), 200 );
	}

	/**
	 * Handle GET /consignors.
	 */
	public function handle_get_consignors( $request ) {
		$status = $request->get_param( 'status' ) ?? '';
		$search = $request->get_param( 'search' ) ?? '';
		$limit  = (int) ( $request->get_param( 'limit' ) ?? 50 );

		$consignors = Card_Vault_Consignments::get_consignors( array(
			'status' => $status,
			'search' => $search,
			'limit'  => $limit,
		) );

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $consignors,
		), 200 );
	}

	/**
	 * Handle POST /consignors.
	 */
	public function handle_create_consignor( $request ) {
		$params = $request->get_json_params();
		$result = Card_Vault_Consignments::create_consignor( $params );

		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'message' => $result->get_error_message(),
			), 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $result,
		), 201 );
	}

	/**
	 * Handle GET /payouts.
	 */
	public function handle_get_payouts( $request ) {
		$status       = $request->get_param( 'payout_status' ) ?? '';
		$consignor_id = $request->get_param( 'consignor_id' ) ?? '';
		$limit        = (int) ( $request->get_param( 'limit' ) ?? 100 );

		$args = array( 'limit' => $limit );
		if ( ! empty( $status ) ) {
			$args['payout_status'] = $status;
		}
		if ( ! empty( $consignor_id ) ) {
			$args['consignor_id'] = $consignor_id;
		}

		$payouts = Card_Vault_Consignments::get_payouts( $args );

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $payouts,
		), 200 );
	}

	/**
	 * Handle POST /payouts/settle.
	 */
	public function handle_settle_payout( $request ) {
		$params            = $request->get_json_params();
		$payout_id         = $params['payout_id'] ?? 0;
		$payment_method    = $params['payment_method'] ?? 'Cash';
		$payment_reference = $params['payment_reference'] ?? '';

		if ( empty( $payout_id ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'message' => 'Missing payout identifier.',
			), 400 );
		}

		$success = Card_Vault_Consignments::mark_payout_paid( $payout_id, $payment_method, $payment_reference );

		if ( ! $success ) {
			return new WP_REST_Response( array(
				'success' => false,
				'message' => 'Payout could not be settled. It may no longer be unpaid (paid, voided or under clawback); the ledger was refreshed.',
			), 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
		), 200 );
	}

	/**
	 * Handle GET /collector/collection.
	 */
	public function handle_get_collector_collection( $request ) {
		$user_id = get_current_user_id();
		$items = Card_Vault_Community::get_collector_items( $user_id );

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $items,
			'deletions' => Card_Vault_Collection_Deletions::get_list( $user_id ),
			'meta'    => array(
				'timestamp' => time(),
				'version'   => defined( 'XOPHZ_COMPASS_CARD_VAULT_VERSION' ) ? XOPHZ_COMPASS_CARD_VAULT_VERSION : '1.0.0',
			),
		), 200 );
	}

	/**
	 * Handle POST /collector/collection/sync.
	 *
	 * With a `deletions` list only the recorded cards are removed, and `deletionsAccepted`
	 * tells the app it may drop its own records. Without the field (older apps) a card
	 * missing from `items` is removed.
	 */
	public function handle_sync_collector_collection( $request ) {
		$user_id = get_current_user_id();
		$params = $request->get_json_params();
		$items = isset( $params['items'] ) && is_array( $params['items'] ) ? $params['items'] : array();

		// Only an explicit replaceAll: true lets an empty push clear a non-empty collection.
		$replace_all = isset( $params['replaceAll'] ) && true === $params['replaceAll'];
		$deletions   = isset( $params['deletions'] ) && is_array( $params['deletions'] ) ? $params['deletions'] : null;
		$success     = Card_Vault_Community::sync_collector_items( $user_id, $items, $replace_all, $deletions );

		return new WP_REST_Response( array(
			'success' => $success,
			'deletionsAccepted' => $success && null !== $deletions,
			'error'   => $success ? null : 'Collection not synced: the push was empty over a saved collection without replaceAll, it had too many items or delete records, or the records could not be saved.',
			'meta'    => array(
				'timestamp' => time(),
				'count'     => count( $items ),
			),
		), $success ? 200 : 400 );
	}

	/**
	 * Handle POST /intake/submit.
	 */
	public function handle_submit_intake( $request ) {
		$user_id = get_current_user_id();
		$params = $request->get_json_params();

		$result = Card_Vault_Community::submit_intake_batch( $user_id, $params );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $result->get_error_message(),
			), $result->get_error_data()['status'] ?? 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $result,
			'meta'    => array(
				'timestamp' => time(),
			),
		), 201 );
	}

	/**
	 * Handle GET /intake/batches.
	 */
	public function handle_get_intake_batches( $request ) {
		$user_id = get_current_user_id();
		$is_dealer = $this->check_dealer_permission();

		$args = array();
		// If not dealer, scope strictly to user's batches
		if ( ! $is_dealer ) {
			$args['wp_user_id'] = $user_id;
		} elseif ( $request->get_param( 'collector_id' ) ) {
			$args['wp_user_id'] = (int) $request->get_param( 'collector_id' );
		}

		if ( $request->get_param( 'status' ) ) {
			$args['status'] = sanitize_text_field( $request->get_param( 'status' ) );
		}

		if ( $request->get_param( 'batch_code' ) ) {
			$args['batch_code'] = sanitize_text_field( $request->get_param( 'batch_code' ) );
		}

		$batches = Card_Vault_Community::get_intake_batches( $args );

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $batches,
			'meta'    => array(
				'timestamp' => time(),
				'count'     => count( $batches ),
			),
		), 200 );
	}

	/**
	 * Handle POST /intake/appraise.
	 */
	public function handle_appraise_intake( $request ) {
		$params = $request->get_json_params();
		$batch_id = isset( $params['batchId'] ) ? (int) $params['batchId'] : 0;

		if ( ! $batch_id ) {
			return new WP_REST_Response( array( 'success' => false, 'error' => 'Missing batchId.' ), 400 );
		}

		$result = Card_Vault_Community::appraise_intake_batch( $batch_id, $params );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $result->get_error_message(),
			), $result->get_error_data()['status'] ?? 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => array( 'batchId' => $batch_id, 'appraised' => true ),
		), 200 );
	}

	/**
	 * Handle POST /intake/accept.
	 */
	public function handle_accept_intake( $request ) {
		$params = $request->get_json_params();
		$batch_id = isset( $params['batchId'] ) ? (int) $params['batchId'] : 0;

		if ( ! $batch_id ) {
			return new WP_REST_Response( array( 'success' => false, 'error' => 'Missing batchId.' ), 400 );
		}

		$result = Card_Vault_Community::accept_intake_batch( $batch_id );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $result->get_error_message(),
			), $result->get_error_data()['status'] ?? 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $result,
		), 200 );
	}

	/**
	 * Handle GET /showcase/:slug.
	 */
	public function handle_get_showcase( $request ) {
		$slug = rawurldecode( (string) $request->get_param( 'slug' ) );
		if ( empty( $slug ) ) {
			return new WP_REST_Response( array( 'success' => false, 'error' => 'Showcase slug required.' ), 400 );
		}

		$data = Card_Vault_Community::get_public_showcase( $slug );
		if ( is_wp_error( $data ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $data->get_error_message(),
			), $data->get_error_data()['status'] ?? 404 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $data,
			'meta'    => array(
				'timestamp' => time(),
			),
		), 200 );
	}

	/**
	 * Handle POST /showcase/:slug/bid.
	 * Public write endpoint: validates route/body shape here; Card_Vault_Community::submit_show_bid
	 * enforces per-IP+target rate limiting and offer field validation.
	 */
	public function handle_submit_show_bid( $request ) {
		$slug   = sanitize_title( rawurldecode( (string) $request->get_param( 'slug' ) ) );
		$params = $request->get_json_params();

		if ( '' === $slug ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'Showcase slug is required.',
			), 400 );
		}

		if ( ! is_array( $params ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'Invalid bid payload.',
			), 400 );
		}

		$params['showcaseSlug'] = $slug;

		$result = Card_Vault_Community::submit_show_bid( $params );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $result->get_error_message(),
			), $result->get_error_data()['status'] ?? 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $result,
		), 201 );
	}

	/**
	 * Handle GET /collector/bids.
	 */
	public function handle_get_collector_bids( $request ) {
		$user_id = get_current_user_id();
		$bids = Card_Vault_Community::get_bids_for_collector( $user_id );

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $bids,
			'meta'    => array(
				'timestamp' => time(),
				'count'     => count( $bids ),
			),
		), 200 );
	}

	/**
	 * Handle POST /collector/bids/:id/action.
	 */
	public function handle_action_collector_bid( $request ) {
		$user_id = get_current_user_id();
		$bid_id = (int) $request->get_param( 'id' );
		$params = $request->get_json_params();
		$action = $params['action'] ?? '';
		$counter_amount = isset( $params['counterAmount'] ) ? (float) $params['counterAmount'] : null;

		$result = Card_Vault_Community::action_show_bid( $bid_id, $user_id, $action, $counter_amount );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $result->get_error_message(),
			), $result->get_error_data()['status'] ?? 400 );
		}

		if ( false === $result ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'Bid update failed.',
			), 500 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => array( 'bidId' => $bid_id, 'action' => $action ),
		), 200 );
	}

	/**
	 * Handle GET /settings/community.
	 */
	public function handle_get_community_settings( $request ) {
		$settings = Card_Vault_Community::get_settings();

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $settings,
		), 200 );
	}

	/**
	 * Handle POST /settings/community.
	 */
	public function handle_update_community_settings( $request ) {
		$params = $request->get_json_params();
		$updated = Card_Vault_Community::update_settings( $params );

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $updated,
		), 200 );
	}

	/**
	 * Read normalized Trade Desk buyout rates, WooCommerce auto-sync toggle, and default split rate.
	 *
	 * @return array{cashBuyoutRate:int,tradeBuyoutRate:int,autoDelistSync:bool,defaultSplitRate:float}
	 */
	private static function read_trade_settings(): array {
		$raw_cash  = get_option( 'xophz_compass_card_vault_cash_buyout_pct', 70 );
		$raw_trade = get_option( 'xophz_compass_card_vault_trade_buyout_pct', 80 );

		$cash_rate  = is_numeric( $raw_cash ) ? max( 10, min( 100, (int) round( (float) $raw_cash ) ) ) : 70;
		$trade_rate = is_numeric( $raw_trade ) ? max( 10, min( 100, (int) round( (float) $raw_trade ) ) ) : 80;

		$auto_delist_sync = class_exists( 'Card_Vault_WC_Sync' )
			? Card_Vault_WC_Sync::is_auto_sync_enabled()
			: ! empty( get_option( 'xophz_compass_card_vault_auto_sync_wc', '1' ) );

		$default_split_rate = class_exists( 'Card_Vault_Consignments' )
			? Card_Vault_Consignments::get_default_split_rate()
			: 85.0;

		return array(
			'cashBuyoutRate'   => $cash_rate,
			'tradeBuyoutRate'  => $trade_rate,
			'autoDelistSync'   => (bool) $auto_delist_sync,
			'defaultSplitRate' => (float) $default_split_rate,
		);
	}

	/**
	 * Handle GET /settings/trade.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_get_trade_settings( $request ) {
		$settings = self::read_trade_settings();

		return new WP_REST_Response( array(
			'success'          => true,
			'cashBuyoutRate'   => $settings['cashBuyoutRate'],
			'tradeBuyoutRate'  => $settings['tradeBuyoutRate'],
			'autoDelistSync'   => $settings['autoDelistSync'],
			'defaultSplitRate' => $settings['defaultSplitRate'],
			'data'             => $settings,
		), 200 );
	}

	/**
	 * Handle POST /settings/trade (dealer only).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_update_trade_settings( $request ) {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'Trade settings payload must be a JSON object.',
			), 400 );
		}

		if ( array_key_exists( 'cashBuyoutRate', $params ) ) {
			if ( ! is_numeric( $params['cashBuyoutRate'] ) ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => 'cashBuyoutRate must be a number between 10 and 100.',
				), 400 );
			}
			$cash = max( 10, min( 100, (int) round( (float) $params['cashBuyoutRate'] ) ) );
			update_option( 'xophz_compass_card_vault_cash_buyout_pct', $cash );
		}

		if ( array_key_exists( 'tradeBuyoutRate', $params ) ) {
			if ( ! is_numeric( $params['tradeBuyoutRate'] ) ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => 'tradeBuyoutRate must be a number between 10 and 100.',
				), 400 );
			}
			$trade = max( 10, min( 100, (int) round( (float) $params['tradeBuyoutRate'] ) ) );
			update_option( 'xophz_compass_card_vault_trade_buyout_pct', $trade );
		}

		if ( array_key_exists( 'autoDelistSync', $params ) ) {
			$enabled = filter_var( $params['autoDelistSync'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			if ( null === $enabled ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => 'autoDelistSync must be a boolean.',
				), 400 );
			}
			update_option( 'xophz_compass_card_vault_auto_sync_wc', $enabled ? '1' : '0' );
		}

		if ( array_key_exists( 'defaultSplitRate', $params ) ) {
			if ( ! is_numeric( $params['defaultSplitRate'] ) ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => 'defaultSplitRate must be a number between 0 and 100.',
				), 400 );
			}
			$split_opt = class_exists( 'Card_Vault_Consignments' )
				? Card_Vault_Consignments::DEFAULT_SPLIT_RATE_OPTION
				: 'xophz_compass_card_vault_default_split_rate';
			$split     = round( max( 0.0, min( 100.0, (float) $params['defaultSplitRate'] ) ), 2 );
			update_option( $split_opt, $split );
		}

		$settings = self::read_trade_settings();

		return new WP_REST_Response( array(
			'success'          => true,
			'cashBuyoutRate'   => $settings['cashBuyoutRate'],
			'tradeBuyoutRate'  => $settings['tradeBuyoutRate'],
			'autoDelistSync'   => $settings['autoDelistSync'],
			'defaultSplitRate' => $settings['defaultSplitRate'],
			'data'             => $settings,
		), 200 );
	}

	/**
	 * Handle GET /pos/config.
	 */
	public function handle_get_pos_config( $request ) {
		$is_configured   = Card_Vault_Stripe::is_stripe_configured();
		$publishable_key = Card_Vault_Stripe::get_publishable_key();
		$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => array(
				'isStripeConfigured' => $is_configured,
				'publishableKey'     => $publishable_key,
				'currencySymbol'     => $currency_symbol,
				'siteName'           => get_bloginfo( 'name' ),
			),
			'meta'    => array(
				'timestamp' => time(),
				'version'   => defined( 'XOPHZ_COMPASS_CARD_VAULT_VERSION' ) ? XOPHZ_COMPASS_CARD_VAULT_VERSION : '1.0.0',
			),
		), 200 );
	}

	/**
	 * Handle POST /pos/checkout (dealer only). Catalog lines are priced from WooCommerce;
	 * see Card_Vault_Stripe::create_pos_checkout for what the client may set.
	 */
	public function handle_pos_checkout( $request ) {
		$params = $request->get_json_params();
		if ( empty( $params ) || ! is_array( $params ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'Missing checkout payload.',
			), 400 );
		}

		$result = Card_Vault_Stripe::create_pos_checkout( $params, (bool) $this->check_dealer_permission() );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $result->get_error_message(),
			), $result->get_error_data()['status'] ?? 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $result,
			'meta'    => array(
				'timestamp' => time(),
				'version'   => defined( 'XOPHZ_COMPASS_CARD_VAULT_VERSION' ) ? XOPHZ_COMPASS_CARD_VAULT_VERSION : '1.0.0',
			),
		), 201 );
	}

	/**
	 * Handle POST /pos/verify-payment. Returns 409 when the session is not bound to the order.
	 */
	public function handle_pos_verify_payment( $request ) {
		$params     = $request->get_json_params();
		$order_id   = isset( $params['orderId'] ) ? intval( $params['orderId'] ) : 0;
		$session_id = isset( $params['sessionId'] ) ? sanitize_text_field( $params['sessionId'] ) : '';

		if ( ! $order_id || empty( $session_id ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'orderId and sessionId are required.',
			), 400 );
		}

		$result = Card_Vault_Stripe::verify_payment( $order_id, $session_id );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $result->get_error_message(),
			), $result->get_error_data()['status'] ?? 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $result,
			'meta'    => array(
				'timestamp' => time(),
			),
		), 200 );
	}

	/**
	 * Handle GET /products.
	 */
	public function handle_get_products( $request ) {
		$args = array(
			'page'     => $request->get_param( 'page' ) ?: 1,
			'limit'    => $request->get_param( 'limit' ) ?: 24,
			'search'   => $request->get_param( 'search' ) ?: '',
			'category' => $request->get_param( 'category' ) ?: '',
			'status'   => $request->get_param( 'status' ) ?: '',
		);

		$data = Card_Vault_Products::get_products( $args );

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $data['products'],
			'total'   => $data['total'],
			'meta'    => array(
				'timestamp' => time(),
				'version'   => defined( 'XOPHZ_COMPASS_CARD_VAULT_VERSION' ) ? XOPHZ_COMPASS_CARD_VAULT_VERSION : '1.0.0',
			),
		), 200 );
	}

	/**
	 * Handle POST /products.
	 */
	public function handle_save_product( $request ) {
		$params = $request->get_json_params();
		if ( empty( $params ) || ! is_array( $params ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'Product data payload required.',
			), 400 );
		}

		$result = Card_Vault_Products::save_product( $params );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $result->get_error_message(),
			), $result->get_error_data()['status'] ?? 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $result,
			'meta'    => array(
				'timestamp' => time(),
			),
		), 200 );
	}

	/**
	 * Handle POST /products/stock.
	 */
	public function handle_update_product_stock( $request ) {
		$params     = $request->get_json_params();
		$product_id = isset( $params['productId'] ) ? intval( $params['productId'] ) : 0;
		$quantity   = isset( $params['quantity'] ) ? intval( $params['quantity'] ) : 0;
		$action     = isset( $params['action'] ) ? sanitize_text_field( $params['action'] ) : 'set';

		if ( ! $product_id ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'productId is required.',
			), 400 );
		}

		$result = Card_Vault_Products::update_product_stock( $product_id, $quantity, $action );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $result->get_error_message(),
			), $result->get_error_data()['status'] ?? 400 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $result,
			'meta'    => array(
				'timestamp' => time(),
			),
		), 200 );
	}

	/**
	 * Handle POST /products/lookup-barcode.
	 */
	public function handle_lookup_barcode( $request ) {
		$params  = $request->get_json_params();
		$barcode = isset( $params['barcode'] ) ? sanitize_text_field( $params['barcode'] ) : '';

		if ( empty( $barcode ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'Barcode is required.',
			), 400 );
		}

		$result = Card_Vault_Products::lookup_barcode( $barcode );
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $result->get_error_message(),
			), $result->get_error_data()['status'] ?? 404 );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => $result,
			'meta'    => array(
				'timestamp' => time(),
			),
		), 200 );
	}

	/**
	 * Handle Card Vault license checkout session generation via Bazaar Checkout Service.
	 * Public route: rate-limited per IP and strictly validated against known tiers and billing cycles.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_license_checkout( $request ) {
		$rate_limited = $this->guard_public_rate_limit( 'cv_lic_chk_', 20, HOUR_IN_SECONDS, 'card_vault_license_checkout' );
		if ( $rate_limited ) {
			return $rate_limited;
		}

		$params = $request->get_json_params();
		if ( null === $params ) {
			$params = array();
		}
		if ( ! is_array( $params ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'Invalid checkout payload.',
			), 400 );
		}

		$allowed_tiers    = array( 'single', 'team', 'node', 'turnkey' );
		$allowed_billings = array( 'annual', 'lifetime' );

		$raw_tier    = isset( $params['tier'] ) && is_scalar( $params['tier'] ) ? sanitize_key( (string) $params['tier'] ) : 'single';
		$raw_billing = isset( $params['billing'] ) && is_scalar( $params['billing'] )
			? sanitize_key( (string) $params['billing'] )
			: ( isset( $params['billing_cycle'] ) && is_scalar( $params['billing_cycle'] ) ? sanitize_key( (string) $params['billing_cycle'] ) : 'annual' );

		$tier    = '' !== $raw_tier ? $raw_tier : 'single';
		$billing = '' !== $raw_billing ? $raw_billing : 'annual';

		if ( ! in_array( $tier, $allowed_tiers, true ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'Unsupported license tier.',
				'code'    => 'invalid_tier',
			), 400 );
		}

		if ( ! in_array( $billing, $allowed_billings, true ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => 'Unsupported billing cycle.',
				'code'    => 'invalid_billing',
			), 400 );
		}

		$return_url = '';
		if ( ! empty( $params['return_url'] ) ) {
			if ( ! is_string( $params['return_url'] ) ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => 'Invalid return_url.',
				), 400 );
			}
			$candidate_url = esc_url_raw( $params['return_url'], array( 'http', 'https' ) );
			if ( '' === $candidate_url || ! preg_match( '#^https?://#i', $candidate_url ) ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => 'return_url must be a valid http or https URL.',
				), 400 );
			}
			$return_url = $candidate_url;
		}

		$referral_code = '';
		if ( ! empty( $params['referral_code'] ) ) {
			if ( ! is_scalar( $params['referral_code'] ) ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => 'Invalid referral_code.',
				), 400 );
			}
			$referral_code = sanitize_text_field( (string) $params['referral_code'] );
			if ( strlen( $referral_code ) > 64 ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => 'referral_code exceeds maximum length.',
				), 400 );
			}
		}

		$customer_email = '';
		if ( ! empty( $params['customer_email'] ) ) {
			if ( ! is_string( $params['customer_email'] ) || ! is_email( $params['customer_email'] ) ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => 'Invalid customer_email.',
				), 400 );
			}
			$customer_email = strtolower( trim( sanitize_email( $params['customer_email'] ) ) );
		}

		// This route is public: a client-supplied trial_days is ignored; trial length comes from the tier only.
		// A return_url containing 'localhost' would switch Bazaar to test mode, so it is not forwarded.
		if ( '' !== $return_url && false !== stripos( $return_url, 'localhost' ) ) {
			$return_url = '';
		}

		$trial_days = 0;
		if ( $billing === 'annual' ) {
			if ( $tier === 'single' ) {
				$trial_days = 3;
			} elseif ( $tier === 'team' ) {
				$trial_days = 7;
			}
		}

		$referrer_id = 0;
		if ( ! empty( $referral_code ) ) {
			$ref_user = get_user_by( 'login', $referral_code );
			if ( ! $ref_user && is_numeric( $referral_code ) ) {
				$ref_user = get_user_by( 'id', (int) $referral_code );
			}
			if ( ! $ref_user ) {
				$ref_user = get_user_by( 'slug', sanitize_title( $referral_code ) );
			}
			$ref_email     = $ref_user && ! empty( $ref_user->user_email ) ? strtolower( trim( (string) $ref_user->user_email ) ) : '';
			$is_same_email = '' !== $customer_email && '' !== $ref_email && $customer_email === $ref_email;
			// Ignore a referral code that belongs to the logged-in buyer or matching customer email (self-referral).
			if ( $ref_user && (int) $ref_user->ID !== (int) get_current_user_id() && ! $is_same_email ) {
				$referrer_id = (int) $ref_user->ID;
			} elseif ( $ref_user ) {
				// Drop the code itself too: a later commission step matches on referral_code, not referrer_id.
				$referral_code = '';
			}
		}

		$commission_rate = 20.0;
		if ( $referrer_id > 0 ) {
			$user_rate = get_user_meta( $referrer_id, 'cv_commission_rate', true );
			if ( is_numeric( $user_rate ) && (float) $user_rate > 0 ) {
				$commission_rate = (float) $user_rate;
			}
		}

		$target_slug  = "card-vault/{$tier}-{$billing}";
		$query_params = array(
			'billing'         => $billing,
			'return_url'      => $return_url,
			'trial_days'      => $trial_days,
			'referral_code'   => $referral_code,
			'referrer_id'     => $referrer_id,
			'commission_rate' => $commission_rate,
		);
		if ( '' !== $customer_email ) {
			$query_params['customer_email'] = $customer_email;
		}

		if ( class_exists( 'Xophz_Bazaar_Checkout_Service' ) ) {
			$result = Xophz_Bazaar_Checkout_Service::process_buy_request( array( 'card-vault', "{$tier}-{$billing}" ), $query_params, 'POST' );
			if ( is_wp_error( $result ) ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => $result->get_error_message(),
				), $result->get_error_data()['status'] ?? 400 );
			}

			return new WP_REST_Response( array(
				'success' => true,
				'url'     => $result['url'] ?? ( $result['checkout_url'] ?? '' ),
				'data'    => $result,
			), 200 );
		}

		$fallback_url = home_url( "/buy/{$target_slug}" );
		if ( $trial_days > 0 ) {
			$fallback_url = add_query_arg( 'trial_days', $trial_days, $fallback_url );
		}
		if ( ! empty( $return_url ) ) {
			$fallback_url = add_query_arg( 'return_url', rawurlencode( $return_url ), $fallback_url );
		}
		if ( ! empty( $referral_code ) ) {
			$fallback_url = add_query_arg( 'ref', urlencode( $referral_code ), $fallback_url );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'url'     => $fallback_url,
			'data'    => array(
				'url'          => $fallback_url,
				'checkout_url' => $fallback_url,
			),
		), 200 );
	}

	/**
	 * Retrieve current user's referral summary and link.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_referral_summary( $request ) {
		$user    = wp_get_current_user();
		$user_id = ( $user && $user->ID ) ? (int) $user->ID : 0;

		$custom_slug = get_option( 'xophz_compass_card_vault_custom_slug', 'card-vault' );
		$app_url     = home_url( '/' . $custom_slug );

		if ( ! $user_id ) {
			return new WP_REST_Response( array(
				'success' => true,
				'data'    => array(
					'referralCode'        => '',
					'referralUrl'         => $app_url,
					'conversionsCount'    => 0,
					'netCommissionEarned' => 0.00,
					'commissionRate'      => 20.0,
				),
			), 200 );
		}

		$referral_code = $user->user_login;
		$referral_url  = add_query_arg( array(
			'showcase' => $user->user_login,
			'ref'      => $user->user_login,
		), $app_url );

		$commission_rate = (float) get_user_meta( $user_id, 'cv_commission_rate', true ) ?: 20.0;
		$conversions     = (int) get_user_meta( $user_id, 'cv_referral_conversions_count', true ) ?: 0;
		$net_earned      = (float) get_user_meta( $user_id, 'cv_referral_net_earned', true ) ?: 0.00;

		// Check Bazaar ad-hoc ledger for attributed sessions matching this user
		$ledger = get_option( '_xophz_bazaar_adhoc_ledger', array() );
		if ( is_array( $ledger ) && ! empty( $ledger ) ) {
			$ledger_conversions = 0;
			$ledger_earned      = 0.00;
			$user_email         = ! empty( $user->user_email ) ? strtolower( trim( (string) $user->user_email ) ) : '';
			foreach ( $ledger as $entry ) {
				// Only confirmed-paid sessions count; 'initiated' and 'mock_*' entries are unpaid.
				$entry_status = isset( $entry['status'] ) ? strtolower( (string) $entry['status'] ) : '';
				if ( ! in_array( $entry_status, array( 'paid', 'completed', 'complete', 'succeeded' ), true ) ) {
					continue;
				}
				$meta           = is_array( $entry['metadata'] ?? null ) ? $entry['metadata'] : array();
				$entry_ref_id   = isset( $meta['referrer_id'] ) ? (int) $meta['referrer_id'] : 0;
				$entry_ref_code = isset( $meta['referral_code'] ) ? (string) $meta['referral_code'] : '';

				// Re-check paying customer metadata to prevent self-referral credit (#6690).
				$buyer_id    = isset( $entry['user_id'] ) ? (int) $entry['user_id']
					: ( isset( $meta['buyer_user_id'] ) ? (int) $meta['buyer_user_id']
					: ( isset( $meta['user_id'] ) ? (int) $meta['user_id'] : 0 ) );
				$buyer_raw   = $entry['customer_email'] ?? ( $entry['buyer_email'] ?? ( $meta['customer_email'] ?? ( $meta['buyer_email'] ?? '' ) ) );
				$buyer_email = is_string( $buyer_raw ) ? strtolower( trim( $buyer_raw ) ) : '';
				$is_self_ref = ( $buyer_id > 0 && $buyer_id === $user_id )
					|| ( '' !== $user_email && '' !== $buyer_email && $buyer_email === $user_email );
				if ( $is_self_ref ) {
					continue;
				}

				if ( $entry_ref_id === $user_id || ( ! empty( $entry_ref_code ) && strtolower( $entry_ref_code ) === strtolower( $referral_code ) ) ) {
					$ledger_conversions++;
					$paid_amount = isset( $entry['amount'] ) ? (float) $entry['amount'] : 0.0;
					$rate        = isset( $meta['commission_rate'] ) ? (float) $meta['commission_rate'] : $commission_rate;
					$ledger_earned += round( $paid_amount * ( $rate / 100.0 ), 2 );
				}
			}
			if ( $ledger_conversions > $conversions ) {
				$conversions = $ledger_conversions;
			}
			if ( $ledger_earned > $net_earned ) {
				$net_earned = $ledger_earned;
			}
		}

		return new WP_REST_Response( array(
			'success' => true,
			'data'    => array(
				'referralCode'        => $referral_code,
				'referralUrl'         => $referral_url,
				'conversionsCount'    => $conversions,
				'netCommissionEarned' => $net_earned,
				'commissionRate'      => $commission_rate,
			),
		), 200 );
	}

	/**
	 * Bypass cookie check errors for authentication routes.
	 *
	 * When unauthenticated users or users with expired nonces attempt to access
	 * /auth/login or /auth/me, WordPress core's rest_cookie_check_errors returns
	 * a 403 rest_cookie_invalid_nonce ("Cookie check failed") WP_Error.
	 * Clearing the error allows /auth/login to verify credentials via username/password
	 * and allows /auth/me to return a guest session with a fresh nonce.
	 *
	 * @param WP_Error|null|bool $error Error from prior authentication filters.
	 * @return WP_Error|null|bool
	 */
	public function bypass_cookie_check_for_auth( $error ) {
		$rest_route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		if ( empty( $rest_route ) && isset( $_GET['rest_route'] ) ) {
			$rest_route = (string) $_GET['rest_route'];
		}
		if ( empty( $rest_route ) && isset( $_SERVER['REQUEST_URI'] ) ) {
			$rest_route = (string) $_SERVER['REQUEST_URI'];
		}

		// Reduce to the exact route: drop the query string and everything before the namespace.
		$rest_route = (string) strtok( $rest_route, '?' );
		$ns_pos     = strpos( $rest_route, '/' . self::NAMESPACE . '/' );
		$route      = false === $ns_pos ? '' : untrailingslashit( substr( $rest_route, $ns_pos ) );

		$auth_routes = array(
			'/' . self::NAMESPACE . '/auth/login',
			'/' . self::NAMESPACE . '/auth/register',
			'/' . self::NAMESPACE . '/auth/me',
		);

		if ( in_array( $route, $auth_routes, true ) && is_wp_error( $error ) && 'rest_cookie_invalid_nonce' === $error->get_error_code() ) {
			// A bad nonce must never keep the cookie user: core leaves that user set, so a
			// forged cross-origin request would otherwise run as them. Answer as a guest.
			// Any other error (for example a block from a security plugin) is returned unchanged.
			wp_set_current_user( 0 );
			return null;
		}

		return $error;
	}

	/**
	 * Retrieves the Turnstile configuration from the Cloudflare Turnstile connectors (Settings > Connectors).
	 * The secret stays server-side; callers hand only the site key to the browser.
	 *
	 * @return array|null Associative array with sitekey and secret, or null if Turnstile is not configured.
	 */
	public static function get_turnstile_config(): ?array {
		$sitekey = Card_Vault_Connectors::get_key( Card_Vault_Connectors::TURNSTILE_SITE_KEY );
		$secret  = Card_Vault_Connectors::get_key( Card_Vault_Connectors::TURNSTILE_SECRET_KEY );
		if ( '' === $sitekey || '' === $secret ) {
			return null;
		}

		return array(
			'sitekey' => $sitekey,
			'secret'  => $secret,
		);
	}

	/**
	 * Validates a Turnstile response token against Cloudflare Turnstile verification API.
	 *
	 * @param string $token     Turnstile response token.
	 * @param string $secret    Turnstile secret key.
	 * @param string $remote_ip Optional remote IP address.
	 * @return bool True if token verification succeeded.
	 */
	public static function verify_turnstile_token( string $token, string $secret, string $remote_ip = '' ): bool {
		if ( empty( $token ) || empty( $secret ) ) {
			return false;
		}

		$response = wp_remote_post( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
			'timeout' => 10,
			'body'    => array(
				'secret'   => $secret,
				'response' => $token,
				'remoteip' => ! empty( $remote_ip ) ? $remote_ip : ( $_SERVER['REMOTE_ADDR'] ?? '' ),
			),
		) );

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		return ! empty( $body['success'] );
	}

	/**
	 * Handle POST /auth/login.
	 * Authenticates user credentials directly via WordPress.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_auth_login( $request ) {
		$params   = $request->get_json_params();
		$username = isset( $params['username'] ) ? trim( (string) $params['username'] ) : '';
		$password = isset( $params['password'] ) ? (string) $params['password'] : '';
		$remember = ! empty( $params['remember'] );

		// Validate Turnstile captcha if active on the site
		$turnstile_config = self::get_turnstile_config();
		if ( $turnstile_config && ! empty( $turnstile_config['secret'] ) ) {
			$turnstile_raw   = $params['turnstileToken'] ?? $params['cf-turnstile-response'] ?? $params['wpdef-turnstile-response'] ?? '';
			$turnstile_token = is_string( $turnstile_raw ) ? $turnstile_raw : '';
			if ( empty( $turnstile_token ) || ! self::verify_turnstile_token( $turnstile_token, $turnstile_config['secret'] ) ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => __( 'Turnstile verification failed. Please complete the captcha.', 'xophz-compass-card-vault' ),
				), 403 );
			}
		}

		if ( empty( $username ) || empty( $password ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => __( 'Username/email and password are required.', 'xophz-compass-card-vault' ),
			), 400 );
		}

		// Ensure centralized Compass Auth API is loaded
		if ( ! class_exists( 'Xophz_Compass_Auth_API' ) ) {
			$compass_auth = dirname( dirname( __DIR__ ) ) . '/xophz-compass/includes/class-xophz-compass-auth-api.php';
			if ( file_exists( $compass_auth ) ) {
				require_once $compass_auth;
			}
		}

		if ( class_exists( 'Xophz_Compass_Auth_API' ) ) {
			$auth_result = Xophz_Compass_Auth_API::authenticate_credentials( $username, $password );
			if ( is_wp_error( $auth_result ) ) {
				$error_data = $auth_result->get_error_data();
				$status     = is_array( $error_data ) && isset( $error_data['status'] ) ? (int) $error_data['status'] : 401;

				return new WP_REST_Response( array(
					'success' => false,
					'error'   => wp_strip_all_tags( $auth_result->get_error_message() ),
					'code'    => $auth_result->get_error_code(),
				), $status );
			}

			$session = Xophz_Compass_Auth_API::establish_session( $auth_result, $remember );
			$user    = $session['user'];
			$nonce   = $session['nonce'];
		} else {
			// Standalone fallback: resolve by email, login, or slug
			$user = is_email( $username ) ? get_user_by( 'email', $username ) : get_user_by( 'login', $username );
			if ( ! $user && ! is_email( $username ) ) {
				$user = get_user_by( 'email', $username );
			}
			if ( ! $user ) {
				$user = get_user_by( 'slug', sanitize_title( $username ) );
			}
			if ( ! $user ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => sprintf( __( 'User "%s" not found. Please check your username or email.', 'xophz-compass-card-vault' ), esc_html( $username ) ),
				), 401 );
			}

			$password_candidates = array( $password, stripslashes( $password ), htmlspecialchars_decode( $password, ENT_QUOTES ) );
			$password_matched    = false;
			foreach ( array_unique( $password_candidates ) as $cand ) {
				if ( wp_check_password( $cand, $user->user_pass, $user->ID ) ) {
					$password_matched = true;
					break;
				}
			}

			if ( ! $password_matched ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => __( 'Incorrect password. Please verify your credentials and try again.', 'xophz-compass-card-vault' ),
				), 401 );
			}

			wp_set_current_user( $user->ID, $user->user_login );
			wp_set_auth_cookie( $user->ID, $remember, is_ssl() );
			do_action( 'wp_login', $user->user_login, $user );
			$nonce = wp_create_nonce( 'wp_rest' );
		}

		// Determine user role and linked consignor
		$user_id   = $user->ID;
		$roles     = (array) $user->roles;
		$is_dealer = user_can( $user, 'manage_options' ) || user_can( $user, 'manage_card_vault' ) || in_array( 'shop_manager', $roles, true );
		$consignor = class_exists( 'Card_Vault_Consignments' ) ? Card_Vault_Consignments::get_consignor_by_user_id( $user_id ) : null;

		$role = 'collector';
		if ( $is_dealer ) {
			$role = 'dealer';
		} elseif ( in_array( 'card_vault_consignor', $roles, true ) ) {
			$role = 'consignor';
		}

		return new WP_REST_Response( array(
			'success' => true,
			'nonce'   => $nonce,
			'user'    => array(
				'id'          => $user_id,
				'userLogin'   => $user->user_login,
				'displayName' => ! empty( $user->display_name ) ? $user->display_name : $user->user_login,
				'email'       => $user->user_email,
				'role'        => $role,
				'consignorId' => $consignor ? $consignor['consignor_id'] : null,
			),
		), 200 );
	}

	/**
	 * Handle POST /auth/register.
	 * Registers a new WordPress user directly and creates an authenticated session.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_auth_register( $request ) {
		// Core "Anyone can register" (users_can_register) is the switch the admin controls,
		// including through the Card Vault community setting. Closed means no new accounts.
		if ( ! get_option( 'users_can_register' ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => __( 'Registration is currently closed.', 'xophz-compass-card-vault' ),
			), 403 );
		}

		$params   = $request->get_json_params();
		$username = isset( $params['username'] ) ? trim( (string) $params['username'] ) : '';
		$email    = isset( $params['email'] ) ? trim( (string) $params['email'] ) : '';
		$password = isset( $params['password'] ) ? (string) $params['password'] : '';
		$display  = isset( $params['displayName'] ) ? sanitize_text_field( (string) $params['displayName'] ) : '';

		// Validate Turnstile captcha if active on the site
		$turnstile_config = self::get_turnstile_config();
		if ( $turnstile_config && ! empty( $turnstile_config['secret'] ) ) {
			$turnstile_raw   = $params['turnstileToken'] ?? $params['cf-turnstile-response'] ?? $params['wpdef-turnstile-response'] ?? '';
			$turnstile_token = is_string( $turnstile_raw ) ? $turnstile_raw : '';
			if ( empty( $turnstile_token ) || ! self::verify_turnstile_token( $turnstile_token, $turnstile_config['secret'] ) ) {
				return new WP_REST_Response( array(
					'success' => false,
					'error'   => __( 'Turnstile verification failed. Please complete the captcha.', 'xophz-compass-card-vault' ),
				), 403 );
			}
		}

		if ( empty( $username ) || empty( $email ) || empty( $password ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => __( 'Username, email address, and password are required.', 'xophz-compass-card-vault' ),
			), 400 );
		}

		if ( ! is_email( $email ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => __( 'Please provide a valid email address.', 'xophz-compass-card-vault' ),
			), 400 );
		}

		if ( email_exists( $email ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => __( 'An account with that email address already exists. Please sign in.', 'xophz-compass-card-vault' ),
			), 400 );
		}

		$sanitized_user = sanitize_user( $username, true );
		if ( empty( $sanitized_user ) || ! validate_username( $username ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => __( 'Invalid username. Please use letters, numbers, and hyphens only.', 'xophz-compass-card-vault' ),
			), 400 );
		}

		if ( username_exists( $sanitized_user ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => __( 'That username is already taken. Please choose another.', 'xophz-compass-card-vault' ),
			), 400 );
		}

		if ( strlen( $password ) < 6 ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => __( 'Password must be at least 6 characters long.', 'xophz-compass-card-vault' ),
			), 400 );
		}

		$age_check = self::validate_registration_age( $request );
		if ( is_wp_error( $age_check ) ) {
			$err_data = $age_check->get_error_data();
			$status   = is_array( $err_data ) && isset( $err_data['status'] ) ? (int) $err_data['status'] : 400;
			return new WP_REST_Response( array(
				'success'           => false,
				'error'             => $age_check->get_error_message(),
				'code'              => $age_check->get_error_code(),
				'requires_age_gate' => is_array( $err_data ) && ! empty( $err_data['requires_age_gate'] ),
			), $status );
		}

		$user_id = wp_create_user( $sanitized_user, $password, $email );
		if ( is_wp_error( $user_id ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => $user_id->get_error_message(),
			), 400 );
		}

		if ( class_exists( 'Xophz_Compass_Age_Gate' ) ) {
			Xophz_Compass_Age_Gate::record_verification( (int) $user_id );
		} else {
			update_user_meta( $user_id, '_xophz_age_verified_at', gmdate( 'c' ) );
			update_user_meta( $user_id, '_xophz_age_verified_min', 13 );
		}

		$user = get_user_by( 'id', $user_id );
		if ( ! $user ) {
			return new WP_REST_Response( array(
				'success' => false,
				'error'   => __( 'Failed to retrieve newly registered user profile.', 'xophz-compass-card-vault' ),
			), 500 );
		}

		$display_name = ! empty( $display ) ? $display : $sanitized_user;
		wp_update_user( array(
			'ID'           => $user->ID,
			'display_name' => $display_name,
			'role'         => 'subscriber',
		) );

		if ( class_exists( 'Xophz_Compass_Auth_API' ) ) {
			$session = Xophz_Compass_Auth_API::establish_session( $user, true );
			$nonce   = $session['nonce'];
		} else {
			wp_set_current_user( $user->ID, $user->user_login );
			wp_set_auth_cookie( $user->ID, true, is_ssl() );
			do_action( 'wp_login', $user->user_login, $user );
			$nonce = wp_create_nonce( 'wp_rest' );
		}

		return new WP_REST_Response( array(
			'success' => true,
			'nonce'   => $nonce,
			'user'    => array(
				'id'          => $user->ID,
				'userLogin'   => $user->user_login,
				'displayName' => $display_name,
				'email'       => $user->user_email,
				'role'        => 'collector',
				'consignorId' => null,
			),
		), 200 );
	}

	/**
	 * Validate COPPA age-gate eligibility for public registration.
	 *
	 * @param WP_REST_Request $request
	 * @return true|WP_Error
	 */
	private static function validate_registration_age( WP_REST_Request $request ) {
		if ( class_exists( 'Xophz_Compass_Age_Gate' ) ) {
			return Xophz_Compass_Age_Gate::validate_request( $request );
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) || empty( $params ) ) {
			$params = $request->get_params();
		}

		$year  = isset( $params['birth_year'] ) ? (int) $params['birth_year'] : ( isset( $params['birthYear'] ) ? (int) $params['birthYear'] : 0 );
		$month = isset( $params['birth_month'] ) ? (int) $params['birth_month'] : ( isset( $params['birthMonth'] ) ? (int) $params['birthMonth'] : 0 );
		$now_y = (int) gmdate( 'Y' );
		$now_m = (int) gmdate( 'n' );
		$now_d = (int) gmdate( 'j' );

		if ( $year < 1900 || $year > $now_y || $month < 1 || $month > 12 ) {
			return new WP_Error( 'age_gate_required', 'Please enter your date of birth to continue.', array( 'status' => 400, 'requires_age_gate' => true ) );
		}

		$last_day = (int) gmdate( 't', gmmktime( 0, 0, 0, $month, 1, $year ) );
		$age      = $now_y - $year;
		if ( $now_m < $month || ( $now_m === $month && $now_d < $last_day ) ) {
			$age--;
		}

		if ( $age < 13 ) {
			return new WP_Error( 'age_gate_ineligible', 'We are unable to complete registration at this time.', array( 'status' => 403, 'ineligible' => true ) );
		}

		return true;
	}

	/**
	 * Handle POST /auth/logout.
	 * Terminates the active WordPress session.
	 *
	 * @return WP_REST_Response
	 */
	public function handle_auth_logout() {
		wp_logout();

		return new WP_REST_Response( array(
			'success' => true,
			'nonce'   => wp_create_nonce( 'wp_rest' ),
		), 200 );
	}

	/**
	 * Handle GET /auth/me.
	 * Retrieves current authenticated user state and fresh REST nonce.
	 *
	 * @return WP_REST_Response
	 */
	public function handle_auth_me() {
		$user_id   = get_current_user_id();
		$turnstile = self::get_turnstile_config();
		$turnstile_meta = array(
			'enabled' => ! empty( $turnstile['sitekey'] ),
			'sitekey' => $turnstile['sitekey'] ?? '',
		);

		if ( ! $user_id ) {
			return new WP_REST_Response( array(
				'success'    => true,
				'isLoggedIn' => false,
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'user'       => null,
				'turnstile'  => $turnstile_meta,
			), 200 );
		}

		$user      = wp_get_current_user();
		$roles     = (array) $user->roles;
		$is_dealer = user_can( $user, 'manage_options' ) || user_can( $user, 'manage_card_vault' ) || in_array( 'shop_manager', $roles, true );
		$consignor = class_exists( 'Card_Vault_Consignments' ) ? Card_Vault_Consignments::get_consignor_by_user_id( $user_id ) : null;

		$role = 'collector';
		if ( $is_dealer ) {
			$role = 'dealer';
		} elseif ( in_array( 'card_vault_consignor', $roles, true ) ) {
			$role = 'consignor';
		}

		return new WP_REST_Response( array(
			'success'    => true,
			'isLoggedIn' => true,
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'turnstile'  => $turnstile_meta,
			'user'       => array(
				'id'          => $user_id,
				'userLogin'   => $user->user_login,
				'displayName' => $user->display_name,
				'email'       => $user->user_email,
				'role'        => $role,
				'consignorId' => $consignor ? $consignor['consignor_id'] : null,
			),
		), 200 );
	}
}
