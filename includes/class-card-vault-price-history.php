<?php
/**
 * Subsite-Isolated MySQL Card Price History & Time-Series Engine.
 *
 * Manages daily historical price snapshots, batch upserts, portfolio valuation rollups,
 * and data retention pruning using WordPress MySQL tables.
 *
 * Adheres to Chemical X Standards:
 * - Single-responsibility capsule, zero synthetic mock data, zero em dashes.
 *
 * @package    Xophz_Compass_Card_Vault
 * @subpackage Xophz_Compass_Card_Vault/includes
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPINC' ) ) {
	die;
}

class Card_Vault_Price_History {

	/** A price is recorded again once it moved by at least this share and this many dollars. */
	const MIN_CHANGE_RATIO = 0.01;
	const MIN_CHANGE_USD   = 0.05;

	const TABLE_NAME = 'card_vault_price_history';

	/**
	 * Get the subsite-isolated price history table name.
	 *
	 * @return string Full table name with subsite prefix.
	 */
	public static function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_NAME;
	}

	/**
	 * Ensure the card_vault_price_history table and performance indexes exist in MySQL.
	 * Accepts optional legacy parameter for backward compatibility.
	 *
	 * @param mixed $legacy_context Optional legacy context.
	 */
	public static function ensure_table( $legacy_context = null ): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$table           = self::get_table_name();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			card_id varchar(64) NOT NULL,
			recorded_date date NOT NULL,
			raw_market decimal(10,2) NOT NULL DEFAULT 0.00,
			raw_low decimal(10,2) NOT NULL DEFAULT 0.00,
			raw_mid decimal(10,2) NOT NULL DEFAULT 0.00,
			raw_high decimal(10,2) NOT NULL DEFAULT 0.00,
			psa_9 decimal(10,2) NOT NULL DEFAULT 0.00,
			psa_10 decimal(10,2) NOT NULL DEFAULT 0.00,
			bgs_95 decimal(10,2) NOT NULL DEFAULT 0.00,
			cgc_10 decimal(10,2) NOT NULL DEFAULT 0.00,
			source varchar(50) NOT NULL DEFAULT 'tcgcsv',
			created_at bigint(20) NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_card_date (card_id, recorded_date),
			KEY idx_history_card_date (card_id, recorded_date),
			KEY idx_history_date (recorded_date)
		) ENGINE=InnoDB {$charset_collate};";

		dbDelta( $sql );
	}

	/**
	 * Record a single price snapshot for a card.
	 *
	 * Supports both ( $card_id, $pricing, $date ) and legacy ( $pdo, $card_id, $pricing, $date ).
	 *
	 * @param mixed ...$args Method arguments.
	 * @return bool True on success.
	 */
	public static function record_snapshot( ...$args ): bool {
		global $wpdb;

		if ( count( $args ) >= 2 && is_array( $args[1] ) ) {
			$card_id = (string) $args[0];
			$pricing = (array) $args[1];
			$date    = isset( $args[2] ) ? (string) $args[2] : null;
		} else {
			$card_id = isset( $args[1] ) ? (string) $args[1] : '';
			$pricing = isset( $args[2] ) ? (array) $args[2] : array();
			$date    = isset( $args[3] ) ? (string) $args[3] : null;
		}

		if ( empty( $card_id ) ) {
			return false;
		}

		$table       = self::get_table_name();
		$target_date = ! empty( $date ) ? $date : gmdate( 'Y-m-d' );
		$created_at  = time();

		$raw_market = (float) ( $pricing['raw_market'] ?? ( $pricing['market_price'] ?? 0.00 ) );
		$raw_low    = (float) ( $pricing['raw_low'] ?? ( $pricing['low_price'] ?? 0.00 ) );
		$raw_mid    = (float) ( $pricing['raw_mid'] ?? ( $pricing['mid_price'] ?? 0.00 ) );
		$raw_high   = (float) ( $pricing['raw_high'] ?? ( $pricing['high_price'] ?? 0.00 ) );
		$psa_9      = (float) ( $pricing['psa_9'] ?? ( $pricing['psa9_price'] ?? 0.00 ) );
		$psa_10     = (float) ( $pricing['psa_10'] ?? ( $pricing['psa10_price'] ?? 0.00 ) );
		$bgs_95     = (float) ( $pricing['bgs_95'] ?? ( $pricing['bgs95_price'] ?? 0.00 ) );
		$cgc_10     = (float) ( $pricing['cgc_10'] ?? ( $pricing['cgc10_price'] ?? 0.00 ) );
		$source     = (string) ( $pricing['source'] ?? 'tcgcsv' );

		$sql = "INSERT INTO {$table} (
			card_id, recorded_date, raw_market, raw_low, raw_mid, raw_high,
			psa_9, psa_10, bgs_95, cgc_10, source, created_at
		) VALUES (
			%s, %s, %f, %f, %f, %f,
			%f, %f, %f, %f, %s, %d
		) ON DUPLICATE KEY UPDATE
			source     = CASE WHEN VALUES(raw_market) > 0 THEN VALUES(source) ELSE source END,
			raw_market = CASE WHEN VALUES(raw_market) > 0 THEN VALUES(raw_market) ELSE raw_market END,
			raw_low    = CASE WHEN VALUES(raw_low) > 0 THEN VALUES(raw_low) ELSE raw_low END,
			raw_mid    = CASE WHEN VALUES(raw_mid) > 0 THEN VALUES(raw_mid) ELSE raw_mid END,
			raw_high   = CASE WHEN VALUES(raw_high) > 0 THEN VALUES(raw_high) ELSE raw_high END,
			psa_9      = CASE WHEN VALUES(psa_9) > 0 THEN VALUES(psa_9) ELSE psa_9 END,
			psa_10     = CASE WHEN VALUES(psa_10) > 0 THEN VALUES(psa_10) ELSE psa_10 END,
			bgs_95     = CASE WHEN VALUES(bgs_95) > 0 THEN VALUES(bgs_95) ELSE bgs_95 END,
			cgc_10     = CASE WHEN VALUES(cgc_10) > 0 THEN VALUES(cgc_10) ELSE cgc_10 END,
			created_at = VALUES(created_at)";

		$res = $wpdb->query( $wpdb->prepare(
			$sql,
			$card_id, $target_date, $raw_market, $raw_low, $raw_mid, $raw_high,
			$psa_9, $psa_10, $bgs_95, $cgc_10, $source, $created_at
		) );

		return false !== $res;
	}

	/**
	 * Keep the snapshots worth storing: a card's first price, and prices that moved since the last
	 * recorded one. Compared with the last recorded price, not yesterday's, so slow drift is
	 * recorded once it adds up. Snapshots without a market price are dropped.
	 *
	 * @param array $snapshots Rows with card_id and raw_market.
	 * @return array Subset of $snapshots.
	 */
	public static function only_changed( array $snapshots ): array {
		global $wpdb;
		$table = self::get_table_name();
		$last  = array();

		foreach ( array_chunk( array_column( $snapshots, 'card_id' ), 200 ) as $ids ) {
			$in   = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT h.card_id, h.raw_market FROM {$table} h
				 INNER JOIN (
				   SELECT card_id, MAX(recorded_date) AS last_date FROM {$table}
				   WHERE card_id IN ({$in}) AND raw_market > 0 GROUP BY card_id
				 ) l ON l.card_id = h.card_id AND l.last_date = h.recorded_date",
				$ids
			), ARRAY_A );
			foreach ( $rows ?: array() as $row ) {
				$last[ (string) $row['card_id'] ] = (float) $row['raw_market'];
			}
		}

		return array_values( array_filter( $snapshots, function ( $row ) use ( $last ) {
			$price = (float) $row['raw_market'];
			if ( $price <= 0 ) {
				return false;
			}
			$known = $last[ (string) $row['card_id'] ] ?? null;
			return null === $known || round( abs( $price - $known ), 2 ) >= max( self::MIN_CHANGE_USD, $known * self::MIN_CHANGE_RATIO );
		} ) );
	}

	/**
	 * Record a batch of snapshots inside a single atomic bulk query.
	 *
	 * Supports both ( $snapshots, $date ) and legacy ( $pdo, $snapshots, $date ).
	 *
	 * @param mixed ...$args Method arguments.
	 * @return int Number of inserted/updated rows.
	 */
	public static function record_batch_snapshots( ...$args ): int {
		global $wpdb;

		if ( count( $args ) >= 1 && isset( $args[0] ) && is_array( $args[0] ) ) {
			$snapshots = (array) $args[0];
			$date      = isset( $args[1] ) ? (string) $args[1] : null;
		} else {
			$snapshots = isset( $args[1] ) ? (array) $args[1] : array();
			$date      = isset( $args[2] ) ? (string) $args[2] : null;
		}

		if ( empty( $snapshots ) ) {
			return 0;
		}

		$table       = self::get_table_name();
		$target_date = ! empty( $date ) ? $date : gmdate( 'Y-m-d' );
		$created_at  = time();
		$count       = 0;

		$chunks = array_chunk( $snapshots, 100 );
		foreach ( $chunks as $chunk ) {
			$placeholders = array();
			$values       = array();

			foreach ( $chunk as $row ) {
				$card_id = (string) ( $row['card_id'] ?? ( $row['id'] ?? '' ) );
				if ( empty( $card_id ) ) {
					continue;
				}

				$placeholders[] = '(%s, %s, %f, %f, %f, %f, %f, %f, %f, %f, %s, %d)';
				$values[]       = $card_id;
				$values[]       = $target_date;
				$values[]       = (float) ( $row['raw_market'] ?? ( $row['market_price'] ?? 0.00 ) );
				$values[]       = (float) ( $row['raw_low'] ?? ( $row['low_price'] ?? 0.00 ) );
				$values[]       = (float) ( $row['raw_mid'] ?? ( $row['mid_price'] ?? 0.00 ) );
				$values[]       = (float) ( $row['raw_high'] ?? ( $row['high_price'] ?? 0.00 ) );
				$values[]       = (float) ( $row['psa_9'] ?? ( $row['psa9_price'] ?? 0.00 ) );
				$values[]       = (float) ( $row['psa_10'] ?? ( $row['psa10_price'] ?? 0.00 ) );
				$values[]       = (float) ( $row['bgs_95'] ?? ( $row['bgs95_price'] ?? 0.00 ) );
				$values[]       = (float) ( $row['cgc_10'] ?? ( $row['cgc10_price'] ?? 0.00 ) );
				$values[]       = (string) ( $row['source'] ?? 'tcgcsv' );
				$values[]       = $created_at;
				$count++;
			}

			if ( empty( $placeholders ) ) {
				continue;
			}

			$sql = "INSERT INTO {$table} (
				card_id, recorded_date, raw_market, raw_low, raw_mid, raw_high,
				psa_9, psa_10, bgs_95, cgc_10, source, created_at
			) VALUES " . implode( ', ', $placeholders ) . "
			ON DUPLICATE KEY UPDATE
				source     = CASE WHEN VALUES(raw_market) > 0 THEN VALUES(source) ELSE source END,
				raw_market = CASE WHEN VALUES(raw_market) > 0 THEN VALUES(raw_market) ELSE raw_market END,
				raw_low    = CASE WHEN VALUES(raw_low) > 0 THEN VALUES(raw_low) ELSE raw_low END,
				raw_mid    = CASE WHEN VALUES(raw_mid) > 0 THEN VALUES(raw_mid) ELSE raw_mid END,
				raw_high   = CASE WHEN VALUES(raw_high) > 0 THEN VALUES(raw_high) ELSE raw_high END,
				psa_9      = CASE WHEN VALUES(psa_9) > 0 THEN VALUES(psa_9) ELSE psa_9 END,
				psa_10     = CASE WHEN VALUES(psa_10) > 0 THEN VALUES(psa_10) ELSE psa_10 END,
				bgs_95     = CASE WHEN VALUES(bgs_95) > 0 THEN VALUES(bgs_95) ELSE bgs_95 END,
				cgc_10     = CASE WHEN VALUES(cgc_10) > 0 THEN VALUES(cgc_10) ELSE cgc_10 END,
				created_at = VALUES(created_at)";

			$wpdb->query( $wpdb->prepare( $sql, $values ) );
		}

		return $count;
	}

	/**
	 * Retrieve chronological price history for a single card.
	 *
	 * Supports both ( $card_id, $days ) and legacy ( $pdo, $card_id, $days ).
	 *
	 * @param mixed ...$args Method arguments.
	 * @return array List of history points.
	 */
	public static function get_card_history( ...$args ): array {
		global $wpdb;

		if ( count( $args ) >= 1 && is_string( $args[0] ) ) {
			$card_id = (string) $args[0];
			$days    = isset( $args[1] ) ? (int) $args[1] : 30;
		} else {
			$card_id = isset( $args[1] ) ? (string) $args[1] : '';
			$days    = isset( $args[2] ) ? (int) $args[2] : 30;
		}

		if ( empty( $card_id ) ) {
			return array();
		}

		$table       = self::get_table_name();
		$days        = max( 1, min( 365, $days ) );
		$cutoff_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

		$sql = $wpdb->prepare(
			"SELECT
				recorded_date AS date,
				raw_market AS rawMarketPrice,
				raw_low AS rawLowPrice,
				raw_high AS rawHighPrice,
				psa_9 AS psa9Price,
				psa_10 AS psa10Price,
				source
			FROM {$table}
			WHERE card_id = %s AND recorded_date >= %s
			ORDER BY recorded_date ASC",
			$card_id,
			$cutoff_date
		);

		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( empty( $rows ) ) {
			return array();
		}

		return array_map( function( $row ) {
			return array(
				'date'           => (string) $row['date'],
				'rawMarketPrice' => (float) $row['rawMarketPrice'],
				'rawLowPrice'    => (float) $row['rawLowPrice'],
				'rawHighPrice'   => (float) $row['rawHighPrice'],
				'psa9Price'      => (float) $row['psa9Price'],
				'psa10Price'     => (float) $row['psa10Price'],
				'source'         => (string) $row['source'],
			);
		}, $rows );
	}

	/**
	 * Compute genuine historical portfolio valuation points from recorded snapshots.
	 *
	 * Supports both ( $items, $days ) and legacy ( $pdo, $items, $days ).
	 *
	 * @param mixed ...$args Method arguments.
	 * @return array List of PerformancePoints formatted for PortfolioSparkline.
	 */
	public static function get_portfolio_history( ...$args ): array {
		global $wpdb;

		if ( count( $args ) >= 1 && is_array( $args[0] ) ) {
			$items = (array) $args[0];
			$days  = isset( $args[1] ) ? (int) $args[1] : 30;
		} else {
			$items = isset( $args[1] ) ? (array) $args[1] : array();
			$days  = isset( $args[2] ) ? (int) $args[2] : 30;
		}

		if ( empty( $items ) ) {
			return array();
		}

		$days        = max( 1, min( 365, $days ) );
		$cutoff_date = gmdate( 'Y-m-d', strtotime( "-{$days} days" ) );

		// Extract card IDs and total cost basis
		$card_map = array();

		foreach ( $items as $item ) {
			$cid = (string) ( $item['card_id'] ?? ( $item['cardId'] ?? '' ) );
			if ( empty( $cid ) ) {
				continue;
			}
			$qty  = max( 1, (int) ( $item['quantity'] ?? 1 ) );
			$cost = (float) ( $item['acquired_price'] ?? ( $item['acquiredPrice'] ?? 0.00 ) );
			$cond = (string) ( $item['condition'] ?? 'NM' );

			// Same factors as the app's CONDITION_MULTIPLIERS, so the chart ends at the value the app shows.
			$cond_multiplier = 1.0;
			if ( 'LP' === $cond ) {
				$cond_multiplier = 0.85;
			} elseif ( 'MP' === $cond ) {
				$cond_multiplier = 0.65;
			} elseif ( 'HP' === $cond ) {
				$cond_multiplier = 0.40;
			} elseif ( 'DMG' === $cond ) {
				$cond_multiplier = 0.20;
			}

			if ( ! isset( $card_map[ $cid ] ) ) {
				$card_map[ $cid ] = array(
					'qty'        => 0,
					'raw_weight' => 0.0,
					'cost'       => 0.0,
				);
			}
			// Each copy keeps its own condition multiplier.
			$card_map[ $cid ]['qty']        += $qty;
			$card_map[ $cid ]['raw_weight'] += ( $qty * $cond_multiplier );
			$card_map[ $cid ]['cost']       += ( $cost * $qty );
		}

		if ( empty( $card_map ) ) {
			return array();
		}

		$table        = self::get_table_name();
		$card_ids     = array_keys( $card_map );
		$by_date      = array(); // date => card_id => [raw_market, psa_10]
		$daily_totals = array();
		$last_price   = array(); // card_id => [raw_market, psa_10], carried forward day by day
		$cost_priced  = array();

		// Query history rows in chunks of 100
		$chunks = array_chunk( $card_ids, 100 );
		foreach ( $chunks as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			$params       = array_merge( $chunk, array( $cutoff_date ) );

			// Only price changes are stored, so a steady card may have its last row before the window.
			$before = $wpdb->get_results( $wpdb->prepare(
				"SELECT h.card_id, h.raw_market, h.psa_10 FROM {$table} h
				 INNER JOIN (
				   SELECT card_id, MAX(recorded_date) AS last_date FROM {$table}
				   WHERE card_id IN ({$placeholders}) AND recorded_date < %s GROUP BY card_id
				 ) l ON l.card_id = h.card_id AND l.last_date = h.recorded_date",
				$params
			), ARRAY_A );
			foreach ( $before ?: array() as $r ) {
				$cid = (string) $r['card_id'];
				if ( isset( $card_map[ $cid ] ) ) {
					$last_price[ $cid ]  = array( (float) $r['raw_market'], (float) $r['psa_10'] );
					$cost_priced[ $cid ] = (float) $card_map[ $cid ]['cost'];
				}
			}

			$sql          = $wpdb->prepare(
				"SELECT card_id, recorded_date, raw_market, psa_10
				 FROM {$table}
				 WHERE card_id IN ({$placeholders}) AND recorded_date >= %s
				 ORDER BY recorded_date ASC",
				$params
			);

			$rows = $wpdb->get_results( $sql, ARRAY_A );
			if ( ! empty( $rows ) ) {
				foreach ( $rows as $r ) {
					$dt  = (string) $r['recorded_date'];
					$cid = (string) $r['card_id'];
					if ( ! isset( $card_map[ $cid ] ) ) {
						continue;
					}
					$by_date[ $dt ][ $cid ] = array( (float) $r['raw_market'], (float) $r['psa_10'] );
				}
			}
		}

		ksort( $by_date );

		// Carry each card's last known prices forward so a date never values
		// only the cards whose group happened to be crawled that day. The cost
		// basis on each date covers the same cards that have a price by then.
		foreach ( $by_date as $dt => $day_rows ) {
			foreach ( $day_rows as $cid => $prices ) {
				$last_price[ $cid ]  = $prices;
				$cost_priced[ $cid ] = (float) $card_map[ $cid ]['cost'];
			}

			$raw_total   = 0.00;
			$psa10_total = 0.00;
			foreach ( $last_price as $cid => $prices ) {
				$cfg          = $card_map[ $cid ];
				$raw_total   += ( $prices[0] * $cfg['raw_weight'] );
				$psa10_total += ( $prices[1] * $cfg['qty'] );
			}

			$daily_totals[ $dt ] = array(
				'raw'   => $raw_total,
				'psa10' => $psa10_total,
				'cost'  => array_sum( $cost_priced ),
			);
		}

		$points      = array();
		$month_names = array( '', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' );

		foreach ( $daily_totals as $date_str => $totals ) {
			$ts    = strtotime( $date_str );
			$m     = (int) gmdate( 'n', $ts );
			$d     = (int) gmdate( 'j', $ts );
			$label = "{$month_names[$m]} {$d}";

			$market_val = round( $totals['raw'], 2 );
			$top_graded = round( $totals['psa10'], 2 );
			$day_cost   = (float) $totals['cost'];
			$gain       = round( $market_val - $day_cost, 2 );
			$roi        = $day_cost > 0 ? round( ( $gain / $day_cost ) * 100, 1 ) : 0.0;

			$points[] = array(
				'date'           => $date_str,
				'label'          => $label,
				'marketValue'    => $market_val,
				'costBasis'      => round( $day_cost, 2 ),
				'unrealizedGain' => $gain,
				'roiPercent'     => $roi,
				'topGradedValue' => $top_graded,
			);
		}

		return $points;
	}

	/**
	 * Prune old daily records by compressing points older than $keep_daily_days to weekly points in MySQL.
	 * Keeps the latest row of each card in each week (YEARWEEK, Sunday-start), so a week
	 * without a Sunday snapshot still keeps one point. Rows newer than the cutoff are untouched.
	 *
	 * Supports both ( $keep_daily_days ) and legacy ( $pdo, $keep_daily_days ).
	 *
	 * @param mixed ...$args Method arguments.
	 * @return int Rows removed.
	 */
	public static function prune_history( ...$args ): int {
		global $wpdb;

		if ( count( $args ) >= 1 && is_int( $args[0] ) ) {
			$keep_daily_days = (int) $args[0];
		} else {
			$keep_daily_days = isset( $args[1] ) ? (int) $args[1] : 90;
		}

		$table       = self::get_table_name();
		$cutoff_date = gmdate( 'Y-m-d', strtotime( "-{$keep_daily_days} days" ) );

		// Delete records older than cutoff except the latest row per card and week.
		$sql = $wpdb->prepare(
			"DELETE h FROM {$table} h
			 LEFT JOIN (
			   SELECT card_id, YEARWEEK(recorded_date, 0) AS wk, MAX(recorded_date) AS keep_date
			   FROM {$table}
			   WHERE recorded_date < %s
			   GROUP BY card_id, YEARWEEK(recorded_date, 0)
			 ) k ON k.card_id = h.card_id
			   AND k.wk = YEARWEEK(h.recorded_date, 0)
			   AND k.keep_date = h.recorded_date
			 WHERE h.recorded_date < %s
			 AND k.keep_date IS NULL",
			$cutoff_date,
			$cutoff_date
		);

		$deleted = $wpdb->query( $sql );
		return false !== $deleted ? (int) $deleted : 0;
	}
}
