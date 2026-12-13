const DB_NAME = 'ischool-teacher-presentation';
const DB_VERSION = 1;
const STORE_NAME = 'jobs';

self.addEventListener('install', (event) => {
  event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
  event.waitUntil(self.clients.claim());
});

const openDatabase = () => new Promise((resolve, reject) => {
  const request = indexedDB.open(DB_NAME, DB_VERSION);
  request.onupgradeneeded = () => {
    const database = request.result;
    if (!database.objectStoreNames.contains(STORE_NAME)) database.createObjectStore(STORE_NAME, { keyPath: 'id' });
  };
  request.onsuccess = () => resolve(request.result);
  request.onerror = () => reject(request.error || new Error('Could not open slide generation storage.'));
});

const saveJob = async (job) => {
  const database = await openDatabase();
  return new Promise((resolve, reject) => {
    const transaction = database.transaction(STORE_NAME, 'readwrite');
    transaction.objectStore(STORE_NAME).put(job);
    transaction.oncomplete = () => { database.close(); resolve(); };
    transaction.onerror = () => { database.close(); reject(transaction.error || new Error('Could not save slide generation status.')); };
    transaction.onabort = () => { database.close(); reject(transaction.error || new Error('Slide generation status storage was interrupted.')); };
  });
};

const publicJob = (job) => ({
  id: job.id,
  userId: job.userId,
  planId: job.planId,
  title: job.title,
  summary: job.summary,
  provider: job.provider,
  model: job.model,
  status: job.status,
  stage: job.stage,
  detail: job.detail,
  createdAt: job.createdAt,
  updatedAt: job.updatedAt,
});

const announce = async (job) => {
  const clients = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
  const message = { type: 'ISCHOOL_PRESENTATION_JOB_UPDATE', job: publicJob(job) };
  clients.forEach((client) => client.postMessage(message));
};

const updateJob = async (job, status, stage, detail) => {
  job.status = status;
  job.stage = stage;
  job.detail = detail;
  job.updatedAt = Date.now();
  await saveJob(job);
  await announce(job);
};

const runGeneration = async (data, port) => {
  const job = {
    id: String(data.jobId || ''),
    userId: String(data.userId || ''),
    planId: String(data.planId || ''),
    title: String(data.title || 'Lesson slide deck').slice(0, 180),
    summary: String(data.summary || '').slice(0, 500),
    provider: String(data.provider || ''),
    model: String(data.model || '').slice(0, 160),
    requestedCount: Number(data.requestedCount) || 0,
    teacherEmphasis: String(data.teacherEmphasis || '').slice(0, 1000),
    status: 'running',
    stage: 'prepare',
    detail: 'Preparing the saved lesson brief for the selected AI model.',
    createdAt: Date.now(),
    updatedAt: Date.now(),
  };
  let acknowledged = false;

  try {
    if (!job.id || !job.userId || !job.planId || !data.provider || !data.model || !data.prompt || !data.schema || !data.apiEndpoint || !data.csrfToken || !data.csrfTab || !job.requestedCount) {
      throw new Error('The slide generation request is missing required information. Return to the lesson and try again.');
    }
    const endpoint = new URL(data.apiEndpoint, self.location.href);
    if (endpoint.origin !== self.location.origin) throw new Error('The AI request endpoint is outside this iSchool site. Return to the lesson and try again.');

    await saveJob(job);
    acknowledged = true;
    try { port?.postMessage({ accepted: true, jobId: job.id }); } catch { /* Navigation may close the page before it receives the acknowledgement. */ }
    await announce(job);

    const providerLabel = job.provider === 'claude' ? 'Claude' : job.provider === 'openai' ? 'OpenAI' : 'Gemini';
    await updateJob(job, 'running', 'connect', `Connecting to ${providerLabel} through the iSchool server.`);
    await updateJob(job, 'running', 'generate', `${providerLabel} is drafting ${job.requestedCount} slides using the lesson goals, readiness profile, and teacher emphasis.`);

    const response = await fetch(endpoint.href, {
      method: 'POST',
      credentials: 'include',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': String(data.csrfToken), 'X-CSRF-Tab': String(data.csrfTab) },
      body: JSON.stringify({ action: 'generate', provider: job.provider, model: job.model, prompt: data.prompt, schema: data.schema }),
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok || !result.ok) throw new Error(result?.error || `${providerLabel} request failed (${response.status}).`);

    await updateJob(job, 'running', 'check', 'Checking that the storyboard has the requested slides, editable layouts, visual briefs, and speaker notes.');
    const output = String(result.text || '');
    if (!output) throw new Error(`${providerLabel} returned no slide storyboard. Try again.`);
    let storyboard;
    try { storyboard = JSON.parse(output); }
    catch { throw new Error(`${providerLabel} returned a response that could not be read as a slide storyboard. Try again.`); }
    if (!Array.isArray(storyboard.slides) || storyboard.slides.length !== job.requestedCount) {
      throw new Error(`${providerLabel} did not return the requested number of slides. Try again.`);
    }

    job.result = storyboard;
    job.status = 'ready';
    job.stage = 'preview';
    job.detail = `The ${providerLabel} storyboard is ready. Return to this lesson to review and edit the slides before downloading.`;
    job.updatedAt = Date.now();
    await saveJob(job);
    await announce(job);
  } catch (error) {
    job.status = 'error';
    job.stage = 'error';
    job.detail = error?.message || 'The slide deck could not be generated. Check AI Connections and try again.';
    job.updatedAt = Date.now();
    try {
      await saveJob(job);
      await announce(job);
    } catch { /* Preserve the original request failure if local storage is unavailable. */ }
    if (!acknowledged) {
      try { port?.postMessage({ accepted: false, jobId: job.id, error: job.detail }); } catch { /* The initiating page may already have navigated away. */ }
    }
  }
};

self.addEventListener('message', (event) => {
  const data = event.data;
  if (data?.type !== 'ISCHOOL_GENERATE_PRESENTATION') return;
  const task = runGeneration(data, event.ports[0]);
  event.waitUntil(task);
});
