/**
 * Card Vault Submodule Test Runner
 * Strictly zero em dashes in code, copy, comments, and reports.
 * Zero mock or synthetic data.
 */

import { harness, describe, it, assert } from '../../xophz-compass/tests/harness/test-framework.mjs';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import './card-vault.test.mjs';
import './catalog-cli.test.mjs';
import './catalog-rest.test.mjs';
import './catalog-importer.test.mjs';
import './hookshot-bridge.test.mjs';
import './catalog-db.test.mjs';
import './payout-reversals.test.mjs';
import './consignments-payout.test.mjs';
import './wc-sync.test.mjs';
import './price-history-prune.test.mjs';
import './image-cache.test.mjs';
import './collector-sync.test.mjs';
import './collection-deletions.test.mjs';
import './show-bid-counter.test.mjs';
import './offers.test.mjs';
import './showcase-top-bids.test.mjs';
import './turnstile-token.test.mjs';
import './dealer-hq-clawback.test.mjs';
import './admin-settings.test.mjs';
import './activator-upgrade.test.mjs';
import './service-worker.test.mjs';
import './pwa-manifest.test.mjs';
import './daily-price-refresh.test.mjs';
import './rest-contracts.test.mjs';
import './printing-matcher.test.mjs';
import './price-quotes.test.mjs';

describe('License Entitlements & Quotas (node:test suite)', () => {
  it('passes all license-entitlements.test.mjs assertions', () => {
    const testPath = fileURLToPath(new URL('./license-entitlements.test.mjs', import.meta.url));
    const run = spawnSync(process.execPath, ['--test', testPath], {
      encoding: 'utf8',
      timeout: 30000,
    });
    assert.strictEqual(run.status, 0, `license-entitlements.test.mjs failed:\n${run.stdout}\n${run.stderr}`);
  });
});

const results = await harness.run();
if (results.failed > 0) {
  console.error(`Card Vault Tests FAILED: ${results.failed} failed, ${results.passed} passed.`);
  process.exit(1);
} else {
  console.log(`Card Vault Tests PASSED: ${results.passed} passed.`);
  process.exit(0);
}
