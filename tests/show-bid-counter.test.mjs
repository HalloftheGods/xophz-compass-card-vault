/**
 * Card Vault counter amounts and lost races.
 * Zero mock or synthetic data: the stub wpdb only records whether a row was written.
 */

import { describe, it } from '../../xophz-compass/tests/harness/test-framework.mjs';
import { runPhpJson } from '../../xophz-compass/tests/harness/php-executor.mjs';
import assert from 'node:assert';

const CONTAINER_PLUGIN_DIR = '/var/www/html/wp-content/plugins/xophz-compass-card-vault';

const runCounter = (amount, updateReturn = '1') => runPhpJson(`
  define('ARRAY_A', 'ARRAY_A');
  define('MINUTE_IN_SECONDS', 60);
  class Card_Vault_Offer_Mail { public static function notify() {} }
  class Stub_Wpdb {
    public $prefix = 'wp_';
    public $updates = array();
    public $queries = array();
    public function prepare( $q ) { return $q; }
    public function query( $q ) { $this->queries[] = $q; return true; }
    public function get_row() { return array( 'id' => 1, 'collector_user_id' => 2, 'status' => 'pending', 'revision' => 1, 'offer_type' => 'cash', 'bid_code' => '', 'showcase_slug' => '', 'bid_type' => '', 'target_card_summary' => '', 'offer_cash_amount' => 1, 'offer_trade_description' => null, 'counter_amount' => null, 'vendor_name' => '', 'vendor_booth' => '', 'vendor_phone' => '', 'target_item_ids' => null, 'notes' => null, 'created_at' => '' ); }
    public function get_results() { return array(); }
    public function insert() { return 1; }
    public function update( $t, $d ) { $this->updates[] = $d; return ${updateReturn}; }
  }
  $GLOBALS['wpdb'] = new Stub_Wpdb();
  require_once '${CONTAINER_PLUGIN_DIR}/includes/class-card-vault-offers.php';
  $r = Card_Vault_Offers::answer_as_owner( 1, 2, 'countered', ${amount} );
  echo json_encode( array( 'error' => $r instanceof WP_Error ? $r->get_error_code() : null, 'updates' => $GLOBALS['wpdb']->updates, 'end' => end( $GLOBALS['wpdb']->queries ) ) );
`);

describe('Show bid counter amount', () => {
  for (const bad of ['0', '-50', 'NAN', 'INF', "'abc'", 'null', '100000000', 'array( 5 )']) {
    it(`rejects ${bad} without writing`, () => {
      const res = runCounter(bad);
      assert.strictEqual(res.error, 'invalid_counter_amount');
      assert.strictEqual(res.updates.length, 0);
    });
  }
  it('undoes the write and says so when the database fails or someone else was first', () => {
    const failed = runCounter('100', 'false');
    assert.deepStrictEqual([failed.error, failed.end], ['db_error', 'ROLLBACK']);
    const late = runCounter('100', '0');
    assert.deepStrictEqual([late.error, late.end], ['offer_changed', 'ROLLBACK']);
  });
  it('stores a positive amount rounded to cents', () => {
    const res = runCounter('115.456');
    assert.deepStrictEqual([res.error, res.end], [null, 'COMMIT']);
    assert.strictEqual(res.updates[0].counter_amount, 115.46);
  });
});
