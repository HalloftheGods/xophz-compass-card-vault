<?php
/**
 * REST routes for offers: the buyer's private page and the owner's Bid Board.
 *
 * The private key travels in the request body, never in an address, so it stays out of server logs.
 *
 * @package    Xophz_Compass_Card_Vault
 * @subpackage Xophz_Compass_Card_Vault/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class Card_Vault_Offers_REST {

	/** Buyer page loads one address makes per 10 minutes. The page asks again when it comes back into view. */
	const MAX_VIEWS = 120;

	public static function register_routes( string $route_namespace ): void {
		register_rest_route( $route_namespace, '/showcase/(?P<slug>[^/]+)/bid', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'submit' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $route_namespace, '/offers/view', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'view' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $route_namespace, '/offers/answer', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'answer' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $route_namespace, '/collector/bids', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'list_offers' ),
			'permission_callback' => array( __CLASS__, 'check_signed_in' ),
		) );

		register_rest_route( $route_namespace, '/collector/bids/(?P<id>\d+)/action', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'answer_as_owner' ),
			'permission_callback' => array( __CLASS__, 'check_signed_in' ),
		) );

		register_rest_route( $route_namespace, '/collector/offer-emails', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_emails' ),
				'permission_callback' => array( __CLASS__, 'check_signed_in' ),
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'set_emails' ),
				'permission_callback' => array( __CLASS__, 'check_signed_in' ),
			),
		) );
	}

	public static function check_signed_in(): bool {
		return is_user_logged_in();
	}

	private static function respond( $result, int $status = 200 ): WP_REST_Response {
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response( array(
				'success' => false,
				'code'    => $result->get_error_code(),
				'error'   => $result->get_error_message(),
			), $result->get_error_data()['status'] ?? 400 );
		}
		return new WP_REST_Response( array( 'success' => true, 'data' => $result ), $status );
	}

	/** Request body, with anything that is not text or a list read as missing. */
	private static function text( array $body, string $field ): string {
		return isset( $body[ $field ] ) && is_scalar( $body[ $field ] ) ? (string) $body[ $field ] : '';
	}

	private static function body( $request ): array {
		$body = $request->get_json_params();
		return is_array( $body ) ? $body : array();
	}

	private static function revision( array $body ): ?int {
		return isset( $body['revision'] ) && is_numeric( $body['revision'] ) ? (int) $body['revision'] : null;
	}

	public static function submit( $request ): WP_REST_Response {
		$body = self::body( $request );
		foreach ( $body as $field => $value ) {
			$is_list = in_array( $field, array( 'targetItemIds', 'tradeCardIds' ), true );
			if ( ! $is_list && ! is_scalar( $value ) ) {
				unset( $body[ $field ] );
			}
		}
		$body['showcaseSlug'] = rawurldecode( (string) $request->get_param( 'slug' ) );
		return self::respond( Card_Vault_Offers::submit( $body ), 201 );
	}

	public static function view( $request ): WP_REST_Response {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$limit   = 'cv_offer_view_' . md5( $address );
		$views   = (int) get_transient( $limit );
		if ( $views >= self::MAX_VIEWS ) {
			return self::respond( new WP_Error( 'view_rate_limited', __( 'Too many requests. Please try again in a few minutes.', 'xophz-compass-card-vault' ), array( 'status' => 429 ) ) );
		}
		set_transient( $limit, $views + 1, 10 * MINUTE_IN_SECONDS );
		$body = self::body( $request );
		return self::respond( Card_Vault_Offers::view_as_buyer( self::text( $body, 'code' ), self::text( $body, 'key' ) ) );
	}

	public static function answer( $request ): WP_REST_Response {
		$body     = self::body( $request );
		$revision = self::revision( $body ) ?? 0;
		return self::respond( Card_Vault_Offers::answer_as_buyer( self::text( $body, 'code' ), self::text( $body, 'key' ), self::text( $body, 'action' ), $body['amount'] ?? null, $revision ) );
	}

	public static function list_offers(): WP_REST_Response {
		return self::respond( Card_Vault_Offers::list_for_owner( get_current_user_id() ) );
	}

	public static function answer_as_owner( $request ): WP_REST_Response {
		$body = self::body( $request );
		return self::respond( Card_Vault_Offers::answer_as_owner( (int) $request->get_param( 'id' ), get_current_user_id(), self::text( $body, 'action' ), $body['counterAmount'] ?? null, self::revision( $body ) ) );
	}

	public static function get_emails(): WP_REST_Response {
		return self::respond( array( 'isOn' => Card_Vault_Offer_Mail::is_on_for( get_current_user_id() ) ) );
	}

	public static function set_emails( $request ): WP_REST_Response {
		Card_Vault_Offer_Mail::set_for( get_current_user_id(), ! empty( self::body( $request )['isOn'] ) );
		return self::get_emails();
	}
}
