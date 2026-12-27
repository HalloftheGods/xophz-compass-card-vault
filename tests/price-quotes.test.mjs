/**
 * Price quote specs (#8236): other price sources add quotes through one filter, and only
 * complete quotes for cards that were asked for reach the app.
 * Strictly zero em dashes in code, copy, comments, and reports.
 */

import { describe, it } from '../../xophz-compass/tests/harness/test-framework.mjs';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import assert from 'node:assert';

const PLUGIN_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

function attach(filterReturn) {
  const code = `<?php
define('ABSPATH', '/tmp/');
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function sanitize_key($s) { return strtolower(preg_replace('/[^a-z0-9_-]/i', '', $s)); }
function apply_filters($hook, $value, $ids) { return ${filterReturn}; }
require_once '${PLUGIN_ROOT}/includes/class-card-vault-price-quotes.php';
echo json_encode(Card_Vault_Price_Quotes::attach(array('tcg-1' => array('id' => 'tcg-1', 'rawMarketPrice' => 10.0), '107' => array('id' => 'tcg-1', 'rawMarketPrice' => 10.0))));`;
  return JSON.parse(execFileSync('/usr/bin/php', ['-d', 'display_errors=stderr'], { input: code, encoding: 'utf8' }));
}

describe('Price quotes (#8236)', () => {
  it('leaves prices unchanged when no other source is connected', () => {
    assert.deepStrictEqual(attach('$value')['tcg-1'], { id: 'tcg-1', rawMarketPrice: 10 });
  });

  it('adds a source price to every row of the card, apart from the market price', () => {
    const rows = attach(`'card_vault_price_quotes' === $hook && $ids === array('tcg-1')
      ? array('tcg-1' => array(array('source' => 'sold-data', 'label' => 'Sold data', 'price' => '12.50', 'updatedAt' => '2026-12-27T00:00:00Z'))) : $value`);
    const quote = { source: 'sold-data', label: 'Sold data', price: 12.5, updatedAt: '2026-12-27T00:00:00Z' };
    assert.deepStrictEqual(rows['tcg-1'].quotes, [quote]);
    assert.deepStrictEqual(rows['107'].quotes, [quote]);
    assert.strictEqual(rows['tcg-1'].rawMarketPrice, 10);
  });

  it('drops quotes without a source, a price or a date, and a broken filter result', () => {
    const rows = attach(`array('tcg-1' => array(
      array('label' => 'No source', 'price' => 5, 'updatedAt' => '2026-12-27T00:00:00Z'),
      array('source' => 'a', 'price' => 0, 'updatedAt' => '2026-12-27T00:00:00Z'),
      array('source' => 'b', 'price' => 5), 'text'))`);
    assert.strictEqual(rows['tcg-1'].quotes, undefined);
    assert.strictEqual(attach('null')['tcg-1'].quotes, undefined);
  });
});
