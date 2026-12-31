<template>
  <div>
    <div id="table-container" ref="tablecontainer" class="max-md:overflow-clip w-full max-sm:text-xs">
    <div id="resizeTable" ref="scaledtables" class="max-md:inline-grid">
    <div v-for="level in talentlevels" ref="resizeTable">
      <table :id="'responsivetable'+level" class="relative max-md:w-full 2xl:w-auto 2xl:min-w-[93.75rem] rounded-table" :ref="'responsivetable'+level">
        <thead>
          <tr>
            <th :colspan="statfilter ? 5 : 4" class="text-center py-2 px-3 ">
              {{ $t('Level :level', { level: level }) }}
            </th>
          </tr>
        </thead>
        <thead>
          <tr>
            <th @click="sortTable('sort', level)" tabindex="0" @keydown.enter.prevent="sortTable('sort', level)" @keydown.space.prevent="sortTable('sort', level)" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortedColumns[level] === 'sort' }">
              {{ $t('Talent') }}<sort-indicator :column="'sort'" :sort-key="sortedColumns[level]" :sort-dir="sortOrders[level] && sortOrders[level]['sort']"></sort-indicator>
            </th>
            <th @click="sortTable('win_rate', level)" tabindex="0" @keydown.enter.prevent="sortTable('win_rate', level)" @keydown.space.prevent="sortTable('win_rate', level)" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortedColumns[level] === 'win_rate' }">
              {{ $t('Win Rate') }}<sort-indicator :column="'win_rate'" :sort-key="sortedColumns[level]" :sort-dir="sortOrders[level] && sortOrders[level]['win_rate']"></sort-indicator>
            </th>
            <th @click="sortTable('popularity', level)" tabindex="0" @keydown.enter.prevent="sortTable('popularity', level)" @keydown.space.prevent="sortTable('popularity', level)" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortedColumns[level] === 'popularity' }">
              {{ $t('Popularity') }}<sort-indicator :column="'popularity'" :sort-key="sortedColumns[level]" :sort-dir="sortOrders[level] && sortOrders[level]['popularity']"></sort-indicator>
            </th>                
            <th @click="sortTable('games_played', level)" tabindex="0" @keydown.enter.prevent="sortTable('games_played', level)" @keydown.space.prevent="sortTable('games_played', level)" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortedColumns[level] === 'games_played' }">
              {{ $t('Games') }}<sort-indicator :column="'games_played'" :sort-key="sortedColumns[level]" :sort-dir="sortOrders[level] && sortOrders[level]['games_played']"></sort-indicator>
            </th>     
            <th v-if="statfilter && statfilter != 'win_rate'" @click="sortTable('total_filter_type', level)" tabindex="0" @keydown.enter.prevent="sortTable('total_filter_type', level)" @keydown.space.prevent="sortTable('total_filter_type', level)" class="py-2 px-3 text-center text-sm leading-4 cursor-pointer" :class="{ 'bg-teal text-white': sortedColumns[level] === 'total_filter_type' }">
              {{ statFilterLabel(statfilter) }}<sort-indicator :column="'total_filter_type'" :sort-key="sortedColumns[level]" :sort-dir="sortOrders[level] && sortOrders[level]['total_filter_type']"></sort-indicator>
            </th>                            
          </tr>
        </thead>
        <tbody class="text-center">
          <tr v-for="row in talentdetaildata[level]" :key="row.talentInfo.talent_id">
            <td class="py-2 px-3  w-[35%]">
              <div class="flex items-center">
                <talent-image-wrapper :talent="row.talentInfo"></talent-image-wrapper>
                <span class="px-3">{{ $talentName(row.talentInfo) }}</span>
              </div>
            </td>
            <td class="py-2 px-3  ">{{ row.win_rate.toFixed(2) }}%</td>
            <td class="py-2 px-3  ">{{ row.popularity.toFixed(2) }}%</td>
            <td class="py-2 px-3  ">{{ row.games_played.toLocaleString('en-US') }}</td>
            <td v-if="statfilter && statfilter != 'win_rate'" class="py-2 px-3 ">{{ row.total_filter_type }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
  </div>
  </div>
</template>

<script>
import { layoutMedia, layoutWidth } from '../../../utils/layoutWidth';
import { statFilterLabel } from '../../../utils/statFilterLabel';
import { scaleTableToFit } from '../../../utils/scaleTable';

export default {
  name: 'GlobalTalentDetailsSection',
  components: {
  },
  props: {
    esport: String,
    talentdetaildata: Object,
    statfilter: String,
    talentimages: Array,
  },
  data(){
    return {
      windowWidth: layoutWidth(),
      tablewidth: null,
      sortOrders: {},
      // The column each talent level is currently sorted by
      sortedColumns: {},
      talentlevels: [1, 4, 7, 10, 13, 16, 20],
    }
  },
  created(){
   
  },
  mounted() {
    this.$nextTick(() => {
      if (layoutMedia('(max-width: 767px)').matches) {
        this.tablewidth = scaleTableToFit(this.$refs.scaledtables, this.$refs.tablecontainer);
      }
    });
  },
  computed: {
  },
  watch: {
  },
  methods: {
    statFilterLabel,
    sortTable(columnKey, level) {
      if(!this.esport){
        if (!this.sortOrders[level]) {
          this.sortOrders = { ...this.sortOrders, [level]: {} };
        }
        const currentOrder = this.sortOrders[level][columnKey] || 'asc';
        const newOrder = currentOrder === 'asc' ? 'desc' : 'asc';
        this.sortOrders[level][columnKey] = newOrder;
        this.sortedColumns = { ...this.sortedColumns, [level]: columnKey };
        this.talentdetaildata[level].sort((a, b) => {
          if (a[columnKey] < b[columnKey]) return newOrder === 'asc' ? -1 : 1;
          if (a[columnKey] > b[columnKey]) return newOrder === 'asc' ? 1 : -1;
          return 0;
        });
      }

    },
  }
}
</script>