<template>
  <div>
    <div class="flex gap-3 rounded bg-surface-1 border-l-4 border-yellow px-5 py-3 text-sm mb-6">
      <basil-icon name="info" class="text-yellow text-xl shrink-0"></basil-icon>
      <span>{{ $t('Games uploaded here may not count towards the leaderboards. Use the Replay Uploader for that.') }}</span>
    </div>

    <div
      class="rounded-control border-2 border-dashed px-6 py-10 flex flex-col items-center text-center mb-4 transition-colors"
      :class="dragging ? 'border-lteal bg-surface-1' : 'border-surface-4'"
      @dragenter.prevent="dragging = true"
      @dragover.prevent="dragging = true"
      @dragleave.prevent="dragging = false"
      @drop.prevent="onDrop"
    >
      <span class="w-16 h-16 rounded-full bg-surface-3 flex items-center justify-center mb-4"><basil-icon name="replay" class="text-3xl"></basil-icon></span>
      <p class="text-lg font-bold">{{ $t('Drop replays here') }}</p>
      <p class="text-sm text-subtext mt-2 mb-4">{{ $t('StormReplay files, up to :size each', { size: formatSize(maxBytes) }) }}</p>

      <div class="flex flex-wrap gap-3 justify-center">
        <label class="btn bg-teal hover:bg-lteal">
          <span class="btn-label">{{ $t('Select replays') }}</span>
          <input type="file" class="hidden" multiple accept=".StormReplay" @change="onSelect" />
        </label>

        <label
          v-if="directorySupported"
          class="btn bg-blue hover:bg-lblue"
        >
          <span class="btn-label">{{ $t('Select a folder') }}</span>
          <input type="file" class="hidden" multiple webkitdirectory directory @change="onSelect" />
        </label>
      </div>

      <p class="text-xs text-subtext mt-4">
        {{ $t('Uploading more than ~700 replays? Selecting a folder is easier.') }}
      </p>
    </div>

    <div v-if="ignoredCount" class="text-xs text-gray-medium mb-3">
      {{ ignoredCount === 1 ? $t('Ignored 1 file that was not a .StormReplay.') : $t('Ignored :count files that were not a .StormReplay.', { count: ignoredCount }) }}
    </div>

    <div v-if="files.length" class="mb-4">
      <div class="flex flex-wrap gap-4 text-sm mb-2">
        <span>{{ $t(':finishedcount of :files done', { finishedcount: finishedCount, files: files.length }) }}</span>
        <span class="text-lteal">{{ $t(':success uploaded', { success: counts.Success || 0 }) }}</span>
        <span class="text-yellow">{{ $t(':duplicate already had', { duplicate: counts.Duplicate || 0 }) }}</span>
        <span class="text-lred">{{ $t(':failedcount failed', { failedcount: failedCount }) }}</span>
      </div>

      <div class="h-1 bg-darken">
        <div class="h-1 bg-teal transition-all" :style="{ width: overallProgress + '%' }"></div>
      </div>
    </div>

    <div v-if="waitingSeconds" class="bg-darken p-3 text-sm mb-4">
      {{ $t('Rate limited by the API — waiting :count seconds, then carrying on.', { count: waitingSeconds }) }}
    </div>

    <table v-if="files.length" class="w-full rounded-table">
      <thead>
        <tr>
          <th class="py-2 px-3 text-left text-sm">{{ $t('Replay') }}</th>
          <th class="py-2 px-3 text-left text-sm">{{ $t('Status') }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="file in files" :key="file.id">
          <td class="py-2 px-3 break-all">
            {{ file.name }}
            <div v-if="file.message" class="text-xs">{{ $t(file.message) }}</div>
            <div class="h-1 bg-darken mt-1" v-if="file.status === 'Uploading'">
              <div class="h-1 bg-teal" :style="{ width: file.progress + '%' }"></div>
            </div>
          </td>
          <td class="py-2 px-3 text-right align-top">
            <a
              v-if="file.replayID"
             
              :href="'/Match/Single/' + file.replayID"
              :target="newTab ? '_blank' : null"
              :rel="newTab ? 'noopener' : null" class="inline-flex items-center link-row">{{ $t(file.status) }}</a>
            <span v-else>{{ $t(file.status) }}</span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script>
/*
 * Posts one replay at a time to the public upload endpoint. Sequential on
 * purpose: every upload costs a parser call, and the endpoint allows 60 a minute
 * per address — firing a folder off in parallel just earns a wall of 429s.
 */
export default {
  name: 'ReplayUploadDropzone',
  props: {
    uploadUrl: String,
    dateUrl: String,
    maxBytes: Number,
    newTab: Boolean,
  },
  emits: ['uploaded', 'finished'],
  data() {
    return {
      files: [],
      nextId: 1,
      dragging: false,
      running: false,
      ignoredCount: 0,
      waitingSeconds: 0,
      directorySupported: false,
    }
  },
  created() {
    const input = document.createElement('input');
    this.directorySupported = 'webkitdirectory' in input || 'directory' in input;
  },
  computed: {
    counts() {
      return this.files.reduce((totals, file) => {
        totals[file.status] = (totals[file.status] || 0) + 1;
        return totals;
      }, {});
    },
    finishedCount() {
      return this.files.filter(file => this.isFinished(file.status)).length;
    },
    failedCount() {
      return this.files.filter(file => this.isFinished(file.status) && file.status !== 'Success' && file.status !== 'Duplicate').length;
    },
    overallProgress() {
      if (!this.files.length) return 0;
      return Math.round((this.finishedCount / this.files.length) * 100);
    },
  },
  methods: {
    onSelect(event) {
      this.enqueue(Array.from(event.target.files || []));
      event.target.value = '';
    },

    onDrop(event) {
      this.dragging = false;
      this.enqueue(Array.from(event.dataTransfer.files || []));
    },

    async enqueue(selected) {
      const replays = selected.filter(file => file.name.toLowerCase().endsWith('.stormreplay'));
      this.ignoredCount += selected.length - replays.length;

      // Oldest game first, so a first upload builds the player's history in order
      const played = new Map();
      for (const file of replays) {
        played.set(file, await this.playedAt(file));
      }
      replays.sort((a, b) => played.get(a) - played.get(b));

      replays.forEach(file => {
        const tooLarge = file.size > this.maxBytes;

        this.files.push({
          id: this.nextId++,
          file,
          name: file.name,
          status: tooLarge ? 'Too large' : 'Queued',
          message: tooLarge ? 'Over ' + this.formatSize(this.maxBytes) : '',
          progress: 0,
          attempts: 0,
          replayID: null,
        });

        if (tooLarge) {
          this.$emit('uploaded', this.files[this.files.length - 1]);
        }
      });

      this.run();
    },

    // When the game was played, in ms: the date the game puts in the file name (local time),
    // else the parser's, else when the file was last written.
    async playedAt(file) {
      const named = file.name.match(/^(\d{4})-(\d{2})-(\d{2}) (\d{2})\.(\d{2})\.(\d{2})/);
      if (named) {
        const [, year, month, day, hour, minute, second] = named.map(Number);
        return new Date(year, month - 1, day, hour, minute, second).getTime();
      }

      if (this.dateUrl && file.size <= this.maxBytes) {
        try {
          const body = new FormData();
          body.append('file', file);
          const response = await this.$axios.post(this.dateUrl, body);
          const parsed = Date.parse(response.data && response.data.game_date);
          if (!Number.isNaN(parsed)) {
            return parsed;
          }
        } catch (error) {
          // Falls back to the file's own date
        }
      }

      return file.lastModified;
    },

    async run() {
      if (this.running) return;
      this.running = true;

      let next;
      while ((next = this.files.find(file => file.status === 'Queued'))) {
        await this.send(next);

        if (this.isFinished(next.status)) {
          this.$emit('uploaded', next);
        }
      }

      this.running = false;
      this.$emit('finished', {
        uploaded: this.counts.Success || 0,
        duplicates: this.counts.Duplicate || 0,
        failed: this.failedCount,
      });
    },

    async send(entry) {
      entry.status = 'Uploading';
      entry.progress = 0;
      entry.attempts++;

      const body = new FormData();
      body.append('file', entry.file);

      try {
        const response = await this.$axios.post(this.uploadUrl, body, {
          onUploadProgress: event => {
            if (event.total) {
              entry.progress = Math.round((event.loaded / event.total) * 100);
            }
          },
        });

        this.applyResult(entry, response.data);
      } catch (error) {
        await this.applyFailure(entry, error);
      }
    },

    applyResult(entry, data) {
      // The endpoint answers 200 for rejections too, with a body carrying no
      // status — the same shape the desktop client treats as an upload error.
      if (!data || !data.status) {
        entry.status = 'UploadError';
        entry.message = (data && data.Error) ? data.Error : 'The server did not return a status.';
        return;
      }

      entry.replayID = data.replayID || null;
      entry.message = data.status.startsWith('Failure') ? data.status : '';
      entry.status = data.status.startsWith('Failure') ? 'Failure' : data.status;
    },

    async applyFailure(entry, error) {
      const status = error.response ? error.response.status : 0;

      // Its own per-IP ceiling, not the shared API one. Waiting it out is the
      // whole difference between a folder of replays landing and not.
      if (status === 429 && entry.attempts <= 3) {
        const retryAfter = parseInt((error.response.headers || {})['retry-after'], 10);
        await this.countdown(Number.isNaN(retryAfter) ? 60 : retryAfter);
        entry.status = 'Queued';
        return;
      }

      if (status === 429) {
        entry.status = 'Throttled';
        entry.message = 'Still rate limited after three attempts. Try this one again later.';
        return;
      }

      entry.status = status >= 500 ? 'ServerError' : 'UploadError';
      entry.message = status ? 'HTTP ' + status : 'The upload did not reach the server.';
    },

    countdown(seconds) {
      this.waitingSeconds = seconds;

      return new Promise(resolve => {
        const tick = setInterval(() => {
          this.waitingSeconds--;

          if (this.waitingSeconds <= 0) {
            clearInterval(tick);
            this.waitingSeconds = 0;
            resolve();
          }
        }, 1000);
      });
    },

    isFinished(status) {
      return status !== 'Queued' && status !== 'Uploading';
    },

    formatSize(bytes) {
      return Math.round(bytes / (1024 * 1024)) + ' MB';
    },
  },
}
</script>
