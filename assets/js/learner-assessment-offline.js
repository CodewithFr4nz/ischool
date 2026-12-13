(() => {
  const root = document.querySelector('[data-learner-assessment]');
  if (!root) return;
  const form = root.querySelector('[data-assessment-answer-form]');
  const status = root.querySelector('[data-assessment-save-status]');
  const saveButton = root.querySelector('[data-assessment-save-draft]');
  const submitButton = root.querySelector('[data-assessment-submit]');
  if (!form || !status) return;

  const assessmentId = String(root.dataset.assessmentId || '');
  const learnerId = String(root.dataset.learnerId || '');
  const draftKey = `${learnerId}:${assessmentId}`;
  const databaseName = 'ischool-learner-assessment-drafts';
  let databasePromise;
  let saveTimer = 0;
  let syncQueue = Promise.resolve();

  const openDatabase = () => {
    if (databasePromise) return databasePromise;
    databasePromise = new Promise((resolve, reject) => {
      if (!('indexedDB' in window)) { reject(new Error('Local browser storage is unavailable.')); return; }
      const request = indexedDB.open(databaseName, 1);
      request.onupgradeneeded = () => {
        const db = request.result;
        if (!db.objectStoreNames.contains('drafts')) db.createObjectStore('drafts', { keyPath: 'id' });
      };
      request.onsuccess = () => resolve(request.result);
      request.onerror = () => reject(request.error || new Error('Local browser storage could not open.'));
    });
    return databasePromise;
  };
  const readLocalDraft = async () => {
    try {
      const db = await openDatabase();
      return await new Promise((resolve, reject) => {
        const request = db.transaction('drafts', 'readonly').objectStore('drafts').get(draftKey);
        request.onsuccess = () => resolve(request.result || null);
        request.onerror = () => reject(request.error);
      });
    } catch {
      try { return JSON.parse(localStorage.getItem(`ischool-assessment:${draftKey}`) || 'null'); } catch { return null; }
    }
  };
  const writeLocalDraft = async (record) => {
    try {
      const db = await openDatabase();
      await new Promise((resolve, reject) => {
        const transaction = db.transaction('drafts', 'readwrite');
        transaction.objectStore('drafts').put(record);
        transaction.oncomplete = resolve;
        transaction.onerror = () => reject(transaction.error);
        transaction.onabort = () => reject(transaction.error);
      });
    } catch {
      localStorage.setItem(`ischool-assessment:${draftKey}`, JSON.stringify(record));
    }
  };
  const removeLocalDraft = async () => {
    try {
      const db = await openDatabase();
      await new Promise((resolve, reject) => {
        const transaction = db.transaction('drafts', 'readwrite');
        transaction.objectStore('drafts').delete(draftKey);
        transaction.oncomplete = resolve;
        transaction.onerror = () => reject(transaction.error);
      });
    } catch { localStorage.removeItem(`ischool-assessment:${draftKey}`); }
  };
  const collectAnswers = () => {
    const answers = {};
    form.querySelectorAll('[data-assessment-question]').forEach((question) => {
      const itemId = question.dataset.assessmentQuestion;
      const checked = question.querySelector('input[type="radio"]:checked');
      const text = question.querySelector('textarea');
      answers[itemId] = checked ? checked.value : (text?.value || '');
    });
    return answers;
  };
  const applyAnswers = (answers) => {
    if (!answers || typeof answers !== 'object') return;
    Object.entries(answers).forEach(([itemId, answer]) => {
      const question = form.querySelector(`[data-assessment-question="${CSS.escape(itemId)}"]`);
      if (!question) return;
      const radio = Array.from(question.querySelectorAll('input[type="radio"]')).find((input) => input.value === String(answer));
      if (radio) radio.checked = true;
      const textarea = question.querySelector('textarea');
      if (textarea) textarea.value = String(answer);
    });
  };
  const setStatus = (message, state = '') => {
    status.textContent = message;
    status.classList.toggle('is-saved', state === 'saved');
    status.classList.toggle('is-offline', state === 'offline');
  };
  const saveLocally = async () => {
    const record = { id: draftKey, learnerId, assessmentId, answers: collectAnswers(), savedAt: Date.now(), syncedAt: 0 };
    await writeLocalDraft(record);
    setStatus(navigator.onLine ? 'Draft saved on this device.' : 'Offline: draft saved on this device. It will sync when you reconnect.', navigator.onLine ? 'saved' : 'offline');
    return record;
  };
  const sendToServer = (record, action = 'save_assessment_draft') => {
    const send = async () => {
      if (!navigator.onLine) return false;
      if (action === 'submit_assessment') submitButton.disabled = true;
      try {
        const body = new FormData();
        body.append('_tab', root.dataset.csrfTab || '');
        body.append('_csrf', root.dataset.csrfToken || '');
        body.append('action', action);
        body.append('assessment_id', assessmentId);
        body.append('answers', JSON.stringify(record.answers));
        const response = await fetch(root.dataset.saveUrl, { method: 'POST', body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.message || 'Answers could not sync.');
        if (action === 'submit_assessment') {
          await removeLocalDraft();
          const confirmation = document.createElement('div');
          confirmation.className = 'learner-assessment-confirmation';
          const scoreMessage = result.attempt?.auto_score !== null && result.attempt?.auto_score !== undefined ? ` Your automatic score is ${result.attempt.auto_score}.` : '';
          confirmation.innerHTML = `<p class="eyebrow">ASSESSMENT SUBMITTED</p><h3>Your answers were submitted</h3><p>Your teacher can review your responses.${scoreMessage}</p>`;
          form.replaceWith(confirmation);
          setStatus('Assessment submitted.', 'saved');
        } else {
          record.syncedAt = Date.now();
          await writeLocalDraft(record);
          setStatus('Draft saved to your account and this device.', 'saved');
        }
        return true;
      } catch (error) {
        setStatus(error.message || 'Your answers remain saved on this device. Try syncing again when you are online.', 'offline');
        return false;
      } finally {
        if (submitButton) submitButton.disabled = !form.isConnected;
      }
    };
    const request = syncQueue.then(send, send);
    syncQueue = request.then(() => undefined, () => undefined);
    return request;
  };
  const syncDraft = async () => {
    const localDraft = await readLocalDraft();
    if (!localDraft || !navigator.onLine || localDraft.syncedAt >= localDraft.savedAt) return;
    await sendToServer(localDraft);
  };
  const queueDraftSave = () => {
    window.clearTimeout(saveTimer);
    saveTimer = window.setTimeout(async () => {
      try {
        const record = await saveLocally();
        if (navigator.onLine) await sendToServer(record);
      } catch {
        setStatus('This browser could not save a local draft. Keep this page open and reconnect before leaving.', 'offline');
      }
    }, 300);
  };

  readLocalDraft().then((localDraft) => {
    if (!localDraft || !localDraft.answers) return;
    const serverTime = Date.parse(root.dataset.serverUpdated || '') || 0;
    if ((Number(localDraft.savedAt) || 0) > serverTime) {
      applyAnswers(localDraft.answers);
      setStatus('Restored the newest draft from this device.', navigator.onLine ? 'saved' : 'offline');
      if (navigator.onLine && Number(localDraft.syncedAt || 0) < Number(localDraft.savedAt || 0)) syncDraft();
    }
  });
  form.addEventListener('input', queueDraftSave);
  form.addEventListener('change', queueDraftSave);
  saveButton?.addEventListener('click', async () => {
    window.clearTimeout(saveTimer);
    try {
      const record = await saveLocally();
      if (navigator.onLine) await sendToServer(record);
    } catch { setStatus('This browser could not save a local draft.', 'offline'); }
  });
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    window.clearTimeout(saveTimer);
    const answers = collectAnswers();
    const unanswered = Object.values(answers).findIndex((answer) => !String(answer).trim());
    if (unanswered !== -1) {
      const firstQuestion = form.querySelectorAll('[data-assessment-question]')[unanswered];
      firstQuestion?.scrollIntoView({ behavior: 'smooth', block: 'center' });
      setStatus('Answer every question before submitting.', 'offline');
      return;
    }
    const record = { id: draftKey, learnerId, assessmentId, answers, savedAt: Date.now(), syncedAt: 0 };
    try { await writeLocalDraft(record); } catch {}
    if (!navigator.onLine) {
      setStatus('You are offline. Your answers are saved as a draft on this device; reconnect to submit.', 'offline');
      return;
    }
    submitButton.disabled = true;
    await sendToServer(record, 'submit_assessment');
  });
  window.addEventListener('online', syncDraft);
  window.addEventListener('offline', () => setStatus('Offline: answers continue saving on this device.', 'offline'));
  if (navigator.onLine) syncDraft();
})();
