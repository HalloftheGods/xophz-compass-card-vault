/**
 * Printing matcher specs (#8233): an imported card is linked only when exactly one catalog
 * printing fits its set, number, name and variant.
 * Runs the real class under /usr/bin/php. Card facts are real tcgcsv rows.
 * Strictly zero em dashes in code, copy, comments, and reports.
 */

import { describe, it } from '../../xophz-compass/tests/harness/test-framework.mjs';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import assert from 'node:assert';

const PLUGIN_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

function php(body) {
  const code = `<?php
define('ABSPATH', '/tmp/');
require_once '${PLUGIN_ROOT}/includes/class-card-vault-printing-matcher.php';
$groups = array_map(fn($g) => array('groupId' => $g[0], 'name' => $g[1]), array(
  array(604, 'Base Set'), array(1663, 'Base Set (Shadowless)'), array(605, 'Base Set 2'), array(1815, 'XY - Steam Siege'),
  array(1387, 'XY Base Set'), array(1863, 'SM Base Set'), array(23237, 'SV: Scarlet & Violet 151'), array(22873, 'SV01: Scarlet & Violet Base Set'),
  array(1398, 'EX Unseen Forces'), array(1451, 'XY Promos'), array(1418, 'WoTC Promo'), array(1400, 'Black and White'),
  array(3170, 'SWSH12: Silver Tempest'), array(17674, 'SWSH12: Silver Tempest Trainer Gallery')));
function row($id, $gid, $name, $number, $sub) { return array('id' => $id, 'group_id' => $gid, 'name' => $name, 'clean_number' => $number, 'raw_number' => $number, 'sub_type_name' => $sub); }
${body}`;
  return JSON.parse(execFileSync('/usr/bin/php', ['-d', 'display_errors=stderr'], { input: code, encoding: 'utf8' }));
}

const groupsFor = (set, number, variant) =>
  php(`echo json_encode(Card_Vault_Printing_Matcher::resolve_group_ids('${set}', '${number}', '${variant}', $groups));`);

const pick = (rows, name, number, variant) =>
  php(`$r = Card_Vault_Printing_Matcher::pick(array(${rows}), '${name}', '${number}', '${variant}');
    echo json_encode(array($r['status'], array_column($r['rows'], 'id')));`);

const ITEM_FINDER = `row('sh-1st', 1663, 'Item Finder', '74', '1st Edition'), row('sh-unl', 1663, 'Item Finder', '74', 'Unlimited')`;

describe('Printing matcher (#8233)', () => {
  it('finds the TCGplayer set behind a PriceCharting set name', () => {
    assert.deepStrictEqual(groupsFor('Steam Siege', '42', ''), [1815]);
    assert.deepStrictEqual(groupsFor('XY', '1', ''), [1387]);
    assert.deepStrictEqual(groupsFor('Sun & Moon', '1', ''), [1863]);
    assert.deepStrictEqual(groupsFor('151', '6', ''), [23237]);
    assert.deepStrictEqual(groupsFor('Scarlet & Violet', '1', ''), [22873]);
    assert.deepStrictEqual(groupsFor('Unseen Forces', '1', ''), [1398]);
    assert.deepStrictEqual(groupsFor('Black & White', '1', ''), [1400]);
    assert.deepStrictEqual(groupsFor('Japanese Scarlet Ex', '1', ''), []);
  });

  it('keeps Base Set, Base Set 2 and Shadowless apart', () => {
    assert.deepStrictEqual(groupsFor('Base Set', '74', ''), [604]);
    assert.deepStrictEqual(groupsFor('Base Set 2', '74', ''), [605]);
    assert.deepStrictEqual(groupsFor('Base Set', '74', 'Shadowless'), [1663]);
    assert.deepStrictEqual(groupsFor('Base Set', '74', '1st Edition'), [1663]);
  });

  it('uses the number prefix for promos and includes a set\'s trainer gallery', () => {
    assert.deepStrictEqual(groupsFor('Promo', 'XY92', ''), [1451]);
    assert.deepStrictEqual(groupsFor('Promo', '4', ''), [1418]);
    assert.deepStrictEqual(groupsFor('Silver Tempest', 'TG05', ''), [3170, 17674]);
  });

  it('tells 1st Edition from Shadowless', () => {
    assert.deepStrictEqual(pick(ITEM_FINDER, 'Item Finder', '74', '1st Edition'), ['matched', ['sh-1st']]);
    assert.deepStrictEqual(pick(ITEM_FINDER, 'Item Finder', '074', 'Shadowless'), ['matched', ['sh-unl']]);
  });

  it('tells reverse holo from the regular card', () => {
    const rows = `row('n', 1, 'Durant', '9', 'Normal'), row('r', 1, 'Durant', '9', 'Reverse Holofoil')`;
    assert.deepStrictEqual(pick(rows, 'Durant', '9', ''), ['matched', ['n']]);
    assert.deepStrictEqual(pick(rows, 'Durant', '9', 'Reverse Holo'), ['matched', ['r']]);
  });

  it('matches a tagged variant by its tag and ignores a number in parentheses', () => {
    const rows = `row('n', 1, 'Chespin (7)', '7', 'Normal'), row('c', 1, 'Chespin (Cracked Ice)', '7', 'Holofoil')`;
    assert.deepStrictEqual(pick(rows, 'Chespin', '7', ''), ['matched', ['n']]);
    assert.deepStrictEqual(pick(rows, 'Chespin', '7', 'Cracked Ice Holo'), ['matched', ['c']]);
  });

  it('returns the choices instead of guessing', () => {
    const cheeks = `row('red', 1663, 'Pikachu (Red Cheeks)', '58', 'Unlimited'), row('yel', 1663, 'Pikachu (Yellow Cheeks)', '58', 'Unlimited')`;
    assert.deepStrictEqual(pick(cheeks, 'Pikachu', '58', 'Shadowless'), ['ambiguous', ['red', 'yel']]);
    const two = `row('n', 1, 'Pidgey', '5', 'Normal'), row('h', 1, 'Pidgey', '5', 'Holofoil')`;
    assert.deepStrictEqual(pick(two, 'Pidgey', '5', ''), ['ambiguous', ['n', 'h']]);
  });

  it('offers the other printings when the wanted variant is not in the catalog', () => {
    const rows = `row('n', 1, 'Durant', '9', 'Normal')`;
    assert.deepStrictEqual(pick(rows, 'Durant', '9', 'Reverse Holo'), ['ambiguous', ['n']]);
  });

  it('accepts a labelled card when it is the only regular printing of its number', () => {
    const rows = `row('n', 1, 'Leafeon (Team Plasma)', '11', 'Normal'), row('r', 1, 'Leafeon (Team Plasma)', '11', 'Reverse Holofoil')`;
    assert.deepStrictEqual(pick(rows, 'Leafeon', '11', ''), ['matched', ['n']]);
    assert.deepStrictEqual(pick(rows, 'Leafeon', '11', 'Cosmos Holo'), ['ambiguous', ['n', 'r']]);
  });

  it('does not match on the number alone, or without a number', () => {
    const rows = `row('n', 1, 'Durant', '9', 'Normal')`;
    assert.deepStrictEqual(pick(rows, 'Pikachu', '9', ''), ['not_found', []]);
    assert.deepStrictEqual(pick(rows, 'Durant', '', ''), ['ambiguous', ['n']]);
  });
});
