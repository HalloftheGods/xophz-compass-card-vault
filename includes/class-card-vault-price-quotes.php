<?php
/**
 * Prices from sources other than the catalog's own.
 *
 * The catalog's TCGplayer price sets the value of a card. A connector (for example a paid
 * sold-price service) adds its price through the card_vault_price_quotes filter; it is shown
 * next to the market price and used to check it, and never replaces or averages it.
 *
 * @package    Xophz_Compass_Card_Vault
 * @subpackage Xophz_Compass_Card_Vault/includes
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPINC' ) ) {
	die;
}

class Card_Vault_Price_Quotes {

	/**
	 * Add the quotes of connected sources to catalog prices.
	 *
	 * @param array $prices Rows from Card_Vault_Catalog_DB::get_cards_pricing_batch().
	 * @return array The same rows; a row gets a quotes list when a source priced its card.
	 */
	public static function attach( array $prices ): array {
		$ids = array_values( array_unique( array_column( $prices, 'id' ) ) );
		if ( ! $ids ) {
			return $prices;
		}

		/**
		 * Filters the prices of other sources. A connector must cache: this runs on every price sync.
		 * Only add a source with its own sales data; a copy of TCGplayer's prices confirms nothing.
		 *
		 * @param array    $quotes card id => list of { source, label, price (USD, one Near Mint copy), updatedAt (ISO 8601) }.
		 * @param string[] $ids    Catalog card ids, one per printing.
		 */
		$quotes = apply_filters( 'card_vault_price_quotes', array(), $ids );
		if ( ! is_array( $quotes ) || ! $quotes ) {
			return $prices;
		}

		foreach ( $prices as $key => $row ) {
			$found = is_array( $quotes[ $row['id'] ] ?? null ) ? $quotes[ $row['id'] ] : array();
			$valid = array_values( array_filter( array_map( array( __CLASS__, 'clean' ), $found ) ) );
			if ( $valid ) {
				$prices[ $key ]['quotes'] = $valid;
			}
		}
		return $prices;
	}

	/**
	 * @param mixed $quote One quote as the connector gave it.
	 * @return array|null Null when the source, the price or the date is missing.
	 */
	private static function clean( $quote ): ?array {
		if ( ! is_array( $quote ) ) {
			return null;
		}
		$source  = sanitize_key( (string) ( $quote['source'] ?? '' ) );
		$price   = round( (float) ( $quote['price'] ?? 0 ), 2 );
		$updated = strtotime( (string) ( $quote['updatedAt'] ?? '' ) );
		if ( '' === $source || $price <= 0 || ! $updated ) {
			return null;
		}
		return array(
			'source'    => $source,
			'label'     => sanitize_text_field( (string) ( $quote['label'] ?? $source ) ),
			'price'     => $price,
			'updatedAt' => gmdate( 'Y-m-d\TH:i:s\Z', $updated ),
		);
	}
}
