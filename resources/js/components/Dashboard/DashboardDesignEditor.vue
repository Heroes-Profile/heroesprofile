<template>
  <!-- How one row of a recipe is drawn: rows of pieces, dragged into place, with the answer's first row as the example -->
  <div class="bg-surface-2 rounded-control px-3 py-2 flex flex-col gap-2">
    <div class="flex flex-wrap items-center gap-3">
      <span class="w-36 shrink-0 font-semibold text-white">{{ $t('Design') }}</span>
      <tab-button :tabs="asTabs" :overridedefaultside="as" small dark @tab-click="$emit('change', { ...design, as: $event })"></tab-button>
      <span class="text-sm text-subtext">{{ $t('Design one, and every row of the recipe is drawn like it. Drag the pieces to move them.') }}</span>
      <button v-if="design && design.rows" type="button" :class="[buttonClass, 'ml-auto']" @click="startOver">{{ $t('Start over') }}</button>
    </div>

    <div v-for="(row, at) in rows" :key="at" :data-design-row="at" class="flex flex-wrap items-center gap-2 bg-surface-1 rounded-control px-3 py-2 min-h-[3.5rem]">
      <template v-for="(piece, place) in row" :key="place">
        <span v-if="isDrop(at, place)" class="w-1 h-8 rounded bg-teal"></span>
        <button
          type="button"
          data-design-piece
          :class="['h-[2.25rem] max-w-full rounded-lg px-2.5 flex items-center gap-2 text-sm text-white bg-surface-3 hover:bg-surface-4 cursor-grab active:cursor-grabbing touch-none select-none', isPicked(at, place) ? 'outline outline-2 outline-teal' : '', dragging && drag.row === at && drag.place === place ? 'opacity-50' : '']"
          :aria-pressed="isPicked(at, place)"
          @pointerdown="startDrag(at, place, $event)"
          @click="pickPiece(at, place)"
        ><i class="fa-solid fa-grip-vertical text-subtext"></i><span class="truncate">{{ nameOf(piece) }}</span></button>
      </template>
      <span v-if="isDrop(at, row.length)" class="w-1 h-8 rounded bg-teal"></span>
      <div v-if="count < options.max_design_pieces" class="w-52">
        <single-select-filter :key="'add' + at + added + pieces.length" text="Piece" :hidelabel="true" :compact="true" placeholder="Add a piece" :values="pieceNames" @input-changed="$event.value && add(at, $event.value)"></single-select-filter>
      </div>
      <button v-if="!row.length" type="button" class="p-1 text-subtext hover:text-white" :title="$t('Remove')" :aria-label="$t('Remove')" @click="edit(all => all.splice(at, 1))"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <!-- A piece can be dropped here to start a row -->
    <div v-if="rows.length < options.max_design_rows" :data-design-row="rows.length" class="flex items-center gap-2">
      <button type="button" :class="buttonClass" @click="edit(all => all.push([]))"><i class="fa-solid fa-plus"></i> {{ $t('Row') }}</button>
      <span v-if="isDrop(rows.length, 0)" class="flex-1 h-1 rounded bg-teal"></span>
    </div>

    <div v-if="picked" class="flex flex-wrap items-center gap-3 text-sm text-subtext">
      <span class="font-semibold text-white">{{ nameOf(picked) }}</span>
      <input v-if="picked.piece === 'text'" :value="picked.text" type="text" maxlength="200" :placeholder="$t('Your text')" :aria-label="$t('Your text')" class="h-[2.5rem] w-64 rounded !bg-surface-3 px-3 text-white placeholder:text-subtext focus:outline-none" @input="change({ text: $event.target.value })">
      <tab-button v-if="picked.size" :key="pickedAt.row + '-' + pickedAt.place" :tabs="sizeTabs" :overridedefaultside="picked.size" small dark @tab-click="change({ size: $event })"></tab-button>
      <span class="flex items-center gap-1">
        <button v-for="arrow in arrows" :key="arrow.title" type="button" class="p-1 hover:text-white disabled:opacity-40" :disabled="!canMove(arrow)" :title="$t(arrow.title)" :aria-label="$t(arrow.title)" @click="moveBy(arrow)"><i :class="['fa-solid fa-arrow-up', arrow.turn]"></i></button>
        <button type="button" class="p-1 hover:text-white" :title="$t('Remove')" :aria-label="$t('Remove')" @click="remove"><i class="fa-solid fa-xmark"></i></button>
      </span>
    </div>
    <p v-if="!count" class="text-sm text-subtext">{{ $t('With no pieces it goes back to the starting design.') }}</p>

    <div v-if="sample && count" class="overflow-x-auto p-0.5">
      <dashboard-recipe-design :options="options" :design="{ as }" :rows="drawn" :items="[sample]" :compare="compare" :hero-of="heroOf"></dashboard-recipe-design>
    </div>
  </div>
</template>

<script>
import { columnTitle, designPieces, samePiece, startingDesign } from '../../utils/recipes';

export default {
  name: 'DashboardDesignEditor',
  props: {
    // { as, rows }; null or no rows: the starting design
    design: { type: Object, default: null },
    options: { type: Object, required: true },
    grouped: { type: Array, required: true },
    // Every column it can use, and the ones it starts with
    columns: { type: Array, required: true },
    startColumns: { type: Array, required: true },
    oneHero: { type: Boolean, default: false },
    compare: { type: Object, default: null },
    // A row of the answer on the card, and what gives a row's hero
    sample: { type: Object, default: null },
    heroOf: { type: Function, required: true },
  },
  emits: ['change'],
  data() {
    return {
      // { row, place } of the piece whose settings show
      pickedAt: null,
      // { row, place, x, y, to: { row, place } }; to is null until it has moved
      drag: null,
      // Pieces added, for an empty picker each time
      added: 0,
      buttonClass: 'px-2.5 py-1.5 rounded-lg text-xs font-medium bg-surface-3 hover:bg-surface-4 text-white',
      asTabs: [{ key: 'grid', text: 'Grid' }, { key: 'list', text: 'List' }],
      sizeTabs: [{ key: 'sm', text: 'Small' }, { key: 'md', text: 'Medium' }, { key: 'lg', text: 'Large' }],
      arrows: [
        { title: 'Move left', turn: '-rotate-90', by: -1 },
        { title: 'Move right', turn: 'rotate-90', by: 1 },
        { title: 'Move up', turn: '', rows: -1 },
        { title: 'Move down', turn: 'rotate-180', rows: 1 },
      ],
    };
  },
  computed: {
    as() {
      return this.design?.as === 'list' ? 'list' : 'grid';
    },
    pieces() {
      return designPieces(this.options, this.grouped, this.columns);
    },
    pieceNames() {
      return this.pieces.map((piece, index) => ({ code: String(index), name: this.nameOf(piece) }));
    },
    // Without pieces whose column or grouping is gone
    rows() {
      return this.design?.rows
        ? this.design.rows.map(row => row.filter(piece => this.pieces.some(other => samePiece(piece, other))))
        : startingDesign(this.options, this.grouped, this.startColumns, this.as, this.oneHero);
    },
    drawn() {
      return this.rows.filter(row => row.length);
    },
    count() {
      return this.rows.flat().length;
    },
    picked() {
      return this.pickedAt && this.rows[this.pickedAt.row]?.[this.pickedAt.place];
    },
    dragging() {
      return !!this.drag?.to;
    },
  },
  beforeUnmount() {
    this.cancelDrag();
  },
  methods: {
    nameOf({ piece, of, column, text }) {
      const name = of ? this.$t(this.options.groups[of].title) : column && columnTitle(this.$t, this.options, column, this.compare);
      return {
        picture: () => this.$t(':name picture', { name }),
        name: () => (of === 'hero' ? this.$t('Hero name') : name),
        talents: () => this.$t('Talents'),
        bar: () => this.$t(':name bar', { name }),
        number: () => name,
        text: () => text || this.$t('Text'),
      }[piece]();
    },
    // change: what to do to a copy of the rows
    edit(change) {
      const rows = this.rows.map(row => row.map(piece => ({ ...piece })));
      change(rows);
      this.$emit('change', { as: this.as, rows });
    },
    startOver() {
      this.pickedAt = null;
      this.$emit('change', { as: this.as });
    },
    add(row, code) {
      const place = this.rows[row].length;
      this.added += 1;
      this.edit(all => all[row].push({ ...this.pieces[Number(code)] }));
      this.pickedAt = { row, place };
    },
    change(fields) {
      const { row, place } = this.pickedAt;
      this.edit(all => Object.assign(all[row][place], fields));
    },
    remove() {
      const { row, place } = this.pickedAt;
      this.pickedAt = null;
      this.edit(all => {
        all[row].splice(place, 1);
        if (!all[row].length) {
          all.splice(row, 1);
        }
      });
    },
    isPicked(row, place) {
      return this.pickedAt?.row === row && this.pickedAt.place === place;
    },
    pickPiece(row, place) {
      // The click that ends a drag
      if (this.dropped) {
        this.dropped = false;
        return;
      }
      this.pickedAt = this.isPicked(row, place) ? null : { row, place };
    },
    // place: among the row's other pieces
    moveTo(from, to) {
      this.edit(all => {
        const [piece] = all[from.row].splice(from.place, 1);
        (all[to.row] ||= []).splice(to.place, 0, piece);
        // A row it leaves empty goes
        if (!all[from.row].length) {
          all.splice(from.row, 1);
        }
      });
      const emptied = to.row > from.row && this.rows[from.row].length === 1;
      this.pickedAt = { row: to.row - (emptied ? 1 : 0), place: to.place };
    },
    target({ by, rows }) {
      const { row, place } = this.pickedAt;
      return by ? { row, place: place + by } : { row: row + rows, place: Math.min(place, this.rows[row + rows]?.length ?? 0) };
    },
    canMove(arrow) {
      const { row, place } = this.target(arrow);
      return place >= 0 && row >= 0 && row < this.options.max_design_rows && row <= this.rows.length && (!arrow.by || place < this.rows[row].length);
    },
    moveBy(arrow) {
      this.moveTo(this.pickedAt, this.target(arrow));
    },
    startDrag(row, place, event) {
      this.dropped = false;
      if (event.button !== 0) {
        return;
      }
      this.drag = { row, place, x: event.clientX, y: event.clientY, to: null };
      window.addEventListener('pointermove', this.onDrag);
      window.addEventListener('pointerup', this.endDrag);
      window.addEventListener('pointercancel', this.cancelDrag);
      window.addEventListener('keydown', this.onDragKey, true);
    },
    onDrag({ clientX: x, clientY: y }) {
      if (!this.drag.to && Math.hypot(x - this.drag.x, y - this.drag.y) < 5) {
        return;
      }
      // The row nearest the pointer, after every other piece it's past
      const away = element => { const { top, bottom } = element.getBoundingClientRect(); return Math.max(top - y, y - bottom, 0); };
      const element = [...this.$el.querySelectorAll('[data-design-row]')].sort((a, b) => away(a) - away(b))[0];
      const row = Number(element.dataset.designRow);
      const others = [...element.querySelectorAll('[data-design-piece]')].filter((piece, index) => row !== this.drag.row || index !== this.drag.place);
      const past = others.filter(piece => { const { left, width, top, bottom } = piece.getBoundingClientRect(); return bottom < y || (top <= y && left + width / 2 < x); });
      this.drag.to = { row, place: past.length };
    },
    // Whether a dragged piece lands before the piece at place
    isDrop(row, place) {
      const { drag } = this;
      if (!drag?.to || drag.to.row !== row) {
        return false;
      }
      const at = drag.row === row && drag.to.place >= drag.place ? drag.to.place + 1 : drag.to.place;
      return at === place && !(drag.row === row && drag.to.place === drag.place);
    },
    endDrag() {
      const { row, place, to } = this.drag;
      this.cancelDrag();
      if (to) {
        this.dropped = true;
        // A drop elsewhere sends no click to clear it
        setTimeout(() => { this.dropped = false; });
        if (to.row !== row || to.place !== place) {
          this.moveTo({ row, place }, to);
        }
      }
    },
    cancelDrag() {
      this.drag = null;
      window.removeEventListener('pointermove', this.onDrag);
      window.removeEventListener('pointerup', this.endDrag);
      window.removeEventListener('pointercancel', this.cancelDrag);
      window.removeEventListener('keydown', this.onDragKey, true);
    },
    onDragKey(event) {
      if (event.key === 'Escape') {
        event.stopPropagation();
        this.cancelDrag();
      }
    },
  },
};
</script>
