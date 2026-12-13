(() => {
  const root = document.querySelector('[data-teacher-presentation]');
  if (!root) return;

  const plan = (() => { try { return JSON.parse(root.dataset.plan || '{}'); } catch { return {}; } })();
  const audienceInput = root.querySelector('[data-pres-audience]');
  const status = root.querySelector('[data-pres-status]');
  const slideContainer = root.querySelector('[data-pres-slides]');
  const emptySlideMessage = slideContainer.querySelector('.presentation-empty');
  const generationProgress = root.querySelector('[data-pres-generation-progress]');
  const generationProgressTitle = root.querySelector('[data-pres-generation-title]');
  const generationProgressDetail = root.querySelector('[data-pres-generation-detail]');
  const generationProgressSummary = root.querySelector('[data-pres-generation-summary]');
  const generationProgressEmphasis = root.querySelector('[data-pres-generation-emphasis]');
  const generationProgressSteps = Array.from(root.querySelectorAll('[data-pres-generation-step]'));
  const pagination = root.querySelector('[data-pres-pagination]');
  const previousSlideButton = root.querySelector('[data-pres-prev]');
  const nextSlideButton = root.querySelector('[data-pres-next]');
  const currentSlideLabel = root.querySelector('[data-pres-page-current]');
  const totalSlideLabel = root.querySelector('[data-pres-page-total]');
  const generateButton = root.querySelector('[data-pres-generate]');
  const downloadButton = root.querySelector('[data-pres-download]');
  const autoSaveStatus = root.querySelector('[data-pres-autosave-status]');
  const retrySaveButton = root.querySelector('[data-pres-retry-save]');
  const reviewButton = root.querySelector('[data-pres-mark-reviewed]');
  const createTopicsButton = root.querySelector('[data-pres-create-topics]');
  const reviewStatus = root.querySelector('[data-pres-review-status]');
  const topicSuggestions = root.querySelector('[data-pres-topic-suggestions]');
  const countLabel = root.querySelector('[data-pres-count]');
  const userId = String(root.dataset.userId || '');
  const planId = String(root.dataset.planId || '');
  const storageReady = root.dataset.storageReady === '1';
  const initialServerSavedAt = Number(root.dataset.savedAtMs || 0);
  const existingTopics = (() => { try { const topics = JSON.parse(root.dataset.existingTopics || '[]'); return Array.isArray(topics) ? topics.map(String) : []; } catch { return []; } })();
  const dbName = 'ischool-teacher-presentation';
  const storeName = 'jobs';
  const deckStorageName = `ischool.presentation.deck.v1.${userId}.${planId}`;
  const layouts = {
    cover: 'Cover', concept: 'Concept visual', steps: 'Steps / process', compare: 'Compare',
    activity: 'Learner activity', check: 'Check for understanding', summary: 'Summary / exit ticket',
  };
  const layoutValues = Object.keys(layouts);
  const visualValues = ['diagram', 'sequence', 'cycle', 'cause_effect', 'compare'];
  const generationStepIndexes = { prepare: 0, generate: 1, check: 2, preview: 3 };
  const generationStages = {
    prepare: { title: 'Preparing your slide brief', detail: 'Organizing the saved lesson, class readiness profile, and teacher emphasis for the presentation request.', step: 0 },
    connect: { title: 'Connecting to your selected provider', detail: 'Sending the lesson brief through the secure iSchool server. You can continue to other dashboard pages while the background request runs.', step: 1 },
    generate: { title: 'Your AI model is drafting the presentation', detail: 'The selected model is building the requested slides with a teaching sequence, differentiated practice, visual directions, and speaker notes.', step: 1 },
    check: { title: 'Checking the storyboard', detail: 'Checking that the response contains the requested slide count, supported layouts, visual briefs, and speaker notes.', step: 2 },
    preview: { title: 'Slide storyboard ready to review', detail: 'The response passed the slide checks and is loaded into the editable preview.', step: 4 },
    error: { title: 'Slide deck generation needs attention', detail: '', step: -1 },
  };
  const profileLabels = {
    mixed: 'Mixed readiness', needs_support: 'Most learners need additional support',
    on_track: 'Most learners are on track for this target', ready_to_extend: 'Most learners are ready for extension',
  };
  let slides = [];
  let loadedJobId = '';
  let currentSlideIndex = 0;
  let jobsDatabase = null;
  let serverSavedAt = initialServerSavedAt;
  let serverReviewedAt = String(root.dataset.reviewedAt || '');
  let serverDeckDirty = initialServerSavedAt < 1;
  let autoSaveTimer = 0;
  let autoSaveRunning = false;
  let autoSaveAgain = false;
  let deckEditVersion = 0;

  const openJobsDatabase = () => new Promise((resolve, reject) => {
    const request = indexedDB.open(dbName, 1);
    request.onupgradeneeded = () => {
      if (!request.result.objectStoreNames.contains(storeName)) request.result.createObjectStore(storeName, { keyPath: 'id' });
    };
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error || new Error('Could not open slide generation storage.'));
  });
  const jobsDatabasePromise = 'indexedDB' in window
    ? openJobsDatabase()
    : Promise.reject(new Error('This browser cannot save slide generation progress.'));
  jobsDatabasePromise.then((database) => { jobsDatabase = database; }).catch(() => {});
  const readJobs = async () => {
    const database = await jobsDatabasePromise;
    return new Promise((resolve, reject) => {
      const request = database.transaction(storeName, 'readonly').objectStore(storeName).getAll();
      request.onsuccess = () => resolve(request.result || []);
      request.onerror = () => reject(request.error || new Error('Could not read slide generation status.'));
    });
  };
  const readLocalDeck = () => {
    try {
      const value = localStorage.getItem(deckStorageName);
      return value ? JSON.parse(value) : null;
    } catch { return null; }
  };
  const workerReady = (() => {
    if (!('serviceWorker' in navigator) || !root.dataset.workerUrl) return Promise.reject(new Error('This browser cannot run slide generation in the background. Use a browser that supports service workers.'));
    return navigator.serviceWorker.register(root.dataset.workerUrl)
      .then(() => navigator.serviceWorker.ready)
      .then((registration) => {
        if (!registration.active) throw new Error('The background slide generator is not ready yet. Refresh this page and try again.');
        return registration;
      });
  })();
  jobsDatabasePromise.catch(() => {});
  workerReady.catch(() => {});

  const make = (tag, className = '', text = '') => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== '') node.textContent = text;
    return node;
  };
  const setStatus = (message, state = '') => { status.textContent = message; status.dataset.state = state; };
  const setGenerationProgress = (stage, detail = '') => {
    const stageInfo = generationStages[stage] || generationStages.prepare;
    generationProgress.hidden = false;
    generationProgress.dataset.stage = stage;
    generationProgress.setAttribute('aria-busy', ['prepare', 'connect', 'generate', 'check'].includes(stage) ? 'true' : 'false');
    if (emptySlideMessage && ['prepare', 'connect', 'generate', 'check'].includes(stage)) emptySlideMessage.hidden = true;
    if (emptySlideMessage && stage === 'error' && !slides.length) emptySlideMessage.hidden = false;
    generationProgressTitle.textContent = stageInfo.title;
    generationProgressDetail.textContent = detail || stageInfo.detail;
    const lessonTitle = plan.meta?.lessonTitle || plan.lessonTitle || root.dataset.planTitle || 'Lesson slide deck';
    const subject = plan.meta?.subject || plan.subject || 'Learning area';
    const grade = plan.meta?.gradeLevel || plan.gradeLevel || '';
    const count = Math.max(5, Math.min(12, Math.round(Number(root.querySelector('[data-pres-slide-count]').value) || 8)));
    const readiness = profileLabels[plan.meta?.readinessProfile] || profileLabels.mixed;
    const aggregateCounts = [
      ['Needs support', plan.meta?.readinessNeedsSupport],
      ['Working toward target', plan.meta?.readinessOnTrack],
      ['Ready to extend', plan.meta?.readinessExtend],
    ].filter(([, value]) => value !== null && value !== undefined && value !== '').map(([label, value]) => `${label}: ${value}`).join(' · ');
    generationProgressSummary.textContent = `${lessonTitle} · ${grade} ${subject} · ${count} slides · ${readiness}${aggregateCounts ? ` · ${aggregateCounts}` : ''}`;
    const emphasis = root.querySelector('[data-pres-audience]').value.trim();
    generationProgressEmphasis.textContent = `Teacher emphasis: ${emphasis || 'Use an engaging hook, clear teaching visuals, flexible practice, and a short check for understanding.'}`;
    generationProgressSteps.forEach((step) => {
      const index = generationStepIndexes[step.dataset.presGenerationStep] ?? -1;
      const current = stageInfo.step;
      step.dataset.state = stage === 'error' ? 'upcoming' : index < current ? 'done' : index === current ? 'active' : 'upcoming';
    });
  };
  const addField = (parent, labelText, input) => {
    const label = make('label', 'presentation-slide-field');
    label.append(document.createTextNode(labelText), input);
    parent.append(label);
    return input;
  };
  const createSlidePreview = (slide, index) => {
    const preview = make('div', 'presentation-slide-preview');
    preview.setAttribute('aria-label', `Slide ${index + 1} design preview`);
    const top = make('div', 'presentation-slide-preview-top');
    const banner = make('img', 'presentation-slide-preview-banner');
    banner.src = root.dataset.logoUrl;
    banner.alt = '';
    const brand = make('div', 'presentation-slide-preview-brand', 'DEPED · SCHOOLS DIVISION OF SOUTHERN LEYTE');
    const title = make('h3', 'presentation-slide-preview-title');
    const subtitle = make('p', 'presentation-slide-preview-subtitle');
    top.append(banner, brand, title, subtitle);
    const content = make('div', 'presentation-slide-preview-content');
    const points = make('ul', 'presentation-slide-preview-points');
    const visual = make('div', 'presentation-slide-preview-visual');
    content.append(points, visual);
    const footer = make('div', 'presentation-slide-preview-footer', `${plan.meta?.subject || 'Learning area'} · ${plan.meta?.gradeLevel || ''} · ${index + 1} / ${slides.length}`);
    preview.append(top, content, footer);
    const refresh = () => {
      preview.dataset.layout = slide.layout || 'concept';
      title.textContent = slide.title || `Lesson slide ${index + 1}`;
      subtitle.textContent = [plan.meta?.subject, plan.meta?.gradeLevel, plan.meta?.topic].filter(Boolean).join(' · ');
      points.replaceChildren();
      const body = (Array.isArray(slide.body) ? slide.body : String(slide.body || '').split(/\n+/)).filter(Boolean).slice(0, 4);
      body.forEach((item, pointIndex) => {
        const label = slide.layout === 'activity' ? ['Try together', 'Practice', 'Challenge'][pointIndex] : '';
        points.append(make('li', '', label ? `${label}: ${item}` : item));
      });
      visual.textContent = slide.visualBrief || 'Add a visual brief to guide the editable diagram.';
      visual.setAttribute('aria-label', `Visual idea: ${visual.textContent}`);
    };
    refresh();
    return { preview, refresh };
  };
  const persistDeckState = () => {
    if (!loadedJobId) return;
    const snapshot = {
      jobId: loadedJobId,
      slides: JSON.parse(JSON.stringify(slides)),
      currentSlideIndex,
      updatedAt: Date.now(),
    };
    try { localStorage.setItem(deckStorageName, JSON.stringify(snapshot)); } catch { /* IndexedDB remains the fallback when local storage is unavailable. */ }
    if (!jobsDatabase) return;
    try {
      const transaction = jobsDatabase.transaction(storeName, 'readwrite');
      const store = transaction.objectStore(storeName);
      const request = store.get(loadedJobId);
      request.onsuccess = () => {
        const job = request.result;
        if (!job || job.status !== 'ready') return;
        job.editedSlides = snapshot.slides;
        job.currentSlideIndex = snapshot.currentSlideIndex;
        job.deckUpdatedAt = snapshot.updatedAt;
        store.put(job);
      };
    } catch { /* The synchronous browser snapshot is still available after refresh. */ }
  };

  const renderSlides = () => {
    slideContainer.replaceChildren();
    if (!slides.length) {
      currentSlideIndex = 0;
      slideContainer.append(make('div', 'presentation-empty', 'Design a slide deck from this saved lesson plan to begin.'));
    } else {
      currentSlideIndex = Math.max(0, Math.min(currentSlideIndex, slides.length - 1));
      const index = currentSlideIndex;
      const slide = slides[index];
      const card = make('article', 'presentation-slide-card');
      card.dataset.layout = slide.layout || 'concept';
      const heading = make('div', 'presentation-slide-heading');
      heading.append(make('span', 'approved-tool-step', String(index + 1)));
      heading.append(make('strong', 'presentation-slide-layout-label', layouts[slide.layout] || layouts.concept));
      const remove = make('button', 'tos-remove-row', 'Remove');
      remove.type = 'button';
      remove.addEventListener('click', () => {
        slides.splice(index, 1);
        currentSlideIndex = Math.min(currentSlideIndex, Math.max(0, slides.length - 1));
        renderSlides();
        persistDeckState();
        scheduleSystemSave();
      });
      heading.append(remove); card.append(heading);
      const slidePreview = createSlidePreview(slide, index);
      card.append(slidePreview.preview);

      const title = addField(card, 'Slide title', make('input'));
      title.type = 'text'; title.maxLength = 150; title.value = slide.title || '';
      title.addEventListener('input', () => { slides[index].title = title.value; slidePreview.refresh(); persistDeckState(); scheduleSystemSave(); });

      const layout = make('select');
      layoutValues.forEach((value) => { const option = make('option', '', layouts[value]); option.value = value; layout.append(option); });
      layout.value = layoutValues.includes(slide.layout) ? slide.layout : 'concept';
      layout.addEventListener('change', () => {
        slides[index].layout = layout.value; card.dataset.layout = layout.value;
        heading.querySelector('.presentation-slide-layout-label').textContent = layouts[layout.value];
        slidePreview.refresh(); persistDeckState(); scheduleSystemSave();
      });
      addField(card, 'Layout', layout);

      const visualKind = make('select');
      visualValues.forEach((value) => { const option = make('option', '', value.replace('_', ' ')); option.value = value; visualKind.append(option); });
      visualKind.value = visualValues.includes(slide.visualKind) ? slide.visualKind : 'diagram';
      visualKind.addEventListener('change', () => { slides[index].visualKind = visualKind.value; persistDeckState(); scheduleSystemSave(); });
      addField(card, 'Visual type', visualKind);

      const visualBrief = addField(card, 'Visual brief', make('input'));
      visualBrief.type = 'text'; visualBrief.maxLength = 240; visualBrief.value = slide.visualBrief || '';
      visualBrief.placeholder = 'What should learners see or notice?';
      visualBrief.addEventListener('input', () => { slides[index].visualBrief = visualBrief.value; slidePreview.refresh(); persistDeckState(); scheduleSystemSave(); });

      const body = addField(card, 'Slide text · one point per line', make('textarea'));
      body.rows = Math.min(7, Math.max(3, (slide.body || []).length + 1)); body.maxLength = 1800;
      body.value = Array.isArray(slide.body) ? slide.body.join('\n') : String(slide.body || '');
      body.placeholder = 'Keep points short and readable on a projector.';
      body.addEventListener('input', () => { slides[index].body = body.value.split(/\n+/).map((line) => line.trim()).filter(Boolean); slidePreview.refresh(); persistDeckState(); scheduleSystemSave(); });

      const notes = addField(card, 'Speaker notes', make('textarea'));
      notes.rows = 3; notes.maxLength = 3000; notes.value = slide.speakerNotes || '';
      notes.addEventListener('input', () => { slides[index].speakerNotes = notes.value; persistDeckState(); scheduleSystemSave(); });
      card.append(make('small', 'presentation-slide-alt', `Visual plan: ${slide.visualBrief || 'No visual description yet.'}`));
      slideContainer.append(card);
    }
    countLabel.textContent = `${slides.length} slide${slides.length === 1 ? '' : 's'}`;
    pagination.hidden = slides.length <= 1;
    currentSlideLabel.textContent = slides.length ? String(currentSlideIndex + 1) : '0';
    totalSlideLabel.textContent = String(slides.length);
    previousSlideButton.disabled = currentSlideIndex <= 0;
    nextSlideButton.disabled = currentSlideIndex >= slides.length - 1;
    downloadButton.disabled = slides.length < 1;
    updateReviewControls();
  };

  previousSlideButton.addEventListener('click', () => {
    if (currentSlideIndex <= 0) return;
    currentSlideIndex -= 1;
    renderSlides();
    persistDeckState();
    slideContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
  nextSlideButton.addEventListener('click', () => {
    if (currentSlideIndex >= slides.length - 1) return;
    currentSlideIndex += 1;
    renderSlides();
    persistDeckState();
    slideContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
  window.addEventListener('pagehide', () => {
    persistDeckState();
    if (autoSaveTimer && serverDeckDirty) {
      window.clearTimeout(autoSaveTimer);
      autoSaveTimer = 0;
      saveDeckToSystem();
    }
  });

  const normalizeSlides = (rawSlides) => {
    const normalized = rawSlides.map((slide, index) => ({
      title: String(slide.title || `Lesson slide ${index + 1}`).slice(0, 150),
      body: Array.isArray(slide.body) ? slide.body.map((line) => String(line).slice(0, 220)).slice(0, 5) : [String(slide.body || '').slice(0, 220)],
      layout: layoutValues.includes(slide.layout) ? slide.layout : (index === 0 ? 'cover' : 'concept'),
      visualKind: visualValues.includes(slide.visualKind) ? slide.visualKind : 'diagram',
      visualBrief: String(slide.visualBrief || '').slice(0, 240),
      speakerNotes: String(slide.speakerNotes || '').slice(0, 3000),
    }));
    if (normalized.length) {
      normalized[0].layout = 'cover';
      for (let index = 1; index < normalized.length; index += 1) {
        if (normalized[index].layout === 'cover') normalized[index].layout = index === normalized.length - 1 ? 'summary' : 'concept';
      }
    }
    return normalized;
  };

  const serverSavedSlides = (() => {
    try {
      const value = JSON.parse(root.dataset.savedSlides || '[]');
      return Array.isArray(value) ? normalizeSlides(value) : [];
    } catch { return []; }
  })();
  if (serverSavedAt > 0 && serverSavedSlides.length) slides = serverSavedSlides;

  const updateReviewControls = () => {
    const hasDeck = slides.length > 0 && serverSavedAt > 0 && !serverDeckDirty;
    if (reviewButton) {
      reviewButton.hidden = !hasDeck;
      reviewButton.textContent = serverReviewedAt ? `Deck Reviewed · ${new Date(serverReviewedAt.replace(' ', 'T') + (serverReviewedAt.includes('Z') ? '' : 'Z')).toLocaleDateString()}` : 'Mark Deck Reviewed';
      reviewButton.disabled = Boolean(serverReviewedAt);
    }
    if (createTopicsButton) {
      createTopicsButton.hidden = !hasDeck;
      createTopicsButton.disabled = !hasDeck || !serverReviewedAt;
      createTopicsButton.title = hasDeck && !serverReviewedAt ? 'Mark the deck reviewed first to enable topic suggestions.' : '';
    }
    if (reviewStatus) reviewStatus.textContent = !hasDeck ? '' : serverReviewedAt ? 'This saved deck has been reviewed. You can now generate topic suggestions from its sections.' : 'Review the saved slides, then mark the deck reviewed to enable topic generation.';
  };

  const applyBackgroundJob = (job) => {
    if (!job || String(job.userId) !== userId || String(job.planId) !== planId) return;
    if (job.requestedCount) root.querySelector('[data-pres-slide-count]').value = String(job.requestedCount);
    if (job.teacherEmphasis && !audienceInput.value.trim()) audienceInput.value = job.teacherEmphasis;
    if (job.status === 'running') {
      generateButton.disabled = true;
      setGenerationProgress(job.stage || 'generate', job.detail || 'The background slide deck request is running.');
      setStatus(job.detail || 'The slide deck is generating in the background. You can continue to other dashboard pages.');
      return;
    }
    if (job.status === 'ready') {
      if (loadedJobId !== job.id) {
        const serverDeckIsCurrent = slides.length > 0 && serverSavedAt > 0 && serverSavedAt >= Number(job.updatedAt || job.deckUpdatedAt || 0);
        if (serverDeckIsCurrent) {
          loadedJobId = job.id;
        } else {
        const localDeck = readLocalDeck();
        const localIsCurrent = localDeck?.jobId === job.id && Array.isArray(localDeck.slides);
        const localIsNewer = localIsCurrent && Number(localDeck.updatedAt || 0) >= Number(job.deckUpdatedAt || 0);
        const editedDeckExists = Array.isArray(job.editedSlides);
        const returnedSlides = localIsNewer
          ? localDeck.slides
          : editedDeckExists
            ? job.editedSlides
            : job.result?.slides;
        if (!Array.isArray(returnedSlides) || (!localIsNewer && !editedDeckExists && returnedSlides.length !== Number(job.requestedCount))) {
          setGenerationProgress('error', 'The saved storyboard could not be read. Try generating the deck again.');
          setStatus('The saved storyboard could not be read. Try generating the deck again.', 'error');
          generateButton.disabled = false;
          return;
        }
        slides = normalizeSlides(returnedSlides);
        const savedPage = localIsNewer ? localDeck.currentSlideIndex : job.currentSlideIndex;
        currentSlideIndex = Math.max(0, Math.min(Number(savedPage) || 0, Math.max(0, slides.length - 1)));
        loadedJobId = job.id;
        renderSlides();
        persistDeckState();
        scheduleSystemSave(0);
        }
      }
      generateButton.disabled = false;
      setGenerationProgress('preview', job.detail || 'The slide storyboard is ready to review and edit.');
      setStatus(serverSavedAt ? 'Saved slide deck loaded. Edits are saved to the system automatically.' : 'Slide deck ready. Saving it to the system automatically…', 'ready');
      updateReviewControls();
      return;
    }
    if (job.status === 'error') {
      generateButton.disabled = false;
      setGenerationProgress('error', job.detail || 'The slide deck could not be generated. Check your key and try again.');
      setStatus(job.detail || 'The slide deck could not be generated. Check your key and try again.', 'error');
    }
  };

  const refreshCurrentPlanJob = async () => {
    try {
      const jobs = await readJobs();
      const current = jobs
        .filter((job) => String(job.userId) === userId && String(job.planId) === planId)
        .sort((first, second) => Number(second.updatedAt || 0) - Number(first.updatedAt || 0))[0];
      if (current) applyBackgroundJob(current);
    } catch { /* The visible deck editor remains available if local progress storage is unavailable. */ }
  };

  navigator.serviceWorker?.addEventListener('message', (event) => {
    const job = event.data?.job;
    if (event.data?.type === 'ISCHOOL_PRESENTATION_JOB_UPDATE' && String(job?.userId) === userId && String(job?.planId) === planId) {
      refreshCurrentPlanJob();
    }
  });

  generateButton.disabled = true;
  workerReady.then(async () => {
    await jobsDatabasePromise;
    generateButton.disabled = false;
    setStatus('Background slide generation is ready. You can continue to other iSchool pages while the storyboard is generated.');
    await refreshCurrentPlanJob();
  }).catch((error) => {
    setStatus(error?.message || 'Background slide generation is unavailable in this browser. Try a browser that supports service workers and IndexedDB.', 'error');
  });

  root.querySelector('[data-pres-add-slide]').addEventListener('click', () => {
    slides.push({ title: 'New slide', layout: 'concept', visualKind: 'diagram', visualBrief: '', body: ['Add one clear learning point.'], speakerNotes: '' });
    currentSlideIndex = slides.length - 1;
    renderSlides();
    persistDeckState();
    scheduleSystemSave();
  });
  const sendBackgroundGeneration = async (message) => {
    const registration = await workerReady;
    if (!registration.active) throw new Error('The background slide generator is not ready. Refresh this page and try again.');
    return new Promise((resolve, reject) => {
      const channel = new MessageChannel();
      const timeout = window.setTimeout(() => {
        channel.port1.close();
        reject(new Error('The background slide generator did not respond. Refresh the page and try again.'));
      }, 20000);
      channel.port1.onmessage = (event) => {
        window.clearTimeout(timeout);
        channel.port1.close();
        if (event.data?.accepted) resolve(event.data);
        else reject(new Error(event.data?.error || 'The background slide request could not be started.'));
      };
      try { registration.active.postMessage(message, [channel.port2]); }
      catch (error) { window.clearTimeout(timeout); channel.port1.close(); reject(error); }
    });
  };

  generateButton.addEventListener('click', async (event) => {
    const aiChoice = window.iSchoolAI?.getChoice(root);
    if (!aiChoice?.provider || !aiChoice?.model) { setStatus('Connect and test an AI provider in AI Connections, then choose an available model.', 'error'); return; }
    const button = event.currentTarget;
    button.disabled = true;
    const countField = root.querySelector('[data-pres-slide-count]');
    const requested = Math.max(5, Math.min(12, Math.round(Number(countField.value) || 8)));
    setGenerationProgress('prepare');
    setStatus(`Preparing the lesson brief for ${aiChoice.provider === 'claude' ? 'Claude' : aiChoice.provider === 'openai' ? 'OpenAI' : 'Gemini'}…`);
    const sessions = Array.isArray(plan.sessions) ? plan.sessions : [];
    const sessionBrief = sessions.map((session, index) => ({ session: index + 1, objectives: session.objectives || [], learningExperience: session.learningExperiences || session.procedure || '', assessment: session.assessment || '', differentiation: session.differentiation || '' }));
    const schema = { type: 'object', properties: { slides: { type: 'array', minItems: 5, maxItems: 12, items: { type: 'object', properties: {
      title: { type: 'string' }, body: { type: 'array', minItems: 1, maxItems: 5, items: { type: 'string' } },
      layout: { type: 'string', enum: layoutValues }, visualKind: { type: 'string', enum: visualValues }, visualBrief: { type: 'string' }, speakerNotes: { type: 'string' },
    }, required: ['title', 'body', 'layout', 'visualKind', 'visualBrief', 'speakerNotes'] } } }, required: ['slides'] };
    const readiness = plan.meta?.readinessProfile || 'mixed';
    const counts = {
      needsAdditionalSupport: plan.meta?.readinessNeedsSupport ?? null,
      workingTowardTarget: plan.meta?.readinessOnTrack ?? null,
      readyForExtension: plan.meta?.readinessExtend ?? null,
    };
    const teacherEmphasis = audienceInput.value.trim() || 'Hook prior knowledge, explain the key idea, model an example, include practice, and end with a quick formative check.';
    const prompt = `Act as an expert classroom presentation designer and teacher for ${plan.gradeLevel || ''} ${plan.subject || ''}. Create exactly ${requested} slides including one cover, based only on this saved lesson: title ${plan.lessonTitle || ''}; topic ${plan.topic || ''}; competency ${plan.competency || ''}; lesson format ${plan.meta?.formatLabel || ''}; language ${plan.meta?.language || 'English'}. Session details: ${JSON.stringify(sessionBrief)}. Class readiness profile: ${profileLabels[readiness] || profileLabels.mixed}. Optional aggregate counts: ${JSON.stringify(counts)}. Shared class evidence: ${plan.meta?.readinessEvidence || 'none supplied'}. Teacher emphasis: ${teacherEmphasis}. Build a clear story with a cover, prior-knowledge hook, explanation, worked example, learner practice, a differentiated activity, a quick check, and a summary or exit ticket. Combine sections as needed to fit the requested count. Choose one layout from ${layoutValues.join(', ')} and one visual type from ${visualValues.join(', ')} per slide. Avoid the same layout on consecutive slides when the lesson supports variety. Give each slide 1-4 brief points, a concise title that names its topic, a visualBrief that describes a concrete editable diagram or comparison using the slide points, and useful teacher speaker notes. Keep body text large-screen readable and use direct, natural wording. Use the shared grade-level learning goal for everyone. For the activity, give flexible tasks for different starting points using student-facing labels “Try together,” “Practice,” and “Challenge.” Do not use fixed learner-ability labels, make up curriculum codes or facts, add slogans or generic instructions, or include learner names, individual scores, diagnoses, or sensitive information. Return JSON only.`;

    const jobId = `presentation-${userId}-${planId}-${Date.now()}-${window.crypto?.randomUUID?.() || Math.random().toString(36).slice(2, 10)}`;
    const summary = `${plan.meta?.gradeLevel || plan.gradeLevel || ''} ${plan.meta?.subject || plan.subject || ''} · ${requested} slides · ${profileLabels[readiness] || profileLabels.mixed}`.trim();
    try {
      await sendBackgroundGeneration({
        type: 'ISCHOOL_GENERATE_PRESENTATION',
        jobId,
        userId,
        planId,
        title: plan.meta?.lessonTitle || plan.lessonTitle || root.dataset.planTitle || 'Lesson slide deck',
        summary,
        requestedCount: requested,
        teacherEmphasis,
        provider: aiChoice.provider,
        model: aiChoice.model,
        prompt,
        schema,
        apiEndpoint: root.dataset.aiEndpoint,
        csrfToken: root.dataset.aiCsrf,
        csrfTab: root.dataset.aiCsrfTab,
      });
      setStatus('Generating your presentation in the background. Continue to other iSchool pages and return here to review the storyboard.');
      await refreshCurrentPlanJob();
    } catch (error) {
      button.disabled = false;
      setGenerationProgress('error', error?.message || 'The slide deck could not be started. Check your browser support and try again.');
      setStatus(error?.message || 'Slide generation could not be started. Try again.', 'error');
    }
  });

  const crc32 = (bytes) => { let crc = -1; for (const byte of bytes) { crc ^= byte; for (let bit = 0; bit < 8; bit++) crc = (crc >>> 1) ^ ((crc & 1) ? 0xEDB88320 : 0); } return (crc ^ -1) >>> 0; };
  const littleEndian = (size, values) => { const buffer = new ArrayBuffer(size); const view = new DataView(buffer); values.forEach(([offset, value, length]) => length === 4 ? view.setUint32(offset, value >>> 0, true) : view.setUint16(offset, value, true)); return new Uint8Array(buffer); };
  const xml = (value) => String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&apos;');
  const zipFiles = (files) => {
    const encoder = new TextEncoder(); const local = []; const central = []; let offset = 0;
    files.forEach(({ name, content }) => {
      const filename = encoder.encode(name); const body = content instanceof Uint8Array ? content : encoder.encode(content); const crc = crc32(body);
      const header = littleEndian(30, [[0, 0x04034B50, 4], [4, 20, 2], [6, 0, 2], [8, 0, 2], [10, 0, 2], [12, 0, 2], [14, crc, 4], [18, body.length, 4], [22, body.length, 4], [26, filename.length, 2], [28, 0, 2]]);
      local.push(header, filename, body);
      const dir = littleEndian(46, [[0, 0x02014B50, 4], [4, 20, 2], [6, 20, 2], [8, 0, 2], [10, 0, 2], [12, 0, 2], [14, 0, 2], [16, crc, 4], [20, body.length, 4], [24, body.length, 4], [28, filename.length, 2], [30, 0, 2], [32, 0, 2], [34, 0, 2], [36, 0, 4], [42, offset, 4]]);
      central.push(dir, filename); offset += header.length + filename.length + body.length;
    });
    const directoryOffset = offset; const directorySize = central.reduce((sum, part) => sum + part.length, 0);
    const end = littleEndian(22, [[0, 0x06054B50, 4], [4, 0, 2], [6, 0, 2], [8, files.length, 2], [10, files.length, 2], [12, directorySize, 4], [16, directoryOffset, 4], [20, 0, 2]]);
    return new Blob([...local, ...central, end], { type: 'application/vnd.openxmlformats-officedocument.presentationml.presentation' });
  };
  const shape = (id, name, x, y, cx, cy, text, options = {}) => {
    const lines = Array.isArray(text) ? text : String(text ?? '').split(/\n+/).filter(Boolean);
    const paragraphs = lines.map((line) => `<a:p>${options.bullet ? '<a:pPr marL="304800" indent="-228600"><a:buChar char="•"/></a:pPr>' : '<a:pPr/>'}<a:r><a:rPr lang="en-US" sz="${options.fontSize || 1900}" b="${options.bold ? 1 : 0}"><a:solidFill><a:srgbClr val="${options.color || '152D4A'}"/></a:solidFill><a:latin typeface="Aptos"/></a:rPr><a:t xml:space="preserve">${xml(line)}</a:t></a:r><a:endParaRPr lang="en-US"/></a:p>`).join('');
    const fill = options.fill ? `<a:solidFill><a:srgbClr val="${options.fill}"/></a:solidFill>` : '<a:noFill/>';
    return `<p:sp><p:nvSpPr><p:cNvPr id="${id}" name="${xml(name)}"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr><p:spPr><a:xfrm><a:off x="${x}" y="${y}"/><a:ext cx="${cx}" cy="${cy}"/></a:xfrm><a:prstGeom prst="${options.geom || 'rect'}"><a:avLst/></a:prstGeom>${fill}<a:ln><a:noFill/></a:ln></p:spPr><p:txBody><a:bodyPr wrap="square" lIns="${options.inset ?? 150000}" rIns="${options.inset ?? 150000}" tIns="${options.inset ?? 110000}" bIns="${options.inset ?? 110000}" anchor="${options.anchor || 'ctr'}"><a:spAutoFit/></a:bodyPr><a:lstStyle/>${paragraphs || '<a:p><a:endParaRPr lang="en-US"/></a:p>'}</p:txBody></p:sp>`;
  };
  const connector = (id, name, x, y, cx, color = 'D3A63B') => `<p:cxnSp><p:nvCxnSpPr><p:cNvPr id="${id}" name="${xml(name)}"/><p:cNvCxnSpPr/><p:nvPr/></p:nvCxnSpPr><p:spPr><a:xfrm><a:off x="${x}" y="${y}"/><a:ext cx="${cx}" cy="0"/></a:xfrm><a:prstGeom prst="line"><a:avLst/></a:prstGeom><a:ln w="25400"><a:solidFill><a:srgbClr val="${color}"/></a:solidFill><a:prstDash val="solid"/></a:ln></p:spPr></p:cxnSp>`;
  const picture = (id, x, y, cx, cy) => `<p:pic><p:nvPicPr><p:cNvPr id="${id}" name="Southern Leyte Division identity" descr="Official Department of Education Schools Division of Southern Leyte banner"/><p:cNvPicPr><a:picLocks noChangeAspect="1"/></p:cNvPicPr><p:nvPr/></p:nvPicPr><p:blipFill><a:blip r:embed="rId2"/><a:stretch><a:fillRect/></a:stretch></p:blipFill><p:spPr><a:xfrm><a:off x="${x}" y="${y}"/><a:ext cx="${cx}" cy="${cy}"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:ln><a:noFill/></a:ln></p:spPr></p:pic>`;
  const graphicShapes = (slide, slidePlan = plan) => {
    const x = 760000; const y = 1780000; const width = 10700000; const body = (slide.body || []).slice(0, 4); const visual = slide.visualBrief || 'Notice how the ideas connect.';
    if (slide.layout === 'cover') {
      return shape(10, 'Lesson title', x, 2270000, 10500000, 1400000, slide.title, { color: 'FFFFFF', fontSize: 4100, bold: true, inset: 0 })
        + shape(11, 'Lesson details', x + 30000, 3880000, 10200000, 840000, [slidePlan.meta?.subject || '', slidePlan.meta?.gradeLevel || '', slidePlan.meta?.topic || ''].filter(Boolean).join('  ·  '), { color: 'F8E8C6', fontSize: 2100, inset: 0 })
        + shape(12, 'Learning target', x + 30000, 4870000, 10200000, 820000, `TODAY WE WILL LEARN · ${slidePlan.meta?.competency || ''}`, { color: 'FFFFFF', fontSize: 1600, inset: 0 });
    }
    if (slide.layout === 'steps' || slide.visualKind === 'sequence' || slide.visualKind === 'cycle') {
      const count = Math.max(2, Math.min(4, body.length)); const gap = 145000; const cardW = Math.floor((width - gap * (count - 1)) / count); const pieces = [];
      body.slice(0, count).forEach((item, index) => {
        const itemX = x + index * (cardW + gap);
        pieces.push(shape(10 + index, `Step ${index + 1}`, itemX, y + 330000, cardW, 2350000, [`0${index + 1}`, item], { fill: ['FCE9E9', 'FFF1D5', 'E8F2EC', 'EAF0F7'][index % 4], fontSize: 1850, geom: 'roundRect', inset: 180000 }));
      });
      pieces.push(shape(30, 'Visual direction', x, y + 3030000, width, 1500000, `VISUAL IDEA · ${visual}`, { fill: 'FFFFFF', color: '46566B', fontSize: 1800, geom: 'roundRect', inset: 190000 }));
      return pieces.join('');
    }
    if (slide.layout === 'compare' || slide.visualKind === 'compare' || slide.visualKind === 'cause_effect') {
      const split = Math.ceil(body.length / 2); const centerGap = 650000; const cardW = Math.floor((width - centerGap) / 2); const leftLabel = slide.visualKind === 'cause_effect' ? 'CAUSE / CLUE' : 'LOOK CLOSELY'; const rightLabel = slide.visualKind === 'cause_effect' ? 'RESULT / EFFECT' : 'WHAT CHANGES?';
      return shape(10, leftLabel, x, y + 150000, cardW, 3030000, [leftLabel, ...body.slice(0, split)], { fill: 'FCE9E9', fontSize: 1850, geom: 'roundRect', inset: 200000 })
        + shape(11, 'Relationship', x + cardW, y + 1190000, centerGap, 500000, slide.visualKind === 'cause_effect' ? 'LEADS TO' : 'COMPARE', { color: 'C8102E', fontSize: 1150, bold: true, inset: 0 })
        + shape(12, rightLabel, x + cardW + centerGap, y + 150000, cardW, 3030000, [rightLabel, ...body.slice(split)], { fill: 'E8F2EC', fontSize: 1850, geom: 'roundRect', inset: 200000 })
        + shape(13, 'Visual direction', x, y + 3470000, width, 990000, visual, { fill: 'FFF1D5', color: '46566B', fontSize: 1700, geom: 'roundRect', inset: 180000 });
    }
    if (slide.layout === 'activity') {
      const labels = ['TRY TOGETHER', 'PRACTICE', 'CHALLENGE']; const gap = 150000; const cardW = Math.floor((width - gap * 2) / 3);
      const cards = labels.map((label, index) => shape(10 + index, label, x + index * (cardW + gap), y + 120000, cardW, 2550000, [label, body[index] || 'Use the shared lesson goal and show your thinking.'], { fill: ['FCE9E9', 'FFF1D5', 'E8F2EC'][index], color: ['8F1730', '705219', '276249'][index], fontSize: 1750, geom: 'roundRect', inset: 170000 })).join('');
      return cards
        + shape(14, 'Visual thinking cue', x, y + 2820000, width, 780000, `LOOK FOR · ${visual}`, { fill: 'FFFFFF', color: '46566B', fontSize: 1650, geom: 'roundRect', inset: 160000 })
        + shape(15, 'Shared learning goal', x, y + 3700000, width, 800000, 'One learning goal for everyone. Choose a helpful starting point and explain how you know.', { fill: '152D4A', color: 'FFFFFF', fontSize: 1750, bold: true, geom: 'roundRect', inset: 150000 });
    }
    if (slide.layout === 'check') {
      return shape(10, 'Check for understanding', x, y + 120000, width, 1300000, body[0] || visual, { fill: '152D4A', color: 'FFFFFF', fontSize: 2600, bold: true, geom: 'roundRect', inset: 230000 })
        + shape(11, 'Show your thinking', x, y + 1630000, width, 1940000, body.slice(1).length ? body.slice(1) : ['Think quietly', 'Explain your reasoning', 'Show it with words, a sketch, or an example'], { fill: 'FFF1D5', fontSize: 1950, geom: 'roundRect', inset: 220000 })
        + shape(12, 'Teacher visual prompt', x, y + 3740000, width, 850000, `TEACHER VISUAL CUE · ${visual}`, { fill: 'E8F2EC', color: '276249', fontSize: 1600, geom: 'roundRect', inset: 150000 });
    }
    if (slide.layout === 'summary') {
      const count = Math.max(1, Math.min(4, body.length)); const gap = 170000; const cardW = Math.floor((width - gap * (count - 1)) / count); const pieces = [];
      body.slice(0, count).forEach((item, index) => pieces.push(shape(10 + index, `Takeaway ${index + 1}`, x + index * (cardW + gap), y + 430000, cardW, 2170000, [`0${index + 1}`, item], { fill: ['FCE9E9', 'FFF1D5', 'E8F2EC', 'EAF0F7'][index % 4], fontSize: 1800, geom: 'roundRect', inset: 170000 })));
      pieces.push(shape(20, 'Exit ticket', x, y + 2900000, width, 1350000, [`EXIT TICKET · ${visual}`, 'What is one thing you understand now, and what would you like to practice next?'], { fill: '152D4A', color: 'FFFFFF', fontSize: 1800, geom: 'roundRect', inset: 190000 }));
      return pieces.join('');
    }
    const concepts = body.length ? body : [slide.title]; const gap = 250000; const nodeW = Math.floor((width - gap * (concepts.length - 1)) / concepts.length); const nodes = [];
    for (let index = 0; index < concepts.length; index += 1) {
      const nodeX = x + index * (nodeW + gap);
      if (index < concepts.length - 1) nodes.push(connector(30 + index, `Concept relationship ${index + 1}`, nodeX + nodeW, y + 1450000, gap));
      nodes.push(shape(10 + index, `Concept ${index + 1}`, nodeX, y + 450000, nodeW, 2050000, concepts[index], { fill: ['FCE9E9', 'FFF1D5', 'E8F2EC', 'EAF0F7'][index % 4], fontSize: 1900, bold: index === 0, geom: 'roundRect', inset: 180000 }));
    }
    nodes.push(shape(50, 'Visual model description', x, y + 2780000, width, 1050000, `VISUAL MODEL · ${visual}`, { color: '46566B', fontSize: 1650, inset: 0, anchor: 't' }));
    return nodes.join('');
  };
  const slideXml = (slide, index, slideCount = slides.length, slidePlan = plan) => {
    const cover = slide.layout === 'cover'; const bg = cover ? '152D4A' : 'F9F6EF';
    const redBar = cover ? '' : shape(2, 'Division red accent', 0, 0, 12192000, 152400, '', { fill: 'C8102E' });
    const brand = cover ? '' : shape(3, 'Division identity', 760000, 235000, 9200000, 390000, 'DEPED  ·  SCHOOLS DIVISION OF SOUTHERN LEYTE', { color: '9F1730', fontSize: 1050, bold: true, inset: 0 });
    const title = cover ? '' : shape(4, 'Slide title', 760000, 760000, 10800000, 790000, slide.title || `Lesson slide ${index + 1}`, { color: '152D4A', fontSize: 3000, bold: true, inset: 0 });
    const divider = cover ? '' : shape(5, 'Gold divider', 760000, 1580000, 1650000, 55000, '', { fill: 'D3A63B' });
    const logo = cover ? picture(6, 760000, 490000, 10500000, 1210000) : '';
    const footer = cover ? '' : shape(90, 'Footer', 760000, 6490000, 10700000, 250000, `${slidePlan.meta?.subject || 'Learning area'}  ·  ${slidePlan.meta?.gradeLevel || ''}  ·  ${index + 1} / ${slideCount}`, { color: '65758A', fontSize: 950, inset: 0 });
    return `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:sld xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"><p:cSld name="Slide ${index + 1}"><p:bg><p:bgPr><a:solidFill><a:srgbClr val="${bg}"/></a:solidFill><a:effectLst/></p:bgPr></p:bg><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>${redBar}${brand}${title}${divider}${logo}${graphicShapes(slide, slidePlan)}${footer}</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:sld>`;
  };
  const notesSlideXml = (slide, index) => {
    const noteText = [slide.speakerNotes || '', slide.visualBrief ? `Visual direction: ${slide.visualBrief}` : ''].filter(Boolean).join('\n\n');
    return `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:notes xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"><p:cSld name="Notes ${index + 1}"><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr><p:sp><p:nvSpPr><p:cNvPr id="2" name="Speaker notes"/><p:cNvSpPr txBox="1"/><p:nvPr><p:ph type="body" idx="1"/></p:nvPr></p:nvSpPr><p:spPr><a:xfrm><a:off x="457200" y="457200"/><a:ext cx="5943600" cy="8229600"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/><a:ln><a:noFill/></a:ln></p:spPr><p:txBody><a:bodyPr wrap="square"/><a:lstStyle/><a:p><a:r><a:rPr lang="en-US" sz="1500"/><a:t xml:space="preserve">${xml(noteText)}</a:t></a:r><a:endParaRPr lang="en-US"/></a:p></p:txBody></p:sp></p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:notes>`;
  };

  const buildPresentation = async (slidesToExport = slides, planForExport = plan) => {
    const response = await fetch(root.dataset.logoUrl, { credentials: 'same-origin' });
    if (!response.ok) throw new Error('The Southern Leyte Division banner could not be loaded.');
    const logoBytes = new Uint8Array(await response.arrayBuffer());
    const slideIds = slidesToExport.map((_, index) => `<p:sldId id="${256 + index}" r:id="rId${index + 3}"/>`).join('');
    const slideRelations = slidesToExport.map((_, index) => `<Relationship Id="rId${index + 3}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/slide${index + 1}.xml"/>`).join('');
    const contentTypes = slidesToExport.map((_, index) => `<Override PartName="/ppt/slides/slide${index + 1}.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/><Override PartName="/ppt/notesSlides/notesSlide${index + 1}.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.notesSlide+xml"/>`).join('');
    const theme = '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="Southern Leyte Classroom"><a:themeElements><a:clrScheme name="Southern Leyte"><a:dk1><a:srgbClr val="152D4A"/></a:dk1><a:lt1><a:srgbClr val="FFFFFF"/></a:lt1><a:dk2><a:srgbClr val="10263F"/></a:dk2><a:lt2><a:srgbClr val="F9F6EF"/></a:lt2><a:accent1><a:srgbClr val="C8102E"/></a:accent1><a:accent2><a:srgbClr val="D3A63B"/></a:accent2><a:accent3><a:srgbClr val="2F7654"/></a:accent3><a:accent4><a:srgbClr val="4277A2"/></a:accent4><a:accent5><a:srgbClr val="E9B4A7"/></a:accent5><a:accent6><a:srgbClr val="65758A"/></a:accent6><a:hlink><a:srgbClr val="0563C1"/></a:hlink><a:folHlink><a:srgbClr val="954F72"/></a:folHlink></a:clrScheme><a:fontScheme name="Aptos"><a:majorFont><a:latin typeface="Aptos Display"/><a:ea typeface=""/><a:cs typeface=""/></a:majorFont><a:minorFont><a:latin typeface="Aptos"/><a:ea typeface=""/><a:cs typeface=""/></a:minorFont></a:fontScheme><a:fmtScheme name="Office"><a:fillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:fillStyleLst><a:lnStyleLst><a:ln w="6350"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:prstDash val="solid"/></a:ln><a:ln w="12700"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:prstDash val="solid"/></a:ln><a:ln w="19050"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:prstDash val="solid"/></a:ln></a:lnStyleLst><a:effectStyleLst><a:effectStyle><a:effectLst/></a:effectStyle><a:effectStyle><a:effectLst/></a:effectStyle><a:effectStyle><a:effectLst/></a:effectStyle></a:effectStyleLst><a:bgFillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:bgFillStyleLst></a:fmtScheme></a:themeElements></a:theme>';
    const files = [
      { name: '[Content_Types].xml', content: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="jpg" ContentType="image/jpeg"/><Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/><Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideMaster+xml"/><Override PartName="/ppt/notesMasters/notesMaster1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.notesMaster+xml"/><Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideLayout+xml"/><Override PartName="/ppt/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>${contentTypes}</Types>` },
      { name: '_rels/.rels', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="ppt/presentation.xml"/></Relationships>' },
      { name: 'ppt/presentation.xml', content: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:presentation xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"><p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst><p:notesMasterIdLst><p:notesMasterId r:id="rId2"/></p:notesMasterIdLst><p:sldIdLst>${slideIds}</p:sldIdLst><p:sldSz cx="12192000" cy="6858000" type="screen16x9"/><p:notesSz cx="6858000" cy="9144000"/><p:defaultTextStyle><a:defPPr><a:defRPr lang="en-US"/></a:defPPr></p:defaultTextStyle></p:presentation>` },
      { name: 'ppt/_rels/presentation.xml.rels', content: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="slideMasters/slideMaster1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/notesMaster" Target="notesMasters/notesMaster1.xml"/>${slideRelations}</Relationships>` },
      { name: 'ppt/slideMasters/slideMaster1.xml', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:sldMaster xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"><p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr></p:spTree></p:cSld><p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/><p:sldLayoutIdLst><p:sldLayoutId id="1" r:id="rId1"/></p:sldLayoutIdLst><p:txStyles><p:titleStyle><a:lvl1pPr><a:defRPr lang="en-US"/></a:lvl1pPr></p:titleStyle><p:bodyStyle><a:lvl1pPr><a:defRPr lang="en-US"/></a:lvl1pPr></p:bodyStyle><p:otherStyle><a:lvl1pPr><a:defRPr lang="en-US"/></a:lvl1pPr></p:otherStyle></p:txStyles></p:sldMaster>' },
      { name: 'ppt/slideMasters/_rels/slideMaster1.xml.rels', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="../theme/theme1.xml"/></Relationships>' },
      { name: 'ppt/notesMasters/notesMaster1.xml', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:notesMaster xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"><p:cSld><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr></p:spTree></p:cSld><p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/><p:notesStyle><a:lvl1pPr><a:defRPr lang="en-US" sz="1200"/></a:lvl1pPr></p:notesStyle></p:notesMaster>' },
      { name: 'ppt/notesMasters/_rels/notesMaster1.xml.rels', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="../theme/theme1.xml"/></Relationships>' },
      { name: 'ppt/slideLayouts/slideLayout1.xml', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:sldLayout xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" type="blank" preserve="1"><p:cSld name="Blank"><p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr><p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr></p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sldLayout>' },
      { name: 'ppt/slideLayouts/_rels/slideLayout1.xml.rels', content: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="../slideMasters/slideMaster1.xml"/></Relationships>' },
      { name: 'ppt/theme/theme1.xml', content: theme },
      { name: 'ppt/media/southern-leyte-division-seal.jpg', content: logoBytes },
      ...slidesToExport.map((slide, index) => ({ name: `ppt/slides/slide${index + 1}.xml`, content: slideXml(slide, index, slidesToExport.length, planForExport) })),
      ...slidesToExport.map((slide, index) => ({ name: `ppt/slides/_rels/slide${index + 1}.xml.rels`, content: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>${slide.layout === 'cover' || index === 0 ? '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="../media/southern-leyte-division-seal.jpg"/>' : ''}<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/notesSlide" Target="../notesSlides/notesSlide${index + 1}.xml"/></Relationships>` })),
      ...slidesToExport.map((slide, index) => ({ name: `ppt/notesSlides/notesSlide${index + 1}.xml`, content: notesSlideXml(slide, index) })),
      ...slidesToExport.map((_, index) => ({ name: `ppt/notesSlides/_rels/notesSlide${index + 1}.xml.rels`, content: `<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="../slides/slide${index + 1}.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/notesMaster" Target="../notesMasters/notesMaster1.xml"/></Relationships>` })),
    ];
    return zipFiles(files);
  };

  const presentationFilename = () => `${String(plan.meta?.lessonTitle || 'lesson-presentation').normalize('NFKD').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '').toLowerCase() || 'lesson-presentation'}-southern-leyte.pptx`;
  const topicDiscussionFilename = (topics) => {
    const planSlug = (String(plan.meta?.lessonTitle || 'lesson').normalize('NFKD').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '').toLowerCase() || 'lesson').slice(0, 48);
    const topicSlug = topics.map((topic) => topic.name).join('-').normalize('NFKD').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '').toLowerCase().slice(0, 72) || 'selected-topics';
    return `${planSlug}-topic-discussion-${topicSlug}-southern-leyte.pptx`;
  };
  const setAutoSaveStatus = (message, state = '') => {
    if (!autoSaveStatus) return;
    autoSaveStatus.textContent = message;
    autoSaveStatus.dataset.state = state;
    if (retrySaveButton) retrySaveButton.hidden = state !== 'error';
  };
  const saveDeckToSystem = async () => {
    if (!storageReady || !slides.length) return false;
    if (!serverDeckDirty && serverSavedAt > 0) return true;
    if (autoSaveRunning) { autoSaveAgain = true; return false; }
    autoSaveRunning = true;
    const savingVersion = deckEditVersion;
    setAutoSaveStatus('Saving the PowerPoint and editable slides to this lesson plan…');
    try {
      const blob = await buildPresentation();
      const formData = new FormData();
      formData.append('_tab', root.dataset.csrfTab || '');
      formData.append('_csrf', root.dataset.csrfToken || '');
      formData.append('lesson_plan_id', planId);
      formData.append('slides_json', JSON.stringify(slides));
      formData.append('presentation', blob, presentationFilename());
      const response = await fetch(root.dataset.saveUrl || 'teacher_lesson_presentation_save.php', { method: 'POST', credentials: 'same-origin', body: formData });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'The slide deck could not be saved.');
      serverSavedAt = Number(result.saved_at_ms || 0) || Date.now();
      serverDeckDirty = deckEditVersion !== savingVersion;
      if (serverDeckDirty) autoSaveAgain = true;
      serverReviewedAt = '';
      const savedTime = result.saved_at ? new Date(String(result.saved_at).replace(' ', 'T') + 'Z').toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '';
      setAutoSaveStatus(savedTime ? `Saved to the system at ${savedTime}.` : 'Saved to the system.');
      updateReviewControls();
      return true;
    } catch (error) {
      setAutoSaveStatus(`${error.message || 'Could not save the deck.'} Your browser copy is still available; it will retry after another edit.`, 'error');
      return false;
    } finally {
      autoSaveRunning = false;
      if (autoSaveAgain) {
        autoSaveAgain = false;
        scheduleSystemSave(100);
      }
    }
  };
  const scheduleSystemSave = (delay = 900) => {
    if (!storageReady || !slides.length) return;
    deckEditVersion += 1;
    window.clearTimeout(autoSaveTimer);
    serverDeckDirty = true;
    if (autoSaveRunning) autoSaveAgain = true;
    serverReviewedAt = '';
    updateReviewControls();
    setAutoSaveStatus('Changes will save to the system automatically…');
    autoSaveTimer = window.setTimeout(() => { autoSaveTimer = 0; saveDeckToSystem(); }, delay);
  };

  const postPresentationAction = async (action) => {
    const formData = new FormData();
    formData.append('_tab', root.dataset.csrfTab || '');
    formData.append('_csrf', root.dataset.csrfToken || '');
    formData.append('lesson_plan_id', planId);
    formData.append('action', action);
    const response = await fetch(root.dataset.saveUrl || 'teacher_lesson_presentation_save.php', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: formData });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.message || 'The presentation action could not be saved.');
    return result;
  };
  retrySaveButton?.addEventListener('click', async () => {
    retrySaveButton.disabled = true;
    await saveDeckToSystem();
    retrySaveButton.disabled = false;
  });

  downloadButton.addEventListener('click', async () => {
    if (!slides.length) return;
    downloadButton.disabled = true;
    setStatus('Building the branded PowerPoint and adding speaker notes…');
    try {
      await saveDeckToSystem();
      const blob = await buildPresentation(); const url = URL.createObjectURL(blob); const anchor = document.createElement('a');
      anchor.href = url; anchor.download = `${String(plan.meta?.lessonTitle || 'lesson-presentation').normalize('NFKD').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '').toLowerCase() || 'lesson-presentation'}-southern-leyte.pptx`;
      document.body.append(anchor); anchor.click(); anchor.remove(); window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      setStatus('Branded editable PowerPoint downloaded. The saved system copy is available from Topic Progress.', 'ready');
    } catch (error) { setStatus(error.message || 'The PowerPoint could not be built. Try again.', 'error'); }
    finally { downloadButton.disabled = slides.length < 1; }
  });
  reviewButton?.addEventListener('click', async () => {
    if (!serverSavedAt || !slides.length) return;
    reviewButton.disabled = true;
    if (reviewStatus) reviewStatus.textContent = 'Saving your review…';
    try {
      const result = await postPresentationAction('mark_reviewed');
      serverReviewedAt = String(result.reviewed_at || new Date().toISOString());
      updateReviewControls();
    } catch (error) {
      reviewButton.disabled = false;
      if (reviewStatus) reviewStatus.textContent = error.message || 'The review could not be saved.';
    }
  });

  const requestAiJson = async (prompt, schema) => window.iSchoolAI.generateJson(root, prompt, schema);

    const renderTopicSuggestions = (suggestions) => {
    if (!topicSuggestions) return;
    topicSuggestions.replaceChildren();
    topicSuggestions.hidden = false;
    const heading = make('div', 'presentation-topic-suggestions-heading');
    heading.append(make('strong', '', 'Review suggested topics'), make('small', '', 'Select, rename, or skip suggestions. Your selection will become tracked topics and a new discussion PowerPoint with teacher speaker notes. Existing topics are flagged to avoid duplicates.'));
    topicSuggestions.append(heading);
    const form = make('form', 'presentation-topic-suggestions-form');
    const seen = new Set(existingTopics.map((topic) => topic.trim().toLocaleLowerCase().replace(/\s+/g, ' ')));
    (Array.isArray(suggestions) ? suggestions : []).slice(0, 6).forEach((suggestion, index) => {
      const name = String(suggestion.name || '').trim().slice(0, 180);
      if (!name) return;
      const key = name.toLocaleLowerCase().replace(/\s+/g, ' ');
      const duplicate = seen.has(key);
      seen.add(key);
      const row = make('label', `presentation-topic-suggestion${duplicate ? ' is-duplicate' : ''}`);
      const checkbox = document.createElement('input'); checkbox.type = 'checkbox'; checkbox.checked = !duplicate; checkbox.disabled = duplicate; checkbox.dataset.generatedTopic = '';
      checkbox.dataset.slideStart = String(Math.max(1, Number(suggestion.slideStart) || 1));
      checkbox.dataset.slideEnd = String(Math.max(Number(suggestion.slideStart) || 1, Number(suggestion.slideEnd) || Number(suggestion.slideStart) || 1));
      checkbox.dataset.rationale = String(suggestion.rationale || '').slice(0, 240);
      const input = document.createElement('input'); input.type = 'text'; input.maxLength = 180; input.required = true; input.value = name; input.setAttribute('aria-label', `Suggested topic ${index + 1}`);
      const detail = make('small', '', `Slides ${Math.max(1, Number(suggestion.slideStart) || 1)}–${Math.max(Number(suggestion.slideStart) || 1, Number(suggestion.slideEnd) || Number(suggestion.slideStart) || 1)}${duplicate ? ' · Already tracked for this plan' : ''}`);
      const rationale = make('small', 'presentation-topic-rationale', String(suggestion.rationale || '').slice(0, 240));
      row.append(checkbox, input, detail, rationale); form.append(row);
    });
    const submit = make('button', 'button button-primary', 'Generate discussion PowerPoint & add topics'); submit.type = 'submit';
    const statusLine = make('p', 'approved-tool-muted'); statusLine.setAttribute('role', 'status'); statusLine.setAttribute('aria-live', 'polite');
    form.append(submit, statusLine);
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const selectedTopics = Array.from(form.querySelectorAll('[data-generated-topic]:checked')).map((checkbox) => ({
        name: checkbox.closest('.presentation-topic-suggestion')?.querySelector('input[type="text"]')?.value.trim() || '',
        slideStart: Number(checkbox.dataset.slideStart) || 1,
        slideEnd: Number(checkbox.dataset.slideEnd) || Number(checkbox.dataset.slideStart) || 1,
        rationale: checkbox.dataset.rationale || '',
      })).filter((topic) => topic.name);
      if (!selectedTopics.length) { statusLine.textContent = 'Select at least one new topic.'; return; }
      const aiChoice = window.iSchoolAI?.getChoice(root);
      if (!aiChoice?.provider || !aiChoice?.model) { statusLine.textContent = 'Choose an available AI provider and model before generating the discussion PowerPoint.'; return; }
      submit.disabled = true; submit.textContent = 'Generating discussion…';
      statusLine.textContent = 'Generating teaching explanations, examples, activities, and speaker notes from the reviewed slides…';
      try {
        const discussionSchema = { type: 'object', properties: { slides: { type: 'array', minItems: 5, maxItems: 12, items: { type: 'object', properties: {
          title: { type: 'string' }, body: { type: 'array', minItems: 1, maxItems: 5, items: { type: 'string' } },
          layout: { type: 'string', enum: layoutValues }, visualKind: { type: 'string', enum: visualValues }, visualBrief: { type: 'string' }, speakerNotes: { type: 'string', minLength: 80 },
        }, required: ['title', 'body', 'layout', 'visualKind', 'visualBrief', 'speakerNotes'] } } }, required: ['slides'] };
        const sourceSlides = slides.map((slide, index) => ({ slide: index + 1, title: slide.title, body: slide.body, speakerNotes: String(slide.speakerNotes || '').slice(0, 1000), layout: slide.layout }));
        const topicBrief = selectedTopics.map((topic) => ({ topic: topic.name, sourceSlides: `${topic.slideStart}-${topic.slideEnd}`, reason: topic.rationale }));
        const planSessions = (plan.sessions || []).map((session, index) => ({ session: index + 1, objectives: session.objectives || [] }));
        const discussionPrompt = `Create a teacher-led discussion PowerPoint for the selected topics from this reviewed lesson deck. Subject: ${plan.meta?.subject || ''}. Grade: ${plan.meta?.gradeLevel || ''}. Lesson: ${plan.meta?.lessonTitle || ''}. Lesson focus: ${plan.meta?.topic || ''}. Competency: ${plan.meta?.competency || ''}. Objectives: ${JSON.stringify(planSessions)}. Selected topics and source slide ranges: ${JSON.stringify(topicBrief)}. Reviewed source slides: ${JSON.stringify(sourceSlides)}. Return 5 to 12 slides: one cover titled "Topic Discussion: ${selectedTopics.map((topic) => topic.name).join('; ')}", one short prior-knowledge hook, at least one clear teaching slide for each selected topic, a guided application activity, a check for understanding, and a concise recap or exit ticket; combine the last sections if needed. Learner-facing slide body must contain 2 to 5 concise points. For every selected topic, put a useful 100 to 180 word teacher-led discussion in the relevant slide speakerNotes: explain the idea in grade-appropriate language, connect it to a concrete example supported by the source deck, include a question to ask and an expected answer, and note one likely misconception with a correction. Keep the speaker notes instructional and detailed enough to teach from. Use only facts supported by the saved lesson, objectives, and reviewed slide content; flag an example as illustrative if it is not stated in the source. Do not invent curriculum codes, sources, statistics, or learner information. Choose a supported layout from ${layoutValues.join(', ')} and visual type from ${visualValues.join(', ')} for each slide. Make the first slide a cover. Return JSON only.`;
        const discussion = await requestAiJson(discussionPrompt, discussionSchema);
        const discussionSlides = normalizeSlides(Array.isArray(discussion.slides) ? discussion.slides : []);
        if (discussionSlides.length < 5 || discussionSlides.length > 12) throw new Error('The topic discussion PowerPoint needs between 5 and 12 slides. Generate it again.');
        submit.textContent = 'Building PowerPoint…';
        statusLine.textContent = 'Building the topic discussion PowerPoint; the reviewed source deck will stay unchanged…';
        const discussionTopicNames = selectedTopics.map((topic) => topic.name);
        const discussionPlan = { ...plan, meta: { ...plan.meta, topic: discussionTopicNames.join(' · '), competency: plan.meta?.competency || discussionTopicNames.join(', ') } };
        const presentationBlob = await buildPresentation(discussionSlides, discussionPlan);
        const downloadLink = make('a', 'button button-quiet', 'Download topic discussion PowerPoint');
        downloadLink.href = URL.createObjectURL(presentationBlob);
        downloadLink.download = topicDiscussionFilename(selectedTopics);
        topicSuggestions.querySelector('[data-topic-discussion-download]')?.remove();
        downloadLink.dataset.topicDiscussionDownload = '';
        form.append(downloadLink);
        statusLine.textContent = 'Discussion PowerPoint ready. Saving the selected topic titles to Topic Progress…';
        const body = new FormData();
        body.append('_tab', root.dataset.csrfTab || ''); body.append('_csrf', root.dataset.csrfToken || '');
        body.append('action', 'add_generated_topics'); body.append('lesson_plan_id', planId); body.append('topics_json', JSON.stringify(selectedTopics.map((topic) => topic.name)));
        const response = await fetch(root.dataset.topicSaveUrl || 'teacher_topic_progress_save.php', { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body });
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.error || 'The topics could not be added.');
        statusLine.textContent = `${result.message}${result.skipped ? ` ${result.skipped} duplicate${result.skipped === 1 ? '' : 's'} skipped.` : ''} The discussion PowerPoint is ready to download; teacher explanations are in the speaker notes.`;
        existingTopics.push(...(Array.isArray(result.added) ? result.added : []));
        submit.textContent = 'Topics and PowerPoint ready';
        downloadLink.click();
        const link = make('a', 'button button-quiet', 'Open Topic Progress'); link.href = root.dataset.topicProgressUrl || 'teacher_topic_progress.php'; form.append(link);
      } catch (error) {
        statusLine.textContent = error.message || 'The topics could not be added.';
        submit.disabled = false;
        submit.textContent = 'Generate discussion PowerPoint & add topics';
      }
    });
    topicSuggestions.append(form);
  };

  createTopicsButton?.addEventListener('click', async () => {
    if (!serverReviewedAt || !slides.length) return;
    const aiChoice = window.iSchoolAI?.getChoice(root);
    if (!aiChoice?.provider || !aiChoice?.model) { if (reviewStatus) reviewStatus.textContent = 'Connect and test an AI provider in AI Connections, then choose an available model.'; return; }
    createTopicsButton.disabled = true; createTopicsButton.textContent = 'Generating topics…';
    if (reviewStatus) reviewStatus.textContent = 'Grouping the reviewed slides into teachable topics…';
    const schema = { type: 'object', properties: { topics: { type: 'array', minItems: 1, maxItems: 6, items: { type: 'object', properties: { name: { type: 'string' }, slideStart: { type: 'integer' }, slideEnd: { type: 'integer' }, rationale: { type: 'string' } }, required: ['name', 'slideStart', 'slideEnd', 'rationale'] } } }, required: ['topics'] };
    const planSessions = (plan.sessions || []).map((session, index) => ({ session: index + 1, objectives: session.objectives || [] }));
    const slideBrief = slides.map((slide, index) => ({ slide: index + 1, title: slide.title, body: slide.body, layout: slide.layout }));
    const prompt = `Suggest 1 to 6 distinct teacher-trackable topics for this lesson plan, grouping slide sections into coherent learning chunks. Subject: ${plan.meta?.subject || ''}. Grade: ${plan.meta?.gradeLevel || ''}. Lesson title: ${plan.meta?.lessonTitle || ''}. Lesson focus: ${plan.meta?.topic || ''}. Competency: ${plan.meta?.competency || ''}. Session objectives: ${JSON.stringify(planSessions)}. Existing tracked topics (avoid duplicates and close paraphrases): ${JSON.stringify(existingTopics)}. Reviewed slide outline: ${JSON.stringify(slideBrief)}. Use only meaningful teachable concepts aligned to objectives. Do not create topics for a cover, hook, instructions, activity, practice, assessment, recap, or summary. Group slides when they teach one coherent concept; do not make one topic per slide. If the deck covers only the existing topic, return a new, specific teachable subtopic only when the slides clearly support it; otherwise return the lesson focus as one suggestion and let the teacher skip it. Return concise topic names, inclusive slide number ranges, and a short rationale. Do not invent curriculum objectives or facts.`;
    try {
      const result = await requestAiJson(prompt, schema);
      renderTopicSuggestions(result.topics || []);
      if (reviewStatus) reviewStatus.textContent = 'Select the topics you want; the next step creates their discussion PowerPoint and adds them to Topic Progress.';
    } catch (error) {
      if (reviewStatus) reviewStatus.textContent = error.message || 'Topic suggestions could not be generated.';
    } finally {
      createTopicsButton.disabled = false;
      createTopicsButton.textContent = 'Create topics from deck';
    }
  });

  renderSlides();
  updateReviewControls();
})();
