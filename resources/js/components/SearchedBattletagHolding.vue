<template>
  <page-heading :heading="'Search Players'">
    <template #subheading>{{ battletagresponse === null ? $t('Searching for :query...', { query: userinput }) : $t(':results players named :query', { results: battletagresponse.length, query: userinput }) }}</template>
  </page-heading>
  <dynamic-banner-ad :patreon-user="patreonUser"></dynamic-banner-ad>
  <div>
    <!-- The search failed: an error, not "no BattleTag found" -->
    <div v-if="loadError" class="w-full max-w-[120rem] mx-auto px-4 md:px-8 pt-10 pb-10">
      <error-card :status="loadError.status" :message="loadError.message" @retry="loadError.retry"></error-card>
    </div>
    <table-search v-else-if="!showNone" :query="userinput" :results="battletagresponse" @select="openProfile" @none="showNone = true"></table-search>
    <div v-else class="max-w-[93.75rem] mx-auto mt-10 w-full flex justify-center items-center flex-col">
      <search-component :type="'alt'" :buttonText="'Find Player'" :labelText="'Enter a BattleTag'"></search-component>
      <div class="rounded bg-red text-white p-4 mb-4">{{ $t('No BattleTag found for :userinput Try Again?', { userinput: userinput }) }}
      </div>
    </div>
  </div>
</template>

<script>
// The stored cancel token comes back as Vue's reactive proxy; toRaw compares it with this request's own
import { toRaw } from 'vue';
export default {
  name: 'SearchedBattletagHolding',
  components: {
  },
  props: {
    userinput: String,
    type: String,
    patreonUser: Boolean,
  },
  data(){
    return {
      // null while the search runs
      battletagresponse: null,
      cancelTokenSource: null,
      showNone: false,
      loadError: null,
    }
  },
  mounted() {
    this.getData();
  },
  methods: {
    async getData(){
      this.loadError = null;
      this.battletagresponse = null;
      if (this.cancelTokenSource) {
        this.cancelTokenSource.cancel('Request canceled');
      }
      const source = this.$axios.CancelToken.source();
      this.cancelTokenSource = source;

      try{
        const response = await this.$axios.post("/api/v1/battletag/search", {
          userinput: this.userinput,
        }, 
        {
          cancelToken: this.cancelTokenSource.token,
        });
        // A validation failure answers an object rather than a list.
        this.battletagresponse = Array.isArray(response.data) ? response.data : [];
      }catch(error){
        this.loadError = this.$loadError(error, () => this.getData());
        if (this.loadError) this.battletagresponse = [];
      }finally {
        // A request a newer one cancelled leaves the newer one's state alone
        if (toRaw(this.cancelTokenSource) === source) {
          this.cancelTokenSource = null;
        }
      }
    },
    openProfile(item) {
      this.$redirectToProfile(item.battletagShort, item.blizz_id, item.region);
    },
  }
}
</script>
