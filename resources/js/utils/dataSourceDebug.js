// Each call's X-Data-Source (develop, test and local only), for the database debug box
const MAX_CALLS = 30;
const subscribers = new Set();
let calls = [];

export function recordDataSource(response) {
  const source = response?.headers?.['x-data-source'];
  if (!source) {
    return;
  }
  const url = new URL(response.config?.url || '', window.location.origin);
  calls = [...calls, {
    method: (response.config?.method || 'get').toUpperCase(),
    path: url.pathname,
    source,
  }].slice(-MAX_CALLS);
  subscribers.forEach((callback) => callback(calls));
}

// True on develop, test and local: only they send X-Data-Source
export function dataSourceDebugOn() {
  return calls.length > 0;
}

export function subscribeDataSources(callback) {
  subscribers.add(callback);
  callback(calls);

  return () => subscribers.delete(callback);
}
