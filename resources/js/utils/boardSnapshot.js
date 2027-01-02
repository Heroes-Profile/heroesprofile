import axios from 'axios';

// A published board's row in the public list is drawn from answers saved when it was approved, not from live ones. These record
// every answer its cards get, and give them back

const STATS = '/api/v2/dashboard/stats';
const JOB = '/api/v1/global/status/';

// The database keeps a saved board's fields in its own order, so the same request can come with them in another one
const sorted = value => JSON.stringify(value, (key, part) => part && typeof part === 'object' && !Array.isArray(part)
  ? Object.fromEntries(Object.entries(part).sort(([a], [b]) => (a < b ? -1 : 1)))
  : part);
const keyOf = ({ method, url, params, data }) => [method, url, params ? sorted(params) : '', data ? sorted(JSON.parse(data)) : ''].join(' ');
// Stat cards ask together, a different mix each time, so each ask is kept on its own
const asksOf = ({ data }) => JSON.parse(data).requests.map(({ id, ...ask }) => ({ id, key: `stats ${sorted(ask)}` }));

// Until stop(): { answers, busy, failed } of every request the page sends, other than the admin console's own
export function recordAnswers() {
  const before = axios.defaults.adapter;
  const send = axios.getAdapter(before);
  // A background job's answer comes with a later request: job id => what asked for it
  const jobs = {};
  const record = { answers: {}, busy: 0, failed: 0, stop() { axios.defaults.adapter = before; } };
  axios.defaults.adapter = async config => {
    if (config.url.startsWith('/api/v1/admin/') || config.url.endsWith('/snapshot')) {
      return send(config);
    }
    record.busy++;
    try {
      const response = await send(config);
      const answer = JSON.parse(response.data);
      if (config.url === STATS) {
        asksOf(config).forEach(({ id, key }) => { record.answers[key] = JSON.stringify(answer.results?.[id] || {}); });
      } else if (response.status === 202 || answer?.async) {
        if (answer.job_id) {
          jobs[answer.job_id] ??= keyOf(config);
        }
      } else if (config.url.startsWith(JOB)) {
        const key = jobs[config.url.slice(JOB.length)];
        if (key) {
          record.answers[key] = response.data;
        }
      } else {
        record.answers[keyOf(config)] = response.data;
      }
      return response;
    } catch (error) {
      // The server's per-minute limit: it's asked again
      if (error.response?.status !== 429 && !axios.isCancel(error)) {
        record.failed++;
      }
      throw error;
    } finally {
      record.busy--;
    }
  };
  return record;
}

const saved = {};
let playing = false;

// Answers the page's requests from these, and from any given before. One that isn't there is sent as usual
export function playAnswers(answers) {
  Object.assign(saved, answers);
  if (playing) {
    return;
  }
  playing = true;
  const send = axios.getAdapter(axios.defaults.adapter);
  axios.defaults.adapter = config => {
    const answered = data => Promise.resolve({ data, status: 200, statusText: 'OK', headers: {}, config, request: null });
    if (config.url === STATS) {
      const asks = asksOf(config);
      if (asks.every(({ key }) => saved[key])) {
        return answered(`{"results":{${asks.map(({ id, key }) => `${JSON.stringify(id)}:${saved[key]}`).join()}}}`);
      }
    }
    const found = saved[keyOf(config)];
    return found ? answered(found) : send(config);
  };
}
