<?php
/**
 * Offers on a shared showcase: sending one, answering it from either side, and its history.
 *
 * Whose turn it is lives in the status: 'pending' waits on the owner, 'countered' waits on the
 * buyer, and 'accepted', 'declined' and 'withdrawn' are final. Every move raises the offer's
 * revision, and a move only lands on the revision it was made for, so of two answers at once
 * the first wins. Not guaranteed: rate limits are transients and can slip under simultaneous requests.
 *
 * @package    Xophz_Compass_Card_Vault
 * @subpackage Xophz_Compass_Card_Vault/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class Card_Vault_Offers {

	/** Largest amount the decimal(10,2) columns hold. */
	const MAX_AMOUNT = 99999999.99;

	const MAX_TARGET_CARDS = 5000;
	const MAX_TRADE_CARDS  = 60;

	/** Cards the buyer's page lays out. A whole collection can hold thousands. */
	const MAX_CARDS_SHOWN = 24;

	/** Moves one offer takes per 10 minutes. */
	const MAX_REPLIES = 10;

	const OFFER_TYPES = array( 'cash', 'trade', 'cash_and_trade' );

	/** Who may make which move, and what the offer becomes. */
	const MOVES = array(
		'pending'   => array(
			'owner' => array( 'accepted' => 'accepted', 'countered' => 'countered', 'declined' => 'declined' ),
			'buyer' => array( 'withdrawn' => 'withdrawn' ),
		),
		'countered' => array(
			'owner' => array(),
			'buyer' => array( 'accepted' => 'accepted', 'countered' => 'pending', 'declined' => 'declined' ),
		),
	);

	private static function offers_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'xophz_vault_show_bids';
	}

	private static function moves_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'xophz_vault_show_bid_moves';
	}

	private static function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/**
	 * The buyer's private key: a secret only this site can compute, so emails can carry the link
	 * while the database alone cannot open an offer.
	 */
	private static function derive_key( string $code, string $seed ): string {
		return hash_hmac( 'sha256', $code . '|' . $seed, wp_salt( 'auth' ) );
	}

	/** The key again, for an email. Empty for old offers and after the site's secrets changed. */
	public static function key_for( array $offer ): string {
		if ( empty( $offer['offer_key_seed'] ) || empty( $offer['offer_key_hash'] ) ) {
			return '';
		}
		$key = self::derive_key( $offer['bid_code'], $offer['offer_key_seed'] );
		return hash_equals( $offer['offer_key_hash'], hash( 'sha256', $key ) ) ? $key : '';
	}

	/** Counts one use of a limit. False once it is used up. */
	private static function take_turn( string $key, int $limit, int $window ): bool {
		$used = (int) get_transient( $key );
		if ( $used >= $limit ) {
			return false;
		}
		set_transient( $key, $used + 1, $window );
		return true;
	}

	/**
	 * @param mixed $value Amount from a request.
	 * @return float|null Rounded to cents, or null when it is not an amount above zero.
	 */
	private static function clean_amount( $value ): ?float {
		if ( ! is_numeric( $value ) ) {
			return null;
		}
		$amount = round( (float) $value, 2 );
		return is_finite( $amount ) && $amount > 0 && $amount <= self::MAX_AMOUNT ? $amount : null;
	}

	/**
	 * The cards an offer is for, read from the public showcase and never from the browser.
	 *
	 * @param int    $owner_id  Showcase owner.
	 * @param string $bid_type  'whole_collection' takes every public card; other types take the named ones.
	 * @param mixed  $asked_ids Item ids from the request.
	 * @return array|WP_Error 'ids', 'cards' for the buyer's page, and 'summary'.
	 */
	private static function read_target( int $owner_id, string $bid_type, $asked_ids ) {
		global $wpdb;
		$table = $wpdb->prefix . 'xophz_vault_collector_items';
		$ids   = array();
		foreach ( array_slice( is_array( $asked_ids ) ? $asked_ids : array(), 0, self::MAX_TARGET_CARDS ) as $id ) {
			if ( is_scalar( $id ) && '' !== (string) $id ) {
				$ids[] = substr( sanitize_text_field( (string) $id ), 0, 64 );
			}
		}
		$ids      = array_values( array_unique( $ids ) );
		$is_whole = 'whole_collection' === $bid_type;
		if ( ! $is_whole && empty( $ids ) ) {
			return self::error( 'no_cards', __( 'Pick at least one card first.', 'xophz-compass-card-vault' ), 400 );
		}

		$where = 'wp_user_id = %d AND is_public_showcase = 1';
		$args  = array( $owner_id );
		if ( ! $is_whole ) {
			$where .= ' AND item_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%s' ) ) . ')';
			$args   = array_merge( $args, $ids );
		}
		$args[] = self::MAX_TARGET_CARDS;
		$found  = $wpdb->get_results(
			$wpdb->prepare( "SELECT item_id, card_name, quantity FROM $table WHERE $where ORDER BY market_price DESC, id ASC LIMIT %d", $args ),
			ARRAY_A
		);
		$found  = is_array( $found ) ? $found : array();

		$has_gone = ! $is_whole && count( $found ) < count( $ids );
		if ( $has_gone || empty( $found ) ) {
			return self::error( 'cards_gone', __( 'Some of these cards just left the showcase. Reload the page and pick again.', 'xophz-compass-card-vault' ), 409 );
		}

		$found_ids = array_column( $found, 'item_id' );
		$copies    = array_sum( array_map( 'intval', array_column( $found, 'quantity' ) ) );
		return array(
			'ids'     => $found_ids,
			'cards'   => self::snapshot_cards( $owner_id, array_slice( $found_ids, 0, self::MAX_CARDS_SHOWN ) ),
			'summary' => $is_whole
				/* translators: %s: number of cards. */
				? sprintf( _n( 'Whole collection (%s card)', 'Whole collection (%s cards)', $copies, 'xophz-compass-card-vault' ), number_format_i18n( $copies ) )
				: implode( ', ', array_column( $found, 'card_name' ) ),
		);
	}

	/** Names and pictures as they are now, so the buyer still sees them after a card leaves the showcase. */
	private static function snapshot_cards( int $owner_id, array $ids ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'xophz_vault_collector_items';
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT item_id, card_name, set_name, card_number, card_payload FROM $table WHERE wp_user_id = %d AND item_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%s' ) ) . ') ORDER BY market_price DESC, id ASC',
				array_merge( array( $owner_id ), $ids )
			),
			ARRAY_A
		);
		return array_map(
			static function ( $row ) {
				$card  = json_decode( (string) $row['card_payload'], true );
				$image = is_array( $card ) ? ( $card['smallImageUrl'] ?? $card['imageUrl'] ?? '' ) : '';
				return array(
					'id'       => $row['item_id'],
					'name'     => (string) $row['card_name'],
					'setName'  => (string) $row['set_name'],
					'number'   => (string) $row['card_number'],
					'imageUrl' => is_string( $image ) ? esc_url_raw( $image ) : '',
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * Trade cards by catalog id. Names, pictures and prices come from the catalog.
	 *
	 * @param mixed $asked_ids Catalog ids from the request.
	 * @return array|WP_Error
	 */
	private static function read_trade_cards( $asked_ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'strval', array_filter( is_array( $asked_ids ) ? $asked_ids : array(), 'is_scalar' ) ) ) ) );
		if ( count( $ids ) > self::MAX_TRADE_CARDS ) {
			/* translators: %d: largest number of trade cards. */
			return self::error( 'too_many_trade_cards', sprintf( __( 'An offer takes up to %d trade cards.', 'xophz-compass-card-vault' ), self::MAX_TRADE_CARDS ), 400 );
		}
		$cards = array();
		foreach ( $ids as $id ) {
			$card = Card_Vault_Catalog_DB::get_card_by_id( substr( sanitize_text_field( $id ), 0, 64 ) );
			if ( ! $card ) {
				return self::error( 'unknown_trade_card', __( 'One of your trade cards is not in the catalog any more. Remove it and try again.', 'xophz-compass-card-vault' ), 400 );
			}
			$price   = (float) $card['market_price'];
			$cards[] = array(
				'id'       => $card['id'],
				'name'     => (string) $card['name'],
				'setName'  => (string) $card['group_name'],
				'number'   => (string) $card['raw_number'],
				'imageUrl' => (string) $card['image_url'],
				'price'    => $price > 0 ? $price : null,
			);
		}
		return $cards;
	}

	private static function describe_trade_card( array $card ): string {
		$place = trim( $card['setName'] . ( '' !== $card['number'] ? ' #' . $card['number'] : '' ) );
		return '' !== $place ? "{$card['name']} ($place)" : $card['name'];
	}

	/**
	 * What the buyer puts up, checked.
	 *
	 * @return array|WP_Error 'type', 'cash', 'trade_cards' and 'trade_text'.
	 */
	private static function read_terms( array $payload ) {
		$type = isset( $payload['offerType'] ) ? sanitize_text_field( $payload['offerType'] ) : 'cash';
		if ( ! in_array( $type, self::OFFER_TYPES, true ) ) {
			return self::error( 'invalid_offer_type', __( 'Choose cash, trade, or both.', 'xophz-compass-card-vault' ), 400 );
		}
		$cash = self::clean_amount( $payload['offerCashAmount'] ?? null );
		if ( 'trade' !== $type && null === $cash ) {
			return self::error( 'invalid_amount', __( 'Enter an amount above zero.', 'xophz-compass-card-vault' ), 400 );
		}
		$cards = 'cash' === $type ? array() : self::read_trade_cards( $payload['tradeCardIds'] ?? array() );
		if ( is_wp_error( $cards ) ) {
			return $cards;
		}
		// Pages loaded before trade cards were sent by id describe them in words.
		$text = $cards
			? implode( ', ', array_map( array( __CLASS__, 'describe_trade_card' ), $cards ) )
			: sanitize_textarea_field( $payload['offerTradeDescription'] ?? '' );
		return array( 'type' => $type, 'cash' => $cash ?? 0.0, 'trade_cards' => $cards, 'trade_text' => $text );
	}

	/**
	 * Record an offer on a public showcase.
	 *
	 * @param array $payload Request body plus 'showcaseSlug'.
	 * @return array|WP_Error 'id', 'bidCode', 'status', 'offerCash' and 'offerKey', the buyer's private key, which is sent only here and by email.
	 */
	public static function submit( array $payload ) {
		global $wpdb;
		if ( ! Card_Vault_Community::public_showcases_enabled() ) {
			return Card_Vault_Community::showcases_disabled_error();
		}

		$slug = sanitize_title( $payload['showcaseSlug'] ?? '' );
		$name = sanitize_text_field( $payload['vendorName'] ?? '' );
		if ( '' === $name ) {
			return self::error( 'missing_fields', __( 'Vendor or buyer name is required.', 'xophz-compass-card-vault' ), 400 );
		}

		// The owner comes only from the slug, and only an owner with a public showcase takes offers.
		$owner = Card_Vault_Community::resolve_showcase_user( $slug );
		if ( ! $owner ) {
			return self::error( 'invalid_collector', __( 'Target collector not found.', 'xophz-compass-card-vault' ), 404 );
		}

		// REMOTE_ADDR is a shared proxy address behind some setups.
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! self::take_turn( 'cv_bid_' . md5( $address . '|' . (int) $owner->ID ), 5, 10 * MINUTE_IN_SECONDS ) ) {
			return self::error( 'bid_rate_limited', __( 'Too many bids submitted. Please try again later.', 'xophz-compass-card-vault' ), 429 );
		}

		$bid_type = substr( sanitize_text_field( $payload['bidType'] ?? 'single_card' ), 0, 30 );
		$target   = self::read_target( (int) $owner->ID, $bid_type, $payload['targetItemIds'] ?? null );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$terms = self::read_terms( $payload );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$email = sanitize_email( $payload['contactEmail'] ?? '' );
		$code  = 'BID-' . strtoupper( wp_generate_password( 6, false ) );
		$seed  = bin2hex( random_bytes( 32 ) );
		$key   = self::derive_key( $code, $seed );
		$offer = array(
			'bid_code'                => $code,
			'collector_user_id'       => (int) $owner->ID,
			'showcase_slug'           => $slug,
			'vendor_name'             => mb_substr( $name, 0, 191 ),
			'vendor_booth'            => mb_substr( sanitize_text_field( ( $payload['vendorBooth'] ?? '' ) ?: 'Floor / Table' ), 0, 100 ),
			'vendor_phone'            => mb_substr( sanitize_text_field( ( $payload['vendorPhone'] ?? '' ) ?: 'N/A' ), 0, 50 ),
			'contact_email'           => is_email( $email ) ? $email : null,
			'bid_type'                => $bid_type,
			'target_item_ids'         => wp_json_encode( $target['ids'] ),
			'target_cards'            => wp_json_encode( $target['cards'] ),
			'target_card_summary'     => $target['summary'],
			'offer_type'              => $terms['type'],
			'offer_cash_amount'       => $terms['cash'],
			'offer_trade_description' => '' !== $terms['trade_text'] ? $terms['trade_text'] : null,
			'trade_cards'             => $terms['trade_cards'] ? wp_json_encode( $terms['trade_cards'] ) : null,
			'status'                  => 'pending',
			'revision'                => 1,
			'offer_key_seed'          => $seed,
			'offer_key_hash'          => hash( 'sha256', $key ),
			'notes'                   => ! empty( $payload['notes'] ) ? sanitize_textarea_field( $payload['notes'] ) : null,
		);

		$wpdb->query( 'START TRANSACTION' );
		$is_saved = (bool) $wpdb->insert( self::offers_table(), $offer );
		$offer_id = (int) $wpdb->insert_id;
		$is_saved = $is_saved && self::record_move( $offer_id, 1, 'buyer', 'offered', $terms['cash'] > 0 ? $terms['cash'] : null );
		$wpdb->query( $is_saved ? 'COMMIT' : 'ROLLBACK' );
		if ( ! $is_saved ) {
			return self::error( 'db_error', __( 'Your offer was not saved. Please try again.', 'xophz-compass-card-vault' ), 500 );
		}

		$offer['id'] = $offer_id;
		Card_Vault_Offer_Mail::notify( $offer, 'buyer', 'offered' );

		return array( 'id' => $offer_id, 'bidCode' => $code, 'status' => 'pending', 'offerCash' => $terms['cash'], 'offerKey' => $key );
	}

	private static function record_move( int $offer_id, int $revision, string $actor, string $action, ?float $amount ): bool {
		global $wpdb;
		return (bool) $wpdb->insert(
			self::moves_table(),
			array(
				'bid_id'     => $offer_id,
				'revision'   => $revision,
				'actor'      => $actor,
				'action'     => $action,
				'amount'     => $amount,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * Make a move on an offer: the one place where its state changes after it was sent.
	 *
	 * @param array    $offer    Offer row.
	 * @param string   $actor    'owner' or 'buyer'.
	 * @param string   $action   'accepted', 'countered', 'declined' or 'withdrawn'.
	 * @param mixed    $amount   Cash for a counter. Trade cards stay in the deal.
	 * @param int|null $revision The revision the person was looking at. Null skips that check.
	 * @return array|WP_Error The offer row after the move.
	 */
	private static function move( array $offer, string $actor, string $action, $amount, ?int $revision ) {
		global $wpdb;
		$current = (int) $offer['revision'];
		$changed = self::error( 'offer_changed', __( 'This offer just changed. Look at it again before you answer.', 'xophz-compass-card-vault' ), 409 );
		if ( null !== $revision && $revision !== $current ) {
			return $changed;
		}
		$next = self::MOVES[ $offer['status'] ][ $actor ][ $action ] ?? null;
		if ( null === $next ) {
			return isset( self::MOVES[ $offer['status'] ] )
				? self::error( 'not_your_turn', __( 'This offer is waiting for the other side.', 'xophz-compass-card-vault' ), 409 )
				: self::error( 'offer_finished', __( 'This offer is already finished.', 'xophz-compass-card-vault' ), 409 );
		}

		$is_counter = 'countered' === $action;
		$cash       = $is_counter ? self::clean_amount( $amount ) : null;
		if ( $is_counter && null === $cash ) {
			return self::error( 'invalid_counter_amount', __( 'Counter amount must be greater than zero.', 'xophz-compass-card-vault' ), 400 );
		}
		if ( ! self::take_turn( 'cv_offer_reply_' . (int) $offer['id'], self::MAX_REPLIES, 10 * MINUTE_IN_SECONDS ) ) {
			return self::error( 'reply_rate_limited', __( 'Too many answers in a short time. Please try again in a few minutes.', 'xophz-compass-card-vault' ), 429 );
		}

		$changes = array( 'status' => $next, 'revision' => $current + 1 );
		if ( $is_counter && 'owner' === $actor ) {
			$changes['counter_amount'] = $cash;
		}
		if ( $is_counter && 'buyer' === $actor ) {
			$changes['offer_cash_amount'] = $cash;
			$changes['counter_amount']    = null;
			$changes['offer_type']        = 'trade' === $offer['offer_type'] ? 'cash_and_trade' : $offer['offer_type'];
		}

		$wpdb->query( 'START TRANSACTION' );
		// The revision in the WHERE decides a race: the second answer finds no row.
		$updated  = $wpdb->update( self::offers_table(), $changes, array( 'id' => (int) $offer['id'], 'revision' => $current ) );
		$is_saved = $updated && self::record_move( (int) $offer['id'], $current + 1, $actor, $action, $cash );
		$wpdb->query( $is_saved ? 'COMMIT' : 'ROLLBACK' );
		if ( 0 === $updated ) {
			return $changed;
		}
		if ( ! $is_saved ) {
			return self::error( 'db_error', __( 'Your answer was not saved. Please try again.', 'xophz-compass-card-vault' ), 500 );
		}

		$offer = array_merge( $offer, $changes );
		Card_Vault_Offer_Mail::notify( $offer, $actor, $action );
		return $offer;
	}

	/** The owner answers from the Bid Board. */
	public static function answer_as_owner( int $offer_id, int $owner_id, string $action, $amount = null, ?int $revision = null ) {
		global $wpdb;
		$table = self::offers_table();
		$offer = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d AND collector_user_id = %d", $offer_id, $owner_id ), ARRAY_A );
		if ( ! $offer ) {
			return self::error( 'not_found', __( 'Bid not found.', 'xophz-compass-card-vault' ), 404 );
		}
		$moved = self::move( $offer, 'owner', $action, $amount, $revision );
		return is_wp_error( $moved ) ? $moved : self::for_owner( array( $moved ) )[0];
	}

	/** An offer by its code and private key. A wrong key and a missing offer give the same answer. */
	private static function find_for_buyer( string $code, string $key ) {
		global $wpdb;
		$table = self::offers_table();
		$offer = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE bid_code = %s", $code ), ARRAY_A );
		$hash  = is_array( $offer ) ? (string) ( $offer['offer_key_hash'] ?? '' ) : '';
		if ( '' === $hash || ! hash_equals( $hash, hash( 'sha256', $key ) ) ) {
			return self::error( 'offer_not_found', __( 'Offer not found. Check that you opened the whole link.', 'xophz-compass-card-vault' ), 404 );
		}
		return $offer;
	}

	/** The buyer's page. */
	public static function view_as_buyer( string $code, string $key ) {
		$offer = self::find_for_buyer( $code, $key );
		return is_wp_error( $offer ) ? $offer : self::for_buyer( $offer );
	}

	/** The buyer answers from the private page. The revision is required: they answer what they saw. */
	public static function answer_as_buyer( string $code, string $key, string $action, $amount, int $revision ) {
		$offer = self::find_for_buyer( $code, $key );
		if ( is_wp_error( $offer ) ) {
			return $offer;
		}
		$moved = self::move( $offer, 'buyer', $action, $amount, $revision );
		return is_wp_error( $moved ) ? $moved : self::for_buyer( $moved );
	}

	private static function decode_list( ?string $json ): array {
		$list = json_decode( (string) $json, true );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Moves of several offers, oldest first.
	 *
	 * @param int[] $offer_ids Offer ids.
	 * @return array<int, array> Moves by offer id.
	 */
	private static function moves_for( array $offer_ids ): array {
		global $wpdb;
		if ( empty( $offer_ids ) ) {
			return array();
		}
		$table = self::moves_table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM $table WHERE bid_id IN (" . implode( ',', array_fill( 0, count( $offer_ids ), '%d' ) ) . ') ORDER BY bid_id, revision', $offer_ids ),
			ARRAY_A
		);
		$moves = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$moves[ (int) $row['bid_id'] ][] = array(
				'by'     => $row['actor'],
				'action' => $row['action'],
				'amount' => null !== $row['amount'] ? (float) $row['amount'] : null,
				'at'     => str_replace( ' ', 'T', $row['created_at'] ) . 'Z',
			);
		}
		return $moves;
	}

	/** Terms both sides see. */
	private static function shared_fields( array $offer, array $moves ): array {
		return array(
			'bidCode'               => $offer['bid_code'],
			'showcaseSlug'          => $offer['showcase_slug'],
			'bidType'               => $offer['bid_type'],
			'targetCardSummary'     => $offer['target_card_summary'],
			'offerType'             => $offer['offer_type'],
			'offerCashAmount'       => (float) $offer['offer_cash_amount'],
			'offerTradeDescription' => $offer['offer_trade_description'],
			'tradeCards'            => self::decode_list( $offer['trade_cards'] ?? null ),
			'status'                => $offer['status'],
			'counterAmount'         => null !== $offer['counter_amount'] ? (float) $offer['counter_amount'] : null,
			'revision'              => (int) $offer['revision'],
			'moves'                 => $moves,
		);
	}

	private static function for_buyer( array $offer ): array {
		$owner = get_user_by( 'id', (int) $offer['collector_user_id'] );
		$moves = self::moves_for( array( (int) $offer['id'] ) );
		return self::shared_fields( $offer, $moves[ (int) $offer['id'] ] ?? array() ) + array(
			'ownerName' => $owner ? wp_specialchars_decode( $owner->display_name, ENT_QUOTES ) : '',
			'cards'     => self::decode_list( $offer['target_cards'] ?? null ),
			'cardCount' => count( self::decode_list( $offer['target_item_ids'] ) ),
			'hasEmail'  => ! empty( $offer['contact_email'] ),
		);
	}

	private static function for_owner( array $offers ): array {
		$moves = self::moves_for( array_map( 'intval', array_column( $offers, 'id' ) ) );
		return array_map(
			static fn( $offer ) => self::shared_fields( $offer, $moves[ (int) $offer['id'] ] ?? array() ) + array(
				'id'            => (int) $offer['id'],
				'vendorName'    => $offer['vendor_name'],
				'vendorBooth'   => $offer['vendor_booth'],
				'vendorPhone'   => $offer['vendor_phone'],
				'contactEmail'  => $offer['contact_email'] ?? null,
				'hasOfferPage'  => ! empty( $offer['offer_key_hash'] ),
				'targetItemIds' => self::decode_list( $offer['target_item_ids'] ),
				'notes'         => $offer['notes'],
				// The first move carries its time zone. Offers from before the history do not have one.
				'createdAt'     => $moves[ (int) $offer['id'] ][0]['at'] ?? $offer['created_at'],
			),
			$offers
		);
	}

	/** The newest offers on an owner's cards, for the Bid Board. */
	public static function list_for_owner( int $owner_id ): array {
		global $wpdb;
		$table  = self::offers_table();
		$offers = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE collector_user_id = %d ORDER BY created_at DESC LIMIT 100", $owner_id ), ARRAY_A );
		return empty( $offers ) ? array() : self::for_owner( $offers );
	}
}
