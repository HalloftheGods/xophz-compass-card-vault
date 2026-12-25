/**
 * Explicit delete records in the collector sync (#6672).
 * The stub wpdb keeps rows in memory and answers only the statements the sync sends.
 * Zero em dashes: hyphens or colons only.
 */

import { describe, it } from '../../xophz-compass/tests/harness/test-framework.mjs';
import { runPhpJson } from '../../xophz-compass/tests/harness/php-executor.mjs';
import assert from 'node:assert';

const DIR = '/var/www/html/wp-content/plugins/xophz-compass-card-vault';

const PRELUDE = `
  if ( ! defined( 'ARRAY_A' ) ) { define( 'ARRAY_A', 'ARRAY_A' ); }
  if ( ! function_exists( 'sanitize_textarea_field' ) ) { function sanitize_textarea_field( $s ) { return trim( (string) $s ); } }
  class Memory_Wpdb {
    public $prefix = 'wp_'; public $items = array(); public $gone = array(); public $fail = false;
    public function prepare( $q, ...$a ) { return array( $q, count( $a ) === 1 && is_array( $a[0] ) ? $a[0] : $a ); }
    public function get_col( $q ) { return array_keys( $this->items ); }
    public function get_results( $q, $o = null ) {
      $out = array();
      foreach ( $this->gone as $id => $t ) { $out[] = array( 'item_id' => $id, 'deleted_at' => $t ); }
      return $out;
    }
    public function insert( $t, $d, $f = null ) { $this->items[ $d['item_id'] ] = $d; return 1; }
    public function update( $t, $d, $w, $f = null, $wf = null ) { $this->items[ $w['item_id'] ] = $d; return 1; }
    public function delete( $t, $w, $f = null ) { unset( $this->gone[ $w['item_id'] ] ); return 1; }
    public function query( $q ) {
      if ( $this->fail ) { return false; }
      list( $sql, $args ) = $q;
      if ( 0 === strpos( $sql, 'INSERT INTO wp_xophz_vault_collector_deletions' ) ) {
        foreach ( array_chunk( $args, 3 ) as $r ) { $this->gone[ $r[1] ] = max( $r[2], $this->gone[ $r[1] ] ?? '' ); }
      } elseif ( false !== strpos( $sql, 'item_id IN' ) ) {
        foreach ( array_slice( $args, 1 ) as $id ) { unset( $this->items[ $id ] ); }
      }
      return 1;
    }
  }
  $db = $GLOBALS['wpdb'] = new Memory_Wpdb();
  require_once '${DIR}/includes/class-card-vault-collection-deletions.php';
  require_once '${DIR}/includes/class-card-vault-community.php';
  function card( $id, $extra = array() ) { return array_merge( array( 'id' => $id, 'card' => array( 'id' => $id, 'name' => $id ), 'lastModified' => '2026-12-20T00:00:00.000Z' ), $extra ); }
  function push( $items, $deletions = null ) { return Card_Vault_Community::sync_collector_items( 7, $items, false, $deletions ); }
  function gone( $id, $at = '2026-12-24T10:00:00.000Z' ) { return array( 'id' => $id, 'deletedAt' => $at ); }
  function ids() { $k = array_keys( $GLOBALS['wpdb']->items ); sort( $k ); return $k; }
`;

const run = (body) => runPhpJson(`${PRELUDE} ${body}`);

describe('Collector sync delete records (#6672)', () => {
  it('a push with delete records removes only the recorded cards', () => {
    assert.deepStrictEqual(run(`push( array( card('a'), card('b'), card('c') ), array() );
      push( array( card('a') ), array( gone('b') ) ); echo json_encode( ids() );`), ['a', 'c']);
  });

  it('a push without the field still treats missing cards as deleted, as older apps expect', () => {
    assert.deepStrictEqual(run(`push( array( card('a'), card('b') ) ); push( array( card('a') ) );
      echo json_encode( array( ids(), count( $db->gone ) ) );`), [['a'], 0]);
  });

  it('an empty push deletes the last card when it is recorded, and nothing when it is not', () => {
    assert.deepStrictEqual(run(`push( array( card('a') ), array() );
      $none = push( array(), array() ); $kept = ids();
      $last = push( array(), array( gone('a') ) ); echo json_encode( array( $none, $kept, $last, ids() ) );`), [true, ['a'], true, []]);
  });

  it('a deleted card stays deleted when any device pushes it again, even edited later', () => {
    assert.deepStrictEqual(run(`push( array( card('a'), card('b') ), array() ); push( array( card('b') ), array( gone('a') ) );
      $later = card( 'a', array( 'lastModified' => '2026-12-25T00:00:00.000Z' ) );
      push( array( $later, card('b') ), array() ); $new_app = ids();
      push( array( $later, card('b') ) ); echo json_encode( array( $new_app, ids() ) );`), [['b'], ['b']]);
  });

  it('a card restored after the delete comes back, one restored before it does not', () => {
    assert.deepStrictEqual(run(`push( array(), array( gone('a'), gone('b') ) );
      push( array( card( 'a', array( 'restoredAt' => '2026-12-24T10:00:00.001Z' ) ), card( 'b', array( 'restoredAt' => '2026-12-24T09:59:59.000Z' ) ) ), array() );
      echo json_encode( array( ids(), array_keys( $db->gone ) ) );`), [['a'], ['b']]);
  });

  it('delete times from other time zones compare correctly and the later one is kept', () => {
    assert.strictEqual(run(`push( array(), array( gone( 'a', '2026-12-24T10:00:00.000Z' ) ) );
      push( array(), array( gone( 'a', '2026-12-24T05:00:00-07:00' ) ) ); echo json_encode( $db->gone['a'] );`), '2026-12-24T12:00:00.000Z');
  });

  it('entries without a usable id or time are ignored', () => {
    assert.deepStrictEqual(run(`push( array( card('a') ), array() );
      push( array( card('a') ), array( 'a', array( 'id' => 'a' ), gone( 'a', 'nonsense' ), gone( '' ), gone( str_repeat( 'x', 65 ) ) ) );
      echo json_encode( array( ids(), count( $db->gone ) ) );`), [['a'], 0]);
  });

  it('a push whose records cannot be stored is refused and changes nothing', () => {
    assert.deepStrictEqual(run(`push( array( card('a') ), array() ); $db->fail = true;
      $ok = push( array( card('z') ), array( gone('a') ) ); echo json_encode( array( $ok, ids() ) );`), [false, ['a']]);
  });

  it('a push with more records than the cap is refused', () => {
    assert.strictEqual(run(`$many = array(); for ( $i = 0; $i < 5001; $i++ ) { $many[] = gone( 'i' . $i ); }
      echo json_encode( push( array(), $many ) );`), false);
  });

  it('get_list returns the records for the app', () => {
    assert.deepStrictEqual(run(`push( array(), array( gone('a') ) );
      echo json_encode( Card_Vault_Collection_Deletions::get_list( 7 ) );`), [{ id: 'a', deletedAt: '2026-12-24T10:00:00.000Z' }]);
  });
});
