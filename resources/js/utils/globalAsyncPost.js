// Quick jobs are picked up within a second or two, then every 5s; about 10 minutes in all
const POLL_DELAYS_MS = [1000, 1500, 2000, 3000];
const DEFAULT_POLL_INTERVAL_MS = 5000;
const DEFAULT_MAX_ATTEMPTS = 123;

const debugSubscribers = new Set();
let latestDebug = { loadMeta: null, loadDebugStatus: null };

// A cached answer being computed again in the background: the page offers a reload once it's done
const refreshSubscribers = new Set();
const watchedRefreshJobs = new Set();

export function subscribeGlobalRefresh(callback) {
  refreshSubscribers.add(callback);

  return () => refreshSubscribers.delete(callback);
}

function watchRefreshJob(axios, jobId) {
  if (!jobId || watchedRefreshJobs.has(jobId)) {
    return;
  }
  watchedRefreshJobs.add(jobId);
  pollGlobalAsyncStatus(axios, jobId)
    .then(() => refreshSubscribers.forEach((callback) => callback(jobId)))
    .catch(() => {});
}

export function getLatestGlobalAsyncDebug() {
  return latestDebug;
}

export function subscribeGlobalAsyncDebug(callback) {
  debugSubscribers.add(callback);
  callback(latestDebug);

  return () => debugSubscribers.delete(callback);
}

function publishGlobalAsyncDebug(status, meta) {
  latestDebug = { loadDebugStatus: status, loadMeta: meta };
  debugSubscribers.forEach((callback) => callback(latestDebug));
}

export function createLoadMeta() {
  return {
    phase: 'idle',
    postUrl: null,
    postStatus: null,
    postHeaders: null,
    postError: null,
    jobId: null,
    pollAttempt: 0,
    pollStatus: null,
    pollHeaders: null,
    pollError: null,
    mode: null,
    startedAt: null,
    finishedAt: null,
    durationMs: null,
    error: null,
  };
}

function formatAxiosError(error) {
  if (error.response) {
    const status = error.response.status;
    const data = error.response.data;
    const message = typeof data === 'object' ? (data.message || data.error || JSON.stringify(data)) : String(data);

    return `HTTP ${status}: ${message}`;
  }

  if (error.code === 'ERR_CANCELED' || error.message?.includes('canceled')) {
    return 'Request canceled';
  }

  return error.message || String(error);
}

function extractDebugHeaders(headers) {
  if (!headers) {
    return null;
  }

  return {
    cacheStatus: headers['x-global-cache-status'] || null,
    asyncMode: headers['x-global-async-mode'] || null,
    jobId: headers['x-global-job-id'] || null,
    cacheBypass: headers['x-global-cache-bypass'] || null,
    dataSource: headers['x-global-data-source'] || null,
  };
}

export function formatResponseHeaders(headers) {
  if (!headers) {
    return 'none';
  }

  const parts = [
    headers.asyncMode ? `X-Global-Async-Mode=${headers.asyncMode}` : null,
    headers.cacheStatus ? `X-Global-Cache-Status=${headers.cacheStatus}` : null,
    headers.jobId ? `X-Global-Job-Id=${headers.jobId}` : null,
    headers.cacheBypass ? `X-Global-Cache-Bypass=${headers.cacheBypass}` : null,
    headers.dataSource ? `X-Global-Data-Source=${headers.dataSource}` : null,
  ].filter(Boolean);

  return parts.length ? parts.join(' | ') : 'none';
}

export function formatLoadMeta(meta) {
  if (!meta) {
    return '';
  }

  const lines = [
    `phase: ${meta.phase}`,
    meta.mode ? `mode: ${meta.mode}` : null,
    meta.postUrl ? `POST: ${meta.postUrl}` : null,
    meta.postStatus ? `POST status: ${meta.postStatus}` : null,
    meta.postHeaders ? `POST headers: ${formatResponseHeaders(meta.postHeaders)}` : null,
    meta.pollHeaders ? `POLL headers: ${formatResponseHeaders(meta.pollHeaders)}` : null,
    meta.jobId ? `job_id: ${meta.jobId}` : null,
    meta.pollAttempt ? `poll attempts: ${meta.pollAttempt}` : null,
    meta.pollStatus ? `poll status: ${meta.pollStatus}` : null,
    meta.durationMs != null ? `duration: ${(meta.durationMs / 1000).toFixed(1)}s` : null,
    meta.error ? `error: ${meta.error}` : null,
  ].filter(Boolean);

  return lines.join(' | ');
}

export async function globalAsyncPost(axios, url, data, options = {}) {
  const { onLoadStatus, loadMeta: externalMeta, ...axiosOptions } = options;
  const meta = externalMeta || createLoadMeta();
  const startedAt = Date.now();
  meta.phase = 'posting';
  meta.postUrl = url;
  meta.startedAt = new Date().toISOString();

  const notify = (message) => {
    meta.durationMs = Date.now() - startedAt;
    const status = message || formatLoadMeta(meta);
    publishGlobalAsyncDebug(status, meta);
    if (onLoadStatus) {
      onLoadStatus(status, meta);
    }
  };

  notify('POST sent — waiting for response...');

  try {
    const response = await axios.post(url, data, axiosOptions);
    meta.postStatus = response.status;
    meta.postHeaders = extractDebugHeaders(response.headers);

    if (response.status === 202 || response.data?.async) {
      meta.phase = 'polling';
      meta.mode = 'async-polled';
      meta.jobId = response.data?.job_id || null;
      notify(`POST returned ${response.status} (job_id: ${meta.jobId}) — ${formatResponseHeaders(meta.postHeaders)} — polling...`);

      const polled = await pollGlobalAsyncStatus(axios, meta.jobId, axiosOptions, meta, notify);

      meta.phase = 'complete';
      meta.finishedAt = new Date().toISOString();
      meta.durationMs = Date.now() - startedAt;
      notify(`Complete after ${meta.pollAttempt} poll(s)`);

      return polled;
    }

    // Validation failures come back as a 200 with a status, not an HTTP error
    if (typeof response.data?.status === 'string' && response.data.status.startsWith('failure')) {
      throw new Error(`${url}: ${response.data.status}`);
    }

    watchRefreshJob(axios, response.headers?.['x-global-refresh-job']);

    meta.phase = 'complete';
    meta.mode = meta.postHeaders?.cacheStatus === 'fresh' ? 'cache-fresh' : 'direct-sync';
    meta.finishedAt = new Date().toISOString();
    meta.durationMs = Date.now() - startedAt;
      notify(`POST returned ${response.status} (${meta.mode}) — ${formatResponseHeaders(meta.postHeaders)}`);

    return response;
  } catch (error) {
    meta.phase = 'error';
    meta.postError = formatAxiosError(error);
    meta.error = meta.postError;
    meta.finishedAt = new Date().toISOString();
    meta.durationMs = Date.now() - startedAt;
    notify(`Error: ${meta.error}`);
    throw error;
  }
}

async function pollGlobalAsyncStatus(
  axios,
  jobId,
  options = {},
  meta = null,
  notify = null,
  maxAttempts = DEFAULT_MAX_ATTEMPTS,
  intervalMs = DEFAULT_POLL_INTERVAL_MS
) {
  if (!jobId) {
    throw new Error('Missing async job id.');
  }

  for (let attempt = 0; attempt < maxAttempts; attempt++) {
    await new Promise((resolve) => setTimeout(resolve, POLL_DELAYS_MS[attempt] ?? intervalMs));

    if (meta) {
      meta.pollAttempt = attempt + 1;
    }

    try {
      if (notify) {
        notify(`Polling job ${jobId} — attempt ${attempt + 1}...`);
      }

      const response = await axios.get(`/api/v1/global/status/${jobId}`, options);
      const responseHeaders = extractDebugHeaders(response.headers);

      if (meta) {
        meta.pollStatus = response.data?.status || (response.status === 200 ? 'complete' : null);
        meta.pollHeaders = responseHeaders;
      }

      if (response.status === 200 && !response.data?.async) {
        if (notify && meta) {
          notify(`Poll complete — ${formatResponseHeaders(meta.pollHeaders)}`);
        }
        return response;
      }

      if (response.data?.status === 'failed') {
        throw new Error(response.data.error || 'Global query failed.');
      }

      if (response.data?.status === 'not_found') {
        throw new Error('Global query job not found.');
      }
    } catch (error) {
      // A cancel has no status either, but must stop the polling rather than retry
      if (axios.isCancel(error)) {
        throw error;
      }

      const httpStatus = error.response?.status ?? null;

      if (meta) {
        meta.pollError = formatAxiosError(error);
      }

      if (httpStatus === 524 || error.code === 'ECONNABORTED' || !httpStatus) {
        continue;
      }

      throw error;
    }
  }

  throw new Error('Timed out waiting for global query results.');
}
