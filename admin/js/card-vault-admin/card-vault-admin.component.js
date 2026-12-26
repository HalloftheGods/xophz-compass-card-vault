/**
 * CardVaultAdmin: the Compass admin view for Dealer HQ, Consignors, Payouts Ledger and Settings.
 * setup() composes the domain composables in this folder; the template lives in
 * card-vault-admin.template.js. Loaded on demand by admin/js/card-vault-admin.js.
 */
import { cardVaultAdminTemplate } from "./card-vault-admin.template.js";
import { cardVaultRequest } from "./card-vault-rest.js";
import { useCardVaultToast } from "./use-card-vault-toast.js";
import { useDealerData } from "./use-dealer-data.js";
import { formatUsd } from "./format-usd.js";
import { usePayoutLedger } from "./use-payout-ledger.js";
import { useConsignorForm } from "./use-consignor-form.js";
import { useOpticalScan } from "./use-optical-scan.js";

const { defineComponent, ref, computed, onMounted, watch } = window.Compass.Vue;

const emptyTradeSettings = () => ({
  cashBuyoutRate: null,
  tradeBuyoutRate: null,
  autoDelistSync: true,
  defaultSplitRate: null
});

const extractTradeSettings = (res) => {
  const hasDataEnvelope = Boolean(res?.data) && typeof res.data === "object";
  const payload = hasDataEnvelope ? res.data : res;
  const isInvalidPayload = !payload || typeof payload !== "object";
  if (isInvalidPayload) return null;
  return {
    cashBuyoutRate: typeof payload.cashBuyoutRate === "number" ? payload.cashBuyoutRate : null,
    tradeBuyoutRate: typeof payload.tradeBuyoutRate === "number" ? payload.tradeBuyoutRate : null,
    autoDelistSync: typeof payload.autoDelistSync === "boolean" ? payload.autoDelistSync : true,
    defaultSplitRate: typeof payload.defaultSplitRate === "number" ? payload.defaultSplitRate : null
  };
};

export const CardVaultAdmin = defineComponent({
  name: "CardVaultAdmin",
  props: {
    context: {
      type: Object,
      default: () => ({})
    }
  },
  setup(props) {
    const activeTab = ref(props.context?.subPath || "overview");
    const currentSection = computed(() => props.context?.subPath || "overview");
    const tradeSettings = ref(emptyTradeSettings());
    const isLoadingTradeSettings = ref(false);
    const isSavingTradeSettings = ref(false);
    const tradeSettingsError = ref("");

    const { notify, ...toast } = useCardVaultToast();
    const dealer = useDealerData(props, notify);
    const hasConsignors = computed(() => dealer.consignors.value.length > 0);
    const ledger = usePayoutLedger(props, dealer.payouts, notify, dealer.fetchAllData);
    const consignorForm = useConsignorForm(props, notify, dealer.fetchAllData);
    const scan = useOpticalScan(props, notify);

    const loadTradeSettings = async () => {
      isLoadingTradeSettings.value = true;
      tradeSettingsError.value = "";
      try {
        const res = await cardVaultRequest(props.context, "GET", "/settings/trade");
        const parsed = extractTradeSettings(res);
        if (parsed) {
          tradeSettings.value = parsed;
        }
      } catch (err) {
        tradeSettingsError.value = err?.message || "unknown error";
        notify(`Could not load trade settings: ${tradeSettingsError.value}`);
      } finally {
        isLoadingTradeSettings.value = false;
      }
    };

    const saveTradeSettings = async () => {
      const previous = { ...tradeSettings.value };
      const payload = {
        cashBuyoutRate: tradeSettings.value.cashBuyoutRate,
        tradeBuyoutRate: tradeSettings.value.tradeBuyoutRate,
        autoDelistSync: Boolean(tradeSettings.value.autoDelistSync)
      };

      isSavingTradeSettings.value = true;
      tradeSettingsError.value = "";
      try {
        const res = await cardVaultRequest(props.context, "POST", "/settings/trade", payload);
        const parsed = extractTradeSettings(res);
        if (parsed) {
          tradeSettings.value = parsed;
        }
        notify("Trade desk settings saved.");
      } catch (err) {
        tradeSettings.value = previous;
        tradeSettingsError.value = err?.message || "unknown error";
        notify(`Could not save trade settings: ${tradeSettingsError.value}`);
      } finally {
        isSavingTradeSettings.value = false;
      }
    };

    const launchPosApp = () => {
      const slug = props.context?.manifest?.slug || "card-vault";
      window.open(`/${slug}`, "_blank");
    };

    watch(
      () => props.context?.subPath,
      (newPath) => {
        activeTab.value = newPath || "overview";
      }
    );

    onMounted(() => {
      void dealer.fetchAllData();
      void loadTradeSettings();
    });

    return {
      activeTab,
      currentSection,
      tradeSettings,
      isLoadingTradeSettings,
      isSavingTradeSettings,
      tradeSettingsError,
      loadTradeSettings,
      saveTradeSettings,
      hasConsignors,
      launchPosApp,
      formatUsd,
      ...toast,
      ...dealer,
      ...ledger,
      ...consignorForm,
      ...scan
    };
  },
  template: cardVaultAdminTemplate
});
