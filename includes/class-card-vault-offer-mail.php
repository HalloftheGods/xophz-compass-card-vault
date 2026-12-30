<?php
/**
 * Emails about offers on a shared showcase.
 *
 * The owner hears about a new offer, a buyer's counter and a buyer's acceptance, unless they
 * turned it off. The buyer hears about the owner's answers when they left an email address.
 * A failed or limited email never changes the offer.
 *
 * @package    Xophz_Compass_Card_Vault
 * @subpackage Xophz_Compass_Card_Vault/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class Card_Vault_Offer_Mail {

	/** User meta. Only 'off' stops the owner's emails, so they are on by default. */
	const OWNER_EMAILS_META_KEY = 'cv_offer_emails';

	/** Emails one address gets per hour. */
	const MAX_PER_HOUR = 20;

	const OWNER_HEARS_ABOUT = array( 'offered', 'countered', 'accepted' );

	public static function is_on_for( int $user_id ): bool {
		return 'off' !== get_user_meta( $user_id, self::OWNER_EMAILS_META_KEY, true );
	}

	public static function set_for( int $user_id, bool $is_on ): void {
		update_user_meta( $user_id, self::OWNER_EMAILS_META_KEY, $is_on ? 'on' : 'off' );
	}

	/**
	 * Tell the other side about a move.
	 *
	 * @param array  $offer  Offer row after the move.
	 * @param string $actor  Who moved: 'owner' or 'buyer'.
	 * @param string $action The move.
	 */
	public static function notify( array $offer, string $actor, string $action ): void {
		$owner = get_user_by( 'id', (int) $offer['collector_user_id'] );
		if ( ! $owner ) {
			return;
		}
		if ( 'owner' === $actor ) {
			self::tell_buyer( $offer, $owner->display_name, $action );
			return;
		}
		if ( in_array( $action, self::OWNER_HEARS_ABOUT, true ) && self::is_on_for( (int) $owner->ID ) ) {
			self::tell_owner( $offer, $owner->user_email, $action );
		}
	}

	private static function app_url( array $query = array(), string $route = '' ): string {
		$slug = trim( (string) get_option( 'xophz_compass_card_vault_custom_slug', 'card-vault' ), '/' );
		$url  = home_url( '/' . $slug . '/' );
		return ( $query ? add_query_arg( array_map( 'rawurlencode', $query ), $url ) : $url ) . ( '' !== $route ? '#' . $route : '' );
	}

	/** The buyer's private page. The key follows the # so it stays out of server logs. */
	private static function buyer_url( array $offer ): string {
		$key = Card_Vault_Offers::key_for( $offer );
		return '' === $key ? '' : self::app_url( array( 'showcase' => $offer['showcase_slug'] ), "/offer/{$offer['bid_code']}/$key" );
	}

	private static function money( $amount ): string {
		return '$' . number_format( (float) $amount, 2 );
	}

	/** "$90.00 cash and 2 trade cards" for the amount now on the table. */
	private static function terms( array $offer ): string {
		$cash  = (float) ( $offer['counter_amount'] ?? $offer['offer_cash_amount'] );
		$cards = json_decode( (string) ( $offer['trade_cards'] ?? '' ), true );
		$count = is_array( $cards ) ? count( $cards ) : 0;
		$trade = 'cash' === $offer['offer_type'] ? '' : __( 'a trade', 'xophz-compass-card-vault' );
		if ( '' !== $trade && $count > 0 ) {
			/* translators: %d: number of trade cards. */
			$trade = sprintf( _n( '%d trade card', '%d trade cards', $count, 'xophz-compass-card-vault' ), $count );
		}
		$parts = array_filter( array( $cash > 0 ? self::money( $cash ) . ' ' . __( 'cash', 'xophz-compass-card-vault' ) : '', $trade ) );
		return implode( ' ' . __( 'and', 'xophz-compass-card-vault' ) . ' ', $parts );
	}

	private static function tell_owner( array $offer, string $to, string $action ): void {
		$name  = $offer['vendor_name'];
		$terms = self::terms( $offer );
		$copy  = array(
			/* translators: 1: buyer name, 2: what they offer. */
			'offered'   => array( __( '%1$s offers %2$s', 'xophz-compass-card-vault' ), __( '%1$s made an offer on your showcase: %2$s.', 'xophz-compass-card-vault' ) ),
			'countered' => array( __( '%1$s countered with %2$s', 'xophz-compass-card-vault' ), __( '%1$s answered your counter with %2$s.', 'xophz-compass-card-vault' ) ),
			'accepted'  => array( __( '%1$s accepted: %2$s', 'xophz-compass-card-vault' ), __( '%1$s accepted your counter: %2$s.', 'xophz-compass-card-vault' ) ),
		)[ $action ];
		$phone = 'N/A' === $offer['vendor_phone'] ? '' : $offer['vendor_phone'];
		$reach = implode( ', ', array_filter( array( $phone, $offer['contact_email'] ?? '' ) ) );
		self::send(
			$to,
			sprintf( $copy[0], $name, $terms ),
			array(
				sprintf( $copy[1], $name, $terms ),
				__( 'Cards:', 'xophz-compass-card-vault' ) . ' ' . wp_html_excerpt( (string) $offer['target_card_summary'], 300, '...' ),
				'' !== $reach ? __( 'Reach them at:', 'xophz-compass-card-vault' ) . ' ' . $reach : '',
				__( 'Open your Bid Board:', 'xophz-compass-card-vault' ) . "\n" . self::app_url( array(), '/bid-board' ),
				/* translators: %s: offer number. */
				sprintf( __( 'Offer %s. You can turn these emails off on the Bid Board.', 'xophz-compass-card-vault' ), $offer['bid_code'] ),
			)
		);
	}

	private static function tell_buyer( array $offer, string $owner_name, string $action ): void {
		$to = (string) ( $offer['contact_email'] ?? '' );
		if ( '' === $to ) {
			return;
		}
		$terms = self::terms( $offer );
		$copy  = array(
			/* translators: 1: owner name, 2: what is on the table. */
			'accepted'  => array( __( '%1$s accepted your offer', 'xophz-compass-card-vault' ), __( '%1$s accepted your offer: %2$s.', 'xophz-compass-card-vault' ) ),
			'countered' => array( __( '%1$s countered your offer', 'xophz-compass-card-vault' ), __( '%1$s would take %2$s.', 'xophz-compass-card-vault' ) ),
			'declined'  => array( __( '%1$s declined your offer', 'xophz-compass-card-vault' ), __( '%1$s declined your offer: %2$s.', 'xophz-compass-card-vault' ) ),
		)[ $action ];
		$url   = self::buyer_url( $offer );
		self::send(
			$to,
			sprintf( $copy[0], $owner_name, $terms ),
			array(
				sprintf( $copy[1], $owner_name, $terms ),
				__( 'Cards:', 'xophz-compass-card-vault' ) . ' ' . wp_html_excerpt( (string) $offer['target_card_summary'], 300, '...' ),
				'' !== $url ? __( 'See your offer:', 'xophz-compass-card-vault' ) . "\n" . $url : '',
				'' !== $url ? __( 'This link is private. Anyone who has it can answer for you.', 'xophz-compass-card-vault' ) : '',
				/* translators: %s: offer number. */
				sprintf( __( 'Offer %s.', 'xophz-compass-card-vault' ), $offer['bid_code'] ),
			)
		);
	}

	private static function send( string $to, string $subject, array $paragraphs ): void {
		$limit_key = 'cv_offer_mail_' . md5( strtolower( $to ) );
		$sent      = (int) get_transient( $limit_key );
		if ( '' === $to || $sent >= self::MAX_PER_HOUR ) {
			return;
		}
		set_transient( $limit_key, $sent + 1, HOUR_IN_SECONDS );
		try {
			$is_sent = wp_mail( $to, wp_specialchars_decode( $subject, ENT_QUOTES ), wp_specialchars_decode( implode( "\n\n", array_filter( $paragraphs ) ), ENT_QUOTES ) );
		} catch ( Throwable $e ) {
			$is_sent = false;
		}
		if ( ! $is_sent ) {
			error_log( 'Card Vault: an offer email could not be sent.' );
		}
	}
}
