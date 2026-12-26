/**
 * Card Vault Dealer HQ template partial: trade desk settings section.
 * Composed into the CardVaultAdmin template; bindings come from its setup().
 */
export const tradeSettingsTemplate = `
        <!-- SECTION: Trade Desk Settings & Multimodal Grading -->
        <v-sheet v-if="currentSection === 'settings'" color="transparent" class="mb-6">
          <x-card variant="glass" class="pa-6">
            <v-sheet color="transparent" class="d-flex justify-space-between align-center mb-2">
              <h3 class="text-h6 font-weight-bold text-white">Trade Desk Configuration</h3>
              <x-btn
                color="primary"
                size="small"
                :loading="isSavingTradeSettings"
                :disabled="isLoadingTradeSettings || isSavingTradeSettings"
                @click="saveTradeSettings"
              >
                Save Settings
              </x-btn>
            </v-sheet>
            <p class="text-caption text-medium-emphasis mb-6">Default buyout margin multipliers, optical scanning thresholds & WooCommerce inventory synchronization</p>

            <v-alert v-if="tradeSettingsError" type="error" variant="tonal" class="mb-4">
              Trade settings error: {{ tradeSettingsError }}
            </v-alert>

            <v-row>
              <v-col cols="12" md="6">
                <x-card class="pa-4 fill-height" variant="glass">
                  <v-sheet color="transparent" class="d-flex justify-space-between align-center mb-2">
                    <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis">Cash Buyout Rate</span>
                    <x-chip size="x-small" color="primary" variant="tonal">{{ tradeSettings.cashBuyoutRate ?? '...' }}%</x-chip>
                  </v-sheet>
                  <div class="text-h6 font-weight-bold text-white mb-2">TCG Market Cash Baseline</div>
                  <x-text-field
                    v-model.number="tradeSettings.cashBuyoutRate"
                    type="number"
                    min="10"
                    max="100"
                    label="Cash Buyout Percentage (%)"
                    density="compact"
                    variant="outlined"
                    hide-details
                    :disabled="isLoadingTradeSettings || isSavingTradeSettings"
                  />
                  <p class="text-caption text-medium-emphasis mt-2 mb-0">Default cash buyout offer percentage calculated against live TCG market pricing.</p>
                </x-card>
              </v-col>

              <v-col cols="12" md="6">
                <x-card class="pa-4 fill-height" variant="glass">
                  <v-sheet color="transparent" class="d-flex justify-space-between align-center mb-2">
                    <span class="text-caption text-uppercase font-weight-bold text-medium-emphasis">Trade Credit Rate</span>
                    <x-chip size="x-small" color="secondary" variant="tonal">{{ tradeSettings.tradeBuyoutRate ?? '...' }}%</x-chip>
                  </v-sheet>
                  <div class="text-h6 font-weight-bold text-white mb-2">Store Credit Multiplier</div>
                  <x-text-field
                    v-model.number="tradeSettings.tradeBuyoutRate"
                    type="number"
                    min="10"
                    max="100"
                    label="Trade Credit Percentage (%)"
                    density="compact"
                    variant="outlined"
                    hide-details
                    :disabled="isLoadingTradeSettings || isSavingTradeSettings"
                  />
                  <p class="text-caption text-medium-emphasis mt-2 mb-0">Higher trade-in value awarded when customers exchange cards for store merchandise.</p>
                </x-card>
              </v-col>

              <v-col cols="12" class="mt-4">
                <x-card class="pa-4" variant="glass">
                  <v-sheet color="transparent" class="d-flex justify-space-between align-center">
                    <v-sheet color="transparent">
                      <div class="font-weight-bold text-white">WooCommerce Product Sync & Auto-Delist</div>
                      <div class="text-caption text-medium-emphasis">Automatically archive or delist WooCommerce items when physical POS transactions deplete stock to zero.</div>
                    </v-sheet>
                    <v-switch
                      v-model="tradeSettings.autoDelistSync"
                      color="primary"
                      hide-details
                      density="compact"
                      :disabled="isLoadingTradeSettings || isSavingTradeSettings"
                      @update:model-value="saveTradeSettings"
                    />
                  </v-sheet>
                </x-card>
              </v-col>
            </v-row>
          </x-card>
        </v-sheet>
`;
