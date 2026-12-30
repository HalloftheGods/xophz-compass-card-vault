/**
 * Offers from a shared showcase, end to end on the local WordPress database: sending, answering
 * from both sides, privacy and emails. The script makes its own temporary owner and cards and
 * removes everything it wrote. Emails are caught before they leave.
 */

import { describe, it } from '../../xophz-compass/tests/harness/test-framework.mjs';
import { runPhpJson } from '../../xophz-compass/tests/harness/php-executor.mjs';
import assert from 'node:assert';

const run = () => runPhpJson(`
  global $wpdb;
  $mails = array();
  add_filter( 'pre_wp_mail', function ( $x, $m ) use ( &$mails ) { $mails[] = array( 'to' => implode( ',', (array) $m['to'] ), 'subject' => $m['subject'], 'body' => $m['message'] ); return empty( $GLOBALS['mail_down'] ); }, 10, 2 );
  $login = 'cvtest' . strtolower( wp_generate_password( 8, false ) );
  $_SERVER['REMOTE_ADDR'] = $login;
  $owner = wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'user_email' => "$login@example.com", 'display_name' => 'Owner & Co' ) );
  $items = $wpdb->prefix . 'xophz_vault_collector_items';
  $bids  = $wpdb->prefix . 'xophz_vault_show_bids';
  $moves = $wpdb->prefix . 'xophz_vault_show_bid_moves';
  $out   = array();
  $code  = fn( $r ) => is_wp_error( $r ) ? $r->get_error_code() : 'ok';
  $fresh = function () use ( &$login ) { static $n = 0; $_SERVER['REMOTE_ADDR'] = $login . ( ++$n ); };
  try {
    foreach ( array( 'a' => 1, 'b' => 1, 'hidden' => 0 ) as $id => $public ) {
      $wpdb->insert( $items, array( 'wp_user_id' => $owner, 'item_id' => "$login-$id", 'card_id' => $id, 'card_name' => "Card $id", 'quantity' => 2, 'market_price' => 10, 'is_public_showcase' => $public, 'card_payload' => wp_json_encode( array( 'smallImageUrl' => 'https://example.com/a.jpg' ) ) ) );
      $out['seed_error'] = $wpdb->last_error;
    }
    $catalog = Card_Vault_Catalog_DB::get_table_name();
    $trade   = $wpdb->get_row( "SELECT * FROM $catalog WHERE market_price > 0 LIMIT 1", ARRAY_A );
    $base    = array( 'showcaseSlug' => $login, 'vendorName' => 'Sam', 'contactEmail' => 'sam@example.com', 'bidType' => 'one_each', 'targetItemIds' => array( "$login-a", "$login-b" ), 'targetCardSummary' => 'Lies', 'offerType' => 'cash', 'offerCashAmount' => 15.5 );
    $send    = function ( $over = array() ) use ( $base, $fresh ) { $fresh(); return Card_Vault_Offers::submit( array_merge( $base, $over ) ); };

    $out['refused'] = array(
      'private card' => $code( $send( array( 'targetItemIds' => array( "$login-a", "$login-hidden" ) ) ) ),
      'no cards'     => $code( $send( array( 'targetItemIds' => array() ) ) ),
      'no cash'      => $code( $send( array( 'offerCashAmount' => 0 ) ) ),
      'bad type'     => $code( $send( array( 'offerType' => 'gold' ) ) ),
      'bad trade'    => $code( $send( array( 'offerType' => 'trade', 'tradeCardIds' => array( 'no-such-card' ) ) ) ),
    );
    $out['mails_after_refusals'] = count( $mails );

    $sent = $send();
    $key  = $sent['offerKey'];
    $view = Card_Vault_Offers::view_as_buyer( $sent['bidCode'], $key );
    $out['view'] = $view;
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $bids WHERE id = %d", $sent['id'] ), ARRAY_A );
    $out['key_in_database'] = false !== strpos( wp_json_encode( $row ), $key );
    $out['strangers'] = array( $code( Card_Vault_Offers::view_as_buyer( $sent['bidCode'], str_repeat( '0', 64 ) ) ), $code( Card_Vault_Offers::view_as_buyer( 'BID-NOSUCH', $key ) ), $code( Card_Vault_Offers::view_as_buyer( $sent['bidCode'], '' ) ) );
    $out['other_owner'] = $code( Card_Vault_Offers::answer_as_owner( $sent['id'], $owner + 100000, 'accepted' ) );

    $buyer = fn( $action, $amount, $rev ) => Card_Vault_Offers::answer_as_buyer( $sent['bidCode'], $key, $action, $amount, $rev );
    $own   = fn( $action, $amount = null, $rev = null ) => Card_Vault_Offers::answer_as_owner( $sent['id'], $owner, $action, $amount, $rev );
    $out['buyer_out_of_turn'] = $code( $buyer( 'accepted', null, 1 ) );
    $out['owner_counter']  = $code( $own( 'countered', 20, 1 ) );
    $out['owner_twice']    = $code( $own( 'accepted' ) );
    $out['buyer_withdraw_late'] = $code( $buyer( 'withdrawn', null, 2 ) );
    $out['buyer_stale']    = $code( $buyer( 'accepted', null, 1 ) );
    $counter = $buyer( 'countered', 18, 2 );
    $out['after_buyer_counter'] = array( $counter['status'], $counter['offerCashAmount'], $counter['counterAmount'], $counter['revision'] );
    $out['owner_stale']    = $code( $own( 'accepted', null, 1 ) );
    $own( 'countered', 19, 3 );
    $done = $buyer( 'accepted', null, 4 );
    $out['done'] = array( $done['status'], $done['counterAmount'], array_map( fn( $m ) => array( $m['by'], $m['action'], $m['amount'] ), $done['moves'] ) );
    $out['after_done'] = array( $code( $own( 'declined' ) ), $code( $buyer( 'withdrawn', null, 5 ) ) );
    $out['board'] = Card_Vault_Offers::list_for_owner( $owner )[0];
    $out['mails'] = $mails;
    $out['key']   = $key;

    $mails = array();
    $GLOBALS['mail_down'] = true;
    $swap = $send( array( 'offerType' => 'trade', 'offerCashAmount' => 0, 'tradeCardIds' => array( $trade['id'] ), 'contactEmail' => '', 'vendorPhone' => '520 555 0100' ) );
    $out['mail_down_still_saved'] = $code( Card_Vault_Offers::view_as_buyer( $swap['bidCode'], $swap['offerKey'] ) );
    $GLOBALS['mail_down'] = false;
    $seen = Card_Vault_Offers::view_as_buyer( $swap['bidCode'], $swap['offerKey'] );
    $out['trade'] = array( 'card' => $seen['tradeCards'][0], 'real' => array( $trade['name'], (float) $trade['market_price'] ) );
    $before = count( $mails );
    Card_Vault_Offers::answer_as_owner( $swap['id'], $owner, 'countered', 5 );
    $out['mails_without_address'] = count( $mails ) - $before;
    $sweet = Card_Vault_Offers::answer_as_buyer( $swap['bidCode'], $swap['offerKey'], 'countered', 4, 2 );
    $out['trade_with_cash'] = array( $sweet['offerType'], $sweet['offerCashAmount'], count( $sweet['tradeCards'] ) );

    Card_Vault_Offer_Mail::set_for( $owner, false );
    $mails = array();
    $whole = $send( array( 'bidType' => 'whole_collection', 'targetItemIds' => array( 'x' ) ) );
    $out['mails_when_off'] = count( $mails );
    $all = Card_Vault_Offers::view_as_buyer( $whole['bidCode'], $whole['offerKey'] );
    $out['whole'] = array( $all['cardCount'], $all['targetCardSummary'] );
    $gone = Card_Vault_Offers::answer_as_buyer( $whole['bidCode'], $whole['offerKey'], 'withdrawn', null, 1 );
    $out['withdrawn'] = array( $gone['status'], $code( Card_Vault_Offers::answer_as_owner( $whole['id'], $owner, 'accepted' ) ) );

    $wpdb->update( $bids, array( 'offer_key_hash' => null, 'offer_key_seed' => null ), array( 'id' => $whole['id'] ) );
    $out['old_offer'] = $code( Card_Vault_Offers::view_as_buyer( $whole['bidCode'], '' ) );

    $_SERVER['REMOTE_ADDR'] = $login . 'same';
    $tries = array();
    for ( $i = 0; $i < 6; $i++ ) { $tries[] = $code( Card_Vault_Offers::submit( $base ) ); }
    $out['limit'] = $tries;

    $ask = function ( $method, $path, $body = array() ) { $r = new WP_REST_Request( $method, "/xophz-card-vault/v1$path" ); $r->set_header( 'Content-Type', 'application/json' ); $r->set_body( wp_json_encode( $body ) ); $res = rest_do_request( $r ); return array( $res->get_status(), $res->get_data() ); };
    wp_set_current_user( 0 );
    $out['rest'] = array(
      'view'       => $ask( 'POST', '/offers/view', array( 'code' => $sent['bidCode'], 'key' => $key ) )[0],
      'wrong key'  => $ask( 'POST', '/offers/view', array( 'code' => $sent['bidCode'], 'key' => array( 'x' ) ) )[0],
      'guest list' => $ask( 'GET', '/collector/bids' )[0],
      'guest act'  => $ask( 'POST', "/collector/bids/{$sent['id']}/action", array( 'action' => 'accepted' ) )[0],
    );
    wp_set_current_user( $owner );
    $out['rest']['emails'] = array( $ask( 'GET', '/collector/offer-emails' )[1]['data'], $ask( 'POST', '/collector/offer-emails', array( 'isOn' => true ) )[1]['data'] );
    $out['rest']['list'] = $ask( 'GET', '/collector/bids' )[0];
  } finally {
    $wpdb->query( $wpdb->prepare( "DELETE m FROM $moves m JOIN $bids b ON b.id = m.bid_id WHERE b.collector_user_id = %d", $owner ) );
    $wpdb->delete( $bids, array( 'collector_user_id' => $owner ) );
    $wpdb->delete( $items, array( 'wp_user_id' => $owner ) );
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user( $owner );
  }
  echo json_encode( $out );
`, { loadWp: true, timeoutMs: 45000 });

describe('Offers from a shared showcase', () => {
  let out;
  it('runs on the local database', () => {
    out = run();
    assert.strictEqual(out.seed_error, '');
  });
  it('checks cards, amounts and trade cards itself', () => {
    assert.deepStrictEqual(out.refused, { 'private card': 'cards_gone', 'no cards': 'no_cards', 'no cash': 'invalid_amount', 'bad type': 'invalid_offer_type', 'bad trade': 'unknown_trade_card' });
    assert.strictEqual(out.mails_after_refusals, 0);
    assert.deepStrictEqual([out.trade.card.name, out.trade.card.price], out.trade.real);
  });
  it('shows the buyer the offer and nobody else', () => {
    assert.deepStrictEqual([out.view.status, out.view.offerCashAmount, out.view.cards.length, out.view.ownerName], ['pending', 15.5, 2, 'Owner & Co']);
    assert.strictEqual(out.view.targetCardSummary, 'Card a, Card b');
    assert.strictEqual(out.key_in_database, false);
    assert.deepStrictEqual(out.strangers, ['offer_not_found', 'offer_not_found', 'offer_not_found']);
    assert.strictEqual(out.other_owner, 'not_found');
    assert.strictEqual(out.old_offer, 'offer_not_found');
    assert.ok(!JSON.stringify(out.view).includes('sam@example.com'));
  });
  it('takes turns, and refuses an answer to something that changed', () => {
    assert.strictEqual(out.buyer_out_of_turn, 'not_your_turn');
    assert.strictEqual(out.owner_counter, 'ok');
    assert.strictEqual(out.owner_twice, 'not_your_turn');
    assert.strictEqual(out.buyer_withdraw_late, 'not_your_turn');
    assert.strictEqual(out.buyer_stale, 'offer_changed');
    assert.deepStrictEqual(out.after_buyer_counter, ['pending', 18, null, 3]);
    assert.strictEqual(out.owner_stale, 'offer_changed');
  });
  it('closes the deal at the last amount and keeps every move', () => {
    assert.deepStrictEqual(out.done, ['accepted', 19, [['buyer', 'offered', 15.5], ['owner', 'countered', 20], ['buyer', 'countered', 18], ['owner', 'countered', 19], ['buyer', 'accepted', null]]]);
    assert.deepStrictEqual(out.after_done, ['offer_finished', 'offer_finished']);
    assert.match(out.board.createdAt, /T.*Z$/);
    assert.deepStrictEqual([out.board.contactEmail, out.board.moves.length, out.board.hasOfferPage], ['sam@example.com', 5, true]);
  });
  it('keeps trade cards in the deal when cash is asked on top', () => {
    assert.deepStrictEqual(out.trade_with_cash, ['cash_and_trade', 4, 1]);
  });
  it('names every public card for a whole collection, whatever the browser sent', () => {
    assert.deepStrictEqual(out.whole, [2, 'Whole collection (4 cards)']);
    assert.deepStrictEqual(out.withdrawn, ['withdrawn', 'offer_finished']);
  });
  it('emails the owner about offers, counters and acceptance, and the buyer about answers', () => {
    assert.deepStrictEqual(out.mails.map(({ subject }) => subject), [
      'Sam offers $15.50 cash', 'Owner & Co countered your offer', 'Sam countered with $18.00 cash', 'Owner & Co countered your offer', 'Sam accepted: $19.00 cash',
    ]);
    const [toOwner, toBuyer] = out.mails;
    assert.match(toOwner.body, /card-vault\/#\/bid-board/);
    assert.match(toOwner.body, /sam@example\.com/);
    assert.strictEqual(toBuyer.to, 'sam@example.com');
    assert.ok(toBuyer.body.includes(`/offer/${out.view.bidCode}/${out.key}`));
    assert.ok(out.mails.filter(({ to }) => to !== 'sam@example.com').every(({ body }) => !body.includes(out.key)));
  });
  it('never loses an offer to a failed email, and stays quiet when told to', () => {
    assert.strictEqual(out.mail_down_still_saved, 'ok');
    assert.strictEqual(out.mails_without_address, 0);
    assert.strictEqual(out.mails_when_off, 0);
  });
  it('limits offers from one address and guards the owner routes', () => {
    assert.deepStrictEqual(out.limit, ['ok', 'ok', 'ok', 'ok', 'ok', 'bid_rate_limited']);
    assert.deepStrictEqual(out.rest, { view: 200, 'wrong key': 404, 'guest list': 401, 'guest act': 401, emails: [{ isOn: false }, { isOn: true }], list: 200 });
  });
});
