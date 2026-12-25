<?php
/**
 * Explicit delete records for the synced collector collection (#6672).
 *
 * A device sends the ids it deleted. The record outlives the row, so another device that
 * still holds the card drops it instead of pushing it back. A delete beats any later edit;
 * only a card restored from a backup after the delete (its restoredAt) comes back.
 *
 * @package    Xophz_Compass_Card_Vault
 * @subpackage Xophz_Compass_Card_Vault/includes
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}

class Card_Vault_Collection_Deletions {

	/** A device that has not synced for longer than this can bring a deleted card back. */
	const RETENTION_DAYS = 365;

	/** Rows written per statement. */
	const BATCH_SIZE = 200;

	/** Length of the item_id column. */
	const MAX_ID_LENGTH = 64;

	/**
	 * Table name for the current site.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'xophz_vault_collector_deletions';
	}

	/**
	 * A client time as UTC with milliseconds, so times from any device compare as text.
	 *
	 * @param mixed $value Client time.
	 * @return string|null Null when it is not a time.
	 */
	public static function normalize_time( $value ) {
		if ( ! is_string( $value ) || '' === trim( $value ) || strlen( $value ) > 40 ) {
			return null;
		}
		try {
			$time = new DateTime( $value, new DateTimeZone( 'UTC' ) );
		} catch ( Exception $e ) {
			return null;
		}
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s.v\Z' );
	}

	/**
	 * Valid records from a push. An entry without a usable id or time is dropped.
	 *
	 * @param array $deletions Client list of { id, deletedAt }.
	 * @return array<string,string> Item id to normalized delete time.
	 */
	public static function sanitize( $deletions ) {
		$clean = array();
		foreach ( $deletions as $entry ) {
			$id   = is_array( $entry ) && isset( $entry['id'] ) && is_string( $entry['id'] ) ? sanitize_text_field( $entry['id'] ) : '';
			$time = is_array( $entry ) && isset( $entry['deletedAt'] ) ? self::normalize_time( $entry['deletedAt'] ) : null;
			if ( '' === $id || strlen( $id ) > self::MAX_ID_LENGTH || null === $time ) {
				continue;
			}
			$clean[ $id ] = isset( $clean[ $id ] ) ? max( $clean[ $id ], $time ) : $time;
		}
		return $clean;
	}

	/**
	 * Every record kept for a user.
	 *
	 * @param int $user_id WordPress User ID.
	 * @return array<string,string> Item id to delete time.
	 */
	public static function get_map( $user_id ) {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT item_id, deleted_at FROM $table WHERE wp_user_id = %d", $user_id ),
			ARRAY_A
		);
		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ (string) $row['item_id'] ] = (string) $row['deleted_at'];
		}
		return $map;
	}

	/**
	 * The records in the shape GET /collector/collection returns.
	 *
	 * @param int $user_id WordPress User ID.
	 * @return array List of { id, deletedAt }.
	 */
	public static function get_list( $user_id ) {
		$list = array();
		foreach ( self::get_map( $user_id ) as $id => $deleted_at ) {
			$list[] = array(
				'id'        => (string) $id,
				'deletedAt' => $deleted_at,
			);
		}
		return $list;
	}

	/**
	 * Store records, keeping the later time for an id already recorded, and drop expired ones.
	 *
	 * @param int                  $user_id   WordPress User ID.
	 * @param array<string,string> $deletions Output of sanitize().
	 * @return bool False when a write failed, so the client must keep its records and retry.
	 */
	public static function record( $user_id, $deletions ) {
		global $wpdb;
		if ( empty( $deletions ) ) {
			return true;
		}
		$table = self::table();
		foreach ( array_chunk( $deletions, self::BATCH_SIZE, true ) as $batch ) {
			$values = array();
			foreach ( $batch as $id => $deleted_at ) {
				array_push( $values, $user_id, (string) $id, $deleted_at );
			}
			$placeholders = implode( ',', array_fill( 0, count( $batch ), '(%d, %s, %s)' ) );
			$written      = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO $table (wp_user_id, item_id, deleted_at) VALUES $placeholders ON DUPLICATE KEY UPDATE deleted_at = GREATEST(deleted_at, VALUES(deleted_at))",
					$values
				)
			);
			if ( false === $written ) {
				return false;
			}
		}
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM $table WHERE wp_user_id = %d AND created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
				$user_id,
				self::RETENTION_DAYS
			)
		);
		return true;
	}

	/**
	 * Drop the record of a card that was restored after it was deleted.
	 *
	 * @param int    $user_id WordPress User ID.
	 * @param string $item_id Item id.
	 */
	public static function forget( $user_id, $item_id ) {
		global $wpdb;
		$wpdb->delete(
			self::table(),
			array(
				'wp_user_id' => $user_id,
				'item_id'    => $item_id,
			),
			array( '%d', '%s' )
		);
	}

	/**
	 * Whether a pushed item was restored from a backup after its delete record.
	 *
	 * @param array  $item       Client item.
	 * @param string $deleted_at Recorded delete time.
	 * @return bool
	 */
	public static function is_restored( $item, $deleted_at ) {
		$restored_at = isset( $item['restoredAt'] ) ? self::normalize_time( $item['restoredAt'] ) : null;
		return null !== $restored_at && $restored_at > $deleted_at;
	}
}
