<?php
/**
 * Links an imported card to the exact catalog printing it describes.
 *
 * Guaranteed: "matched" means exactly one catalog printing fits the set, number, name and
 * variant. Anything else returns the possible printings, so a person decides.
 * Not guaranteed: that the imported label itself was right.
 *
 * @package    Xophz_Compass_Card_Vault
 * @subpackage Xophz_Compass_Card_Vault/includes
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPINC' ) ) {
	die;
}

class Card_Vault_Printing_Matcher {

	const POKEMON_CATEGORY_ID = 3;
	const MAX_CARDS           = 2000;
	const MAX_CANDIDATES      = 8;

	/** Seconds one request may spend importing sets the cards need; the caller asks again for the rest. */
	const IMPORT_SECONDS = 15;

	/** Set names PriceCharting shortens in a way set_key() cannot undo. */
	const SET_ALIASES = array(
		'151'          => 'scarlet and violet 151',
		'sun and moon' => 'sm',
	);

	/** Sub-sets TCGplayer lists as their own set and PriceCharting files under the main one. */
	const SUBSET_SUFFIXES = array( ' trainer gallery', ' galarian gallery', ' shiny vault', ' radiant collection', ' classic collection' );

	/** Promo sets by card number prefix. A plain number can belong to any of the last three. */
	const PROMO_SETS = array(
		'XY'   => array( 'xy promos' ),
		'SM'   => array( 'sm promos' ),
		'BW'   => array( 'black and white promos' ),
		'DP'   => array( 'diamond and pearl promos' ),
		'HGSS' => array( 'hgss promos' ),
		'SWSH' => array( 'sword and shield promo cards' ),
		'SVP'  => array( 'scarlet and violet promo cards' ),
		''     => array( 'wotc promo', 'nintendo promos', 'scarlet and violet promo cards' ),
	);

	/**
	 * Lowercase words only.
	 */
	private static function words( string $text ): string {
		$text = str_replace( array( 'é', 'É', '&' ), array( 'e', 'e', ' and ' ), $text );
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', strtolower( $text ) ) );
	}

	/**
	 * Comparable set name: "SWSH07: Evolving Skies", "XY - Steam Siege" and "EX Unseen Forces" lose
	 * their prefix, "XY Base Set" its suffix.
	 */
	private static function set_key( string $name ): string {
		$name = preg_replace( '/^[A-Z]{2,5}\d*:\s*/', '', trim( $name ) );
		$name = preg_replace( '/^(?:XY|SM)\s+-\s+/', '', $name );
		$key  = preg_replace( '/^ex /', '', self::words( $name ) );
		return 'base set' === $key ? $key : preg_replace( '/ base set$/', '', $key );
	}

	/**
	 * TCGplayer sets that can hold the card.
	 *
	 * @param array $groups Rows with groupId and name.
	 * @return int[] Group ids; empty when the set is unknown.
	 */
	public static function resolve_group_ids( string $set_name, string $number, string $variant, array $groups ): array {
		$key = self::set_key( $set_name );
		$key = self::SET_ALIASES[ $key ] ?? $key;

		$wanted = array( $key );
		if ( 'promo' === $key ) {
			$prefix = preg_match( '/^[A-Za-z]+/', $number, $m ) ? strtoupper( $m[0] ) : '';
			$wanted = self::PROMO_SETS[ $prefix ] ?? array();
		} elseif ( 'base set' === $key && preg_match( '/1st edition|shadowless/i', $variant ) ) {
			$wanted = array( 'base set shadowless' );
		} else {
			foreach ( self::SUBSET_SUFFIXES as $suffix ) {
				$wanted[] = $key . $suffix;
			}
		}

		$ids = array();
		foreach ( $groups as $group ) {
			if ( in_array( self::set_key( (string) ( $group['name'] ?? '' ) ), $wanted, true ) ) {
				$ids[] = (int) $group['groupId'];
			}
		}
		return $ids;
	}

	/**
	 * Text in parentheses that names a printing. "Chespin (7)" has none: 7 is its number.
	 */
	private static function printing_tag( string $name ): string {
		preg_match_all( '/\(([^)]*)\)/', $name, $m );
		$tags = array_filter( array_map( array( __CLASS__, 'words' ), $m[1] ), fn( $tag ) => ! preg_match( '/^[a-z]*\d+(?: \d+)?$/', $tag ) );
		return implode( ' ', $tags );
	}

	private static function number_key( string $number ): string {
		return strtolower( ltrim( trim( explode( '/', $number )[0] ), '0' ) );
	}

	private static function fits_name( string $wanted, string $name ): bool {
		$have = self::words( preg_replace( '/\([^)]*\)/', '', $name ) );
		return '' !== $wanted && '' !== $have && ( str_contains( " {$have} ", " {$wanted} " ) || str_contains( " {$wanted} ", " {$have} " ) );
	}

	/** Neither 1st Edition nor reverse holo. */
	private static function is_regular( array $row ): bool {
		$printing = self::words( (string) ( $row['sub_type_name'] ?? '' ) );
		return ! str_contains( $printing, '1st edition' ) && ! str_contains( $printing, 'reverse' );
	}

	private static function fits_variant( string $variant, array $row ): bool {
		$printing   = self::words( (string) ( $row['sub_type_name'] ?? '' ) );
		$tag        = self::printing_tag( (string) ( $row['name'] ?? '' ) );
		$is_first   = str_contains( $printing, '1st edition' );
		$is_reverse = str_contains( $printing, 'reverse' );

		switch ( $variant ) {
			case '1st edition':
				return $is_first;
			case 'reverse holo':
				return $is_reverse && '' === $tag;
			case 'holo':
				return str_contains( $printing, 'holofoil' ) && self::is_regular( $row ) && '' === $tag;
			case 'shadowless': // The set already is the Shadowless one, so a tag here is a choice to make.
				return self::is_regular( $row );
			case '':
			case 'unlimited':
				return self::is_regular( $row ) && '' === $tag;
			default:
				return '' !== $tag && str_contains( $tag, preg_replace( '/ holo$/', '', $variant ) );
		}
	}

	/**
	 * Choose the printing among catalog rows of the card's set.
	 *
	 * @param array $rows Rows with id, name, clean_number, raw_number and sub_type_name.
	 * @return array{status: string, rows: array} Status matched, ambiguous or not_found.
	 */
	public static function pick( array $rows, string $name, string $number, string $variant ): array {
		$wanted_name   = self::words( preg_replace( '/\([^)]*\)/', '', $name ) );
		$wanted_number = self::number_key( $number );

		$cards = array_values( array_filter( $rows, function ( $row ) use ( $wanted_name, $wanted_number ) {
			$have = self::number_key( (string) ( $row['clean_number'] ?: $row['raw_number'] ) );
			return self::fits_name( $wanted_name, (string) $row['name'] ) && ( '' === $wanted_number || $have === $wanted_number );
		} ) );
		if ( ! $cards ) {
			return array( 'status' => 'not_found', 'rows' => array() );
		}

		$variant_key = self::words( $variant );
		$fits        = array_values( array_filter( $cards, fn( $row ) => self::fits_variant( $variant_key, $row ) ) );
		if ( ! $fits && '' === $variant_key ) { // "Leafeon" is listed only as "Leafeon (Team Plasma)".
			$fits = array_values( array_filter( $cards, fn( $row ) => self::is_regular( $row ) ) );
		}
		if ( 1 === count( $fits ) && '' !== $wanted_number ) {
			return array( 'status' => 'matched', 'rows' => $fits );
		}
		return array( 'status' => 'ambiguous', 'rows' => array_slice( $fits ?: $cards, 0, self::MAX_CANDIDATES ) );
	}

	/**
	 * Match a list of cards, importing the sets they need that the catalog does not hold yet.
	 *
	 * @param array $cards Rows with key, name, setName, number, variant and variantKnown.
	 * @return array{matches: array, pending_sets: int, failed_sets: string[]} Cards of a set still to be
	 *         imported are left out of matches; ask again while pending_sets is above 0.
	 */
	public static function match_batch( array $cards ): array {
		global $wpdb;
		$groups = Card_Vault_Catalog_Importer::get_available_groups( self::POKEMON_CATEGORY_ID );
		if ( ! $groups ) {
			return array( 'matches' => array(), 'pending_sets' => 0, 'failed_sets' => array( 'The set list could not be loaded.' ) );
		}

		$wanted = array();
		foreach ( array_slice( $cards, 0, self::MAX_CARDS ) as $card ) {
			$key = is_array( $card ) ? sanitize_text_field( (string) ( $card['key'] ?? '' ) ) : '';
			if ( '' === $key ) {
				continue;
			}
			$field          = fn( string $name ): string => sanitize_text_field( (string) ( $card[ $name ] ?? '' ) );
			$wanted[ $key ] = array(
				'name'          => $field( 'name' ),
				'number'        => $field( 'number' ),
				'variant'       => $field( 'variant' ),
				'variant_known' => ! isset( $card['variantKnown'] ) || (bool) $card['variantKnown'],
				'group_ids'     => self::resolve_group_ids( $field( 'setName' ), $field( 'number' ), $field( 'variant' ), $groups ),
			);
		}

		$group_ids = array_values( array_unique( array_merge( array(), ...array_column( $wanted, 'group_ids' ) ) ) );
		$import    = self::import_missing_sets( $group_ids, $groups );

		$table = Card_Vault_Catalog_DB::get_table_name();
		$rows  = array(); // group id => rows.
		foreach ( array_chunk( $group_ids, 50 ) as $chunk ) {
			$in    = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE group_id IN ({$in})", $chunk ), ARRAY_A );
			foreach ( $found ?: array() as $row ) {
				unset( $row['card_text'] );
				$rows[ (int) $row['group_id'] ][] = $row;
			}
		}

		$matches = array();
		foreach ( $wanted as $key => $card ) {
			if ( array_intersect( $card['group_ids'], $import['pending'] ) ) {
				continue;
			}
			$set_rows = array_merge( array(), ...array_map( fn( $gid ) => $rows[ $gid ] ?? array(), $card['group_ids'] ) );
			$picked   = self::pick( $set_rows, $card['name'], $card['number'], $card['variant'] );
			if ( 'matched' === $picked['status'] && ! $card['variant_known'] ) {
				$picked['status'] = 'ambiguous';
			}
			$matches[ $key ] = array( 'status' => $picked['status'], 'cards' => $picked['rows'] );
		}

		return array( 'matches' => (object) $matches, 'pending_sets' => count( $import['pending'] ), 'failed_sets' => $import['failed'] );
	}

	/**
	 * Import sets missing from the catalog until IMPORT_SECONDS have passed.
	 *
	 * @return array{pending: int[], failed: string[]} Set ids not reached yet, and names that failed.
	 */
	private static function import_missing_sets( array $group_ids, array $groups ): array {
		$stored  = array_map( 'intval', array_column( Card_Vault_Catalog_DB::get_synced_groups(), 'group_id' ) );
		$missing = array_values( array_diff( $group_ids, $stored ) );
		$names   = array_column( $groups, 'name', 'groupId' );
		$stop_at = microtime( true ) + self::IMPORT_SECONDS;
		$failed  = array();

		while ( $missing && microtime( true ) < $stop_at ) {
			$gid    = array_shift( $missing );
			$name   = (string) ( $names[ $gid ] ?? "Set #{$gid}" );
			$result = Card_Vault_Catalog_Importer::import_group_csv( self::POKEMON_CATEGORY_ID, $gid, $name, 'Pokemon' );
			if ( empty( $result['success'] ) ) {
				$failed[] = $name;
			}
		}
		return array( 'pending' => $missing, 'failed' => $failed );
	}
}
