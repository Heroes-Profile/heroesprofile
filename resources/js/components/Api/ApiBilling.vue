<template>
  <!-- As the Account page: 60px under the nav, then the cards in one column -->
  <div class="md:pt-[3.75rem] pb-16">
    <!-- On the cards' column, so the title starts where they do -->
    <div class="max-w-[75rem] mx-auto">
      <page-heading :subheading="infoText" heading="Billing"></page-heading>
    </div>

    <div class="max-w-[75rem] mx-auto mt-2 px-4 md:px-8 flex flex-col gap-6">
      <div v-if="error" class="bg-red/20 text-white rounded px-4 py-3">{{ error }}</div>
      <div v-if="notice" class="bg-teal/20 text-white rounded px-4 py-3">{{ notice }}</div>

      <div v-if="subscriptionissue" class="bg-surface rounded-panel p-4 md:p-8 border-l-4 border-red">
        <p class="text-sm">
          <strong>{{ $t('Your API key is being refused.') }}</strong>
          {{ subscriptionissue }}
        </p>
      </div>

      <div v-if="servesfixtures" class="bg-surface rounded-panel p-4 md:p-8 border-l-4 border-yellow">
        <p class="text-sm">
          <strong>{{ $t('Your API calls are returning example data.') }}</strong>
          {{ $t('Subscribing does not change that on its own — live data is switched on from your') }}
          <a href="/Api/Account" class="link-text hover:text-lteal">{{ $t('account page') }}</a>{{ $t('. Responses carry') }} <code class="text-lteal">X-HP-Data-Source: fixture</code> {{ $t('while this is the case.') }}
        </p>
      </div>

      <div v-if="!twitchlive" class="bg-surface rounded-panel p-4 md:p-8 border-l-4 border-yellow">
        <p class="text-sm">
          <strong>{{ $t('The Twitch extension is not live yet.') }}</strong>
          {{ $t('It is waiting on review by Twitch. Please do not subscribe just for the extension until we announce it, or until its settings appear on your') }}
          <a href="/Api/Account" class="link-text hover:text-lteal">{{ $t('account page') }}</a>{{ $t('. Once it is live it comes with a free trial, so you can try it there before paying.') }}
        </p>
      </div>

      <div class="bg-surface rounded-panel p-4 md:p-8">
        <h2 class="text-3xl font-bold mb-5">{{ $t('Payment Method') }}</h2>

        <div v-if="card && !showCardForm" class="flex flex-wrap items-center gap-4">
          <!-- Link and other wallets have no last four -->
          <span class="capitalize">{{ card.last_four ? $t(':brand ending :last_four', { brand: cardBrand, last_four: card.last_four }) : cardBrand }}</span>
          <custom-button @click="startCardUpdate" :text="'Update Card'" :alt="'Update card'" :size="'small'" :ignoreclick="true"></custom-button>
        </div>

        <div v-show="showCardForm">
          <div ref="paymentElement" class="mb-4"></div>
          <div ref="addressElement" class="mb-4"></div>

          <div class="flex flex-wrap gap-2">
            <button
              :disabled="savingCard || !cardFormReady"
              @click="saveCard"
              class="btn bg-blue hover:bg-lblue disabled:opacity-60"
            >
              <span class="btn-label">{{ savingCard ? $t('Saving…') : $t('Save Card') }}</span>
            </button>
            <custom-button v-if="card" @click="showCardForm = false" :text="'Cancel'" :alt="'Cancel'" :size="'small'" :ignoreclick="true"></custom-button>
          </div>
        </div>

        <p v-if="!card && !showCardForm" class="text-sm text-subtext">
          {{ $t('No card on file. Add one to subscribe.') }}
        </p>
      </div>

      <div v-if="granted.length" class="bg-surface rounded-panel p-4 md:p-8 border-l-4 border-teal">
        <h2 class="text-3xl font-bold mb-3">{{ $t('Special Access') }}</h2>
        <p class="text-sm text-subtext mb-3">
          {{ $t('Access you hold without a subscription here. You can still buy a higher plan below if you want more than this.') }}
        </p>
        <ul class="text-sm list-disc list-inside space-y-1">
          <li v-for="plan in granted" :key="plan.id">
            <strong>{{ plan.name }}</strong>
            <span v-if="plan.source === 'patreon'" class="text-subtext">
              {{ $t('— through your Patreon pledge. It lasts as long as the pledge does, and changes with it.') }}
            </span>
            <span v-else class="text-subtext">
              {{ $t('— granted to your account at no charge. Nothing to pay or cancel.') }}
            </span>
          </li>
        </ul>
      </div>

      <div class="bg-surface rounded-panel p-4 md:p-8">
        <h2 class="text-3xl font-bold mb-5">{{ $t('Plan') }}</h2>

        <loading-component v-if="busy" :compact="true" :textoverride="true" class="mb-4">{{ busyText }} {{ $t('Do not close this page.') }}</loading-component>

        <div :inert="busy" :class="{ 'opacity-50 pointer-events-none select-none': busy }">
        <div v-if="projectmissing" class="bg-surface-1 rounded-control border-l-4 border-yellow p-4 mb-4">
          <p class="text-sm">
            <strong>{{ $t('Tell us about your project before subscribing.') }}</strong>
            {{ $t('A name and a short description of what you are building.') }}
          </p>
          <custom-button href="/Api/Account#project" text="Add project details" alt="Add project details" class="inline-block mt-3 text-sm"></custom-button>
        </div>

        <div v-if="active" class="mb-4 text-sm">
          <div>
            {{ $t('Current plan:') }} <strong>{{ planName(current.plan_id) }}</strong>
          </div>
          <div v-if="current.on_grace_period" class="text-yellow mt-1">
            {{ $t('Cancels on :ends_at. You keep access until then.', { ends_at: $formatDate(current.ends_at) }) }}
          </div>
        </div>
        <div v-else-if="paymentFailed" class="mb-4 text-sm text-yellow">
          {{ current.status === 'past_due'
            ? $t('Your last payment failed. Update your card above and Stripe will retry it, or cancel.')
            : $t('Your last payment failed. Cancel this subscription, then choose a plan to start again.') }}
        </div>
        <div v-else-if="current" class="mb-4 text-sm text-subtext">
          {{ $t('Your :plan_id subscription', { plan_id: planName(current.plan_id) }) }}
          <template v-if="current.ends_at">{{ $t('ended on :ends_at.', { ends_at: $formatDate(current.ends_at) }) }}</template>
          <template v-else>{{ $t('is no longer active.') }}</template>
          {{ $t('Choose a plan below to subscribe again.') }}
        </div>

        <div class="grid gap-4 md:grid-cols-3 mb-4" :class="{ 'opacity-50 pointer-events-none select-none': projectmissing }">
          <div v-for="plan in plans" :key="plan.id" class="bg-surface-1 rounded-control p-4 md:p-6 text-center flex flex-col">
            <div class="text-lg font-semibold mb-1">{{ plan.name }}</div>
            <div class="text-3xl font-bold mb-4">
              ${{ plan.price }} <span class="text-sm text-subtext">{{ $t('/ mo') }}</span>
            </div>
            <div class="mt-auto">
              <span v-if="active && current.plan_id === plan.id" class="text-sm text-lteal">{{ $t('Current plan') }}</span>
              <span v-else-if="plan.granted" class="text-sm text-lteal">
                {{ grantedSource(plan.id) === 'patreon' ? $t('Included with your Patreon pledge') : $t('Included with your account') }}
              </span>
              <custom-button v-else-if="!plan.purchasable" href="/Api/DeveloperTier" text="Contact Us" alt="Contact Us" color="red" class="w-full inline-block"></custom-button>
              <button
                v-else
                :disabled="!card || busy || projectmissing || paymentFailed"
                @click="subscribe(plan)"
                class="btn bg-blue hover:bg-lblue w-full disabled:opacity-60"
              >
                <span class="btn-label">{{ active ? $t('Switch') : $t('Subscribe') }}</span>
              </button>
            </div>
          </div>
        </div>

        <p v-if="!card" class="text-sm text-subtext">{{ $t('Add a card above before choosing a plan.') }}</p>

        <div v-if="paymentFailed || (active && !current.on_grace_period)" class="mt-4">
          <custom-button @click="cancel" :text="'Cancel Subscription'" :alt="'Cancel subscription'" :size="'small'" :color="'red'" :ignoreclick="true"></custom-button>
        </div>
        <div v-if="active && current.on_grace_period" class="mt-4">
          <custom-button @click="resume" :text="'Resume Subscription'" :alt="'Resume subscription'" :size="'small'" :color="'teal'" :ignoreclick="true"></custom-button>
        </div>
        </div>
      </div>

      <div class="bg-surface rounded-panel p-4 md:p-8">
        <h2 class="text-3xl font-bold mb-5">{{ $t('Invoices') }}</h2>

        <p v-if="!invoices.length" class="text-sm text-subtext">{{ $t('No invoices yet.') }}</p>

        <table v-else class="w-full rounded-table">
          <thead>
            <tr>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Date') }}</th>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Total') }}</th>
              <th class="py-2 px-3 text-left text-sm">{{ $t('Invoice') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="invoice in invoices" :key="invoice.id">
              <td class="py-2 px-3">{{ $formatDate(invoice.date) }}</td>
              <td class="py-2 px-3">{{ invoice.total }}</td>
              <td class="py-2 px-3">
                <a v-if="invoice.url" :href="invoice.url" target="_blank" rel="noopener" class="inline-flex items-center link-row">{{ $t('View') }}</a>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="bg-surface rounded-panel p-4 md:p-8">
        <h2 class="text-3xl font-bold mb-5">{{ $t('Endpoint Limits') }}</h2>
        <p class="text-sm text-subtext mb-4">
          {{ $t('Every endpoint has its own weekly allowance and its own rolling seven-day window, which starts on your first call to that endpoint. Calls made while you are receiving test data are not counted.') }}
        </p>
        <api-usage-table :usage="usage"></api-usage-table>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  name: 'ApiBilling',
  components: {
  },
  props: {
    stripekey: String,
    plans: {
      type: Array,
      default: () => [],
    },
    granted: {
      type: Array,
      default: () => [],
    },
    subscription: Object,
    paymentmethod: Object,
    usage: {
      type: Array,
      default: () => [],
    },
    servesfixtures: {
      type: Boolean,
      default: false,
    },
    subscriptionissue: {
      type: String,
      default: null,
    },
    projectmissing: {
      type: Boolean,
      default: false,
    },
    twitchlive: {
      type: Boolean,
      default: false,
    },
  },
  data(){
    return {
      infoText: "Manage your card, plan and invoices",
      stripe: null,
      elements: null,
      card: this.paymentmethod,
      current: this.subscription,
      invoices: [],
      showCardForm: !this.paymentmethod,
      savingCard: false,
      cardFormReady: false,
      busy: false,
      busyText: '',
      error: null,
      notice: null,
    }
  },
  computed: {
    // Stripe's names, e.g. visa, link, amazon_pay
    cardBrand(){
      return (this.card?.brand || '').replace(/_/g, ' ');
    },
    // The newest subscription comes through whatever its state; one that ended is
    // history, not a plan.
    active(){
      return !!(this.current && this.current.valid);
    },
    // The renewal didn't go through: no access until it is paid, and no new plan until it is cancelled
    paymentFailed(){
      return !this.active && !!this.current?.payment_failed;
    },
  },
  mounted(){
    this.loadInvoices();

    if(this.showCardForm){
      this.mountElements();
    }
  },
  methods: {
    planName(planId){
      const plan = this.plans.find(p => p.id === planId);
      return plan ? plan.name : 'Unknown';
    },
    grantedSource(planId){
      const plan = this.granted.find(p => p.id === planId);
      return plan ? plan.source : null;
    },
    async loadInvoices(){
      try {
        const response = await this.$axios.get('/api/v1/account/billing/invoices');
        this.invoices = response.data.invoices;
      } catch (error) {
        // An invoice list that fails to load should not block billing changes.
      }
    },
    startCardUpdate(){
      this.showCardForm = true;
      this.$nextTick(() => this.mountElements());
    },
    async mountElements(){
      if(this.elements){
        return;
      }

      try {
        const response = await this.$axios.post('/api/v1/account/billing/setup-intent');

        this.stripe = window.Stripe(this.stripekey);
        this.elements = this.stripe.elements({
          clientSecret: response.data.client_secret,
          appearance: {
            theme: 'night',
            variables: {
              colorPrimary: '#008b8b',
              // The site's input fields: bg-field, Roboto, the 12px corners of rounded
              colorBackground: '#303340',
              colorText: '#ffffff',
              fontFamily: 'Roboto, sans-serif',
              borderRadius: '12px',
            },
          },
        });

        const payment = this.elements.create('payment');
        payment.on('ready', () => { this.cardFormReady = true; });
        payment.on('loaderror', () => { this.cardFormFailed(); });
        payment.mount(this.$refs.paymentElement);
        this.elements.create('address', { mode: 'billing' }).mount(this.$refs.addressElement);
      } catch (error) {
        this.cardFormFailed();
      }
    },
    cardFormFailed(){
      this.cardFormReady = false;
      this.error = this.$t('Could not load the payment form. Please refresh and try again.');
    },
    // A Stripe form takes one card, so the next one needs a new form
    resetElements(){
      this.elements.getElement('payment')?.destroy();
      this.elements.getElement('address')?.destroy();
      this.elements = null;
      this.cardFormReady = false;
    },
    async saveCard(){
      this.savingCard = true;
      this.error = null;
      this.notice = null;

      try {
        const { setupIntent, error } = await this.stripe.confirmSetup({
          elements: this.elements,
          redirect: 'if_required',
        });

        if(error){
          this.error = error.message;
          return;
        }

        this.resetElements();

        const response = await this.$axios.post('/api/v1/account/billing/payment-method', {
          payment_method: setupIntent.payment_method,
        });

        this.card = response.data.payment_method;
        this.showCardForm = false;
        this.notice = this.$t('Card saved.');
      } catch (e) {
        this.error = e.response?.data?.error || this.$t('Could not save that card.');

        if(!this.elements){
          this.mountElements();
        }
      } finally {
        this.savingCard = false;
      }
    },
    async subscribe(plan){
      this.busyText = this.active
        ? this.$t('Switching to :plan...', { plan: plan.name })
        : this.$t('Starting your :plan subscription...', { plan: plan.name });
      this.busy = true;
      this.error = null;
      this.notice = null;

      try {
        await this.$axios.post('/api/v1/account/billing/subscribe', { plan_id: plan.id });
        window.location.reload();
      } catch (e) {
        if(e.response?.status === 402 && e.response.data?.client_secret){
          await this.confirmPayment(e.response.data.client_secret);
          return;
        }

        this.error = e.response?.data?.error || this.$t('Could not change your plan.');
        this.busy = false;
      }
    },
    // The bank wants 3D Secure. The subscription already exists but is unpaid, so
    // the customer has to finish here or it is voided in about a day.
    async confirmPayment(clientSecret){
      this.busyText = this.$t('Waiting for your bank to confirm...');

      try {
        // Stripe.js is only initialised when the card form mounts, and a customer
        // with a saved card never sees that form.
        const stripe = this.stripe || window.Stripe(this.stripekey);
        const { error } = await stripe.handleNextAction({ clientSecret });

        if(error){
          this.error = error.message;
          this.busy = false;
          return;
        }

        window.location.reload();
      } catch (e) {
        this.error = this.$t('Could not confirm the payment with your bank. Open your billing page again to retry.');
        this.busy = false;
      }
    },
    async cancel(){
      if(!confirm(this.paymentFailed
        ? this.$t('Cancel your subscription? It ends now, and Stripe stops retrying your card.')
        : this.$t('Cancel your subscription? You keep access until the end of the current period.'))){
        return;
      }

      this.busyText = this.$t('Cancelling your subscription...');
      this.busy = true;
      this.error = null;

      try {
        await this.$axios.post('/api/v1/account/billing/cancel');
        window.location.reload();
      } catch (e) {
        this.error = e.response?.data?.error || this.$t('Could not cancel.');
        this.busy = false;
      }
    },
    async resume(){
      this.busyText = this.$t('Resuming your subscription...');
      this.busy = true;
      this.error = null;

      try {
        await this.$axios.post('/api/v1/account/billing/resume');
        window.location.reload();
      } catch (e) {
        this.error = e.response?.data?.error || this.$t('Could not resume.');
        this.busy = false;
      }
    },
  },
}
</script>
