(() => {
  const toast = document.querySelector('[data-pres-background-toast]');
  if (!toast || !('indexedDB' in window)) return;

  const userId = String(toast.dataset.userId || '');
  const openUrl = toast.dataset.openUrl || '';
  const title = toast.querySelector('[data-pres-background-title]');
  const detail = toast.querySelector('[data-pres-background-detail]');
  const link = toast.querySelector('[data-pres-background-open]');
  const close = toast.querySelector('[data-pres-background-close]');
  const dbName = 'ischool-teacher-presentation';
  const storeName = 'jobs';
  const dbPromise = new Promise((resolve, reject) => {
    const request = indexedDB.open(dbName, 1);
    request.onupgradeneeded = () => {
      if (!request.result.objectStoreNames.contains(storeName)) request.result.createObjectStore(storeName, { keyPath: 'id' });
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
  });

  const readJobs = async () => {
    const db = await dbPromise;
    return new Promise((resolve, reject) => {
      const request = db.transaction(storeName, 'readonly').objectStore(storeName).getAll();
      request.onsuccess = () => resolve(request.result || []);
      request.onerror = () => reject(request.error);
    });
  };

  const isCurrentDeck = (job) => {
    if (!openUrl) return false;
    try {
      const current = new URL(window.location.href);
      const destination = new URL(openUrl, window.location.href);
      return current.pathname === destination.pathname && current.searchParams.get('lesson_plan_id') === String(job.planId);
    } catch { return false; }
  };

  const dismissKey = (job) => `ischool.presentation.dismissed.${job.id}`;
  const renderJob = (job) => {
    if (!job || String(job.userId) !== userId || isCurrentDeck(job)) {
      toast.hidden = true;
      return;
    }
    const terminal = job.status === 'ready' || job.status === 'error';
    const age = Date.now() - Number(job.updatedAt || 0);
    if (terminal && age > 30 * 60 * 1000) {
      toast.hidden = true;
      return;
    }
    try {
      if (sessionStorage.getItem(dismissKey(job)) === '1') {
        toast.hidden = true;
        return;
      }
    } catch { /* The status remains available if session storage is disabled. */ }

    title.textContent = job.status === 'ready'
      ? `Presentation ready · ${job.title || 'Lesson slide deck'}`
      : job.status === 'error'
        ? `Presentation needs attention · ${job.title || 'Lesson slide deck'}`
        : `Generating presentation · ${job.title || 'Lesson slide deck'}`;
    detail.textContent = job.detail || 'The slide storyboard is being prepared in the background.';
    link.hidden = !terminal;
    link.textContent = job.status === 'error' ? 'Return to deck' : 'Review slide deck';
    const destination = new URL(openUrl, window.location.href);
    destination.searchParams.set('lesson_plan_id', String(job.planId));
    link.href = destination.href;
    toast.dataset.state = job.status === 'error' ? 'error' : job.status === 'ready' ? 'ready' : 'working';
    toast.dataset.jobId = job.id;
    toast.hidden = false;
  };

  const refresh = async () => {
    try {
      const jobs = await readJobs();
      const ownJobs = jobs.filter((job) => String(job.userId) === userId);
      const active = ownJobs.filter((job) => job.status === 'running').sort((a, b) => b.updatedAt - a.updatedAt)[0];
      const recent = ownJobs.filter((job) => job.status === 'ready' || job.status === 'error').sort((a, b) => b.updatedAt - a.updatedAt)[0];
      renderJob(active || recent || null);
    } catch { /* Keep dashboard pages usable if background storage is unavailable. */ }
  };

  close?.addEventListener('click', () => {
    try { if (toast.dataset.jobId) sessionStorage.setItem(`ischool.presentation.dismissed.${toast.dataset.jobId}`, '1'); } catch { /* Ignore unavailable session storage. */ }
    toast.hidden = true;
  });

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.addEventListener('message', (event) => {
      if (event.data?.type === 'ISCHOOL_PRESENTATION_JOB_UPDATE' && String(event.data.job?.userId) === userId) refresh();
    });
  }
  refresh();
  window.setInterval(refresh, 2500);
})();
