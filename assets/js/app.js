(() => {
  const tabMeta = document.querySelector('meta[name="ischool-tab-id"]');
  const validTabId = (value) => /^[a-f0-9]{32}$/i.test(value || '');
  const makeTabId = () => {
    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    return [...bytes].map((byte) => byte.toString(16).padStart(2, '0')).join('');
  };
  const pageUrl = new URL(window.location.href);
  let tabId = pageUrl.searchParams.get('tab');
  if (!validTabId(tabId)) tabId = tabMeta?.content;
  if (!validTabId(tabId)) tabId = makeTabId();

  const setTabId = (value) => {
    tabId = value;
    const url = new URL(window.location.href);
    url.searchParams.set('tab', tabId);
    window.history.replaceState(window.history.state, '', url);
    document.querySelectorAll('a[href]').forEach((link) => updateLink(link));
    document.querySelectorAll('form').forEach((form) => updateForm(form));
  };
  const withTab = (value, id = tabId) => {
    try {
      const url = new URL(value, window.location.href);
      if (url.origin !== window.location.origin) return value;
      url.searchParams.set('tab', id);
      return `${url.pathname}${url.search}${url.hash}`;
    } catch { return value; }
  };
  const updateLink = (link) => {
    if (!link.dataset.tabHref) link.dataset.tabHref = link.getAttribute('href') || '';
    if (link.dataset.tabHref && !link.dataset.tabHref.startsWith('javascript:')) {
      link.href = withTab(link.dataset.tabHref);
    }
  };
  const updateForm = (form) => {
    let field = form.querySelector('input[name="_tab"]');
    if (!field) {
      field = document.createElement('input');
      field.type = 'hidden';
      field.name = '_tab';
      form.append(field);
    }
    field.value = tabId;
    form.action = withTab(form.getAttribute('action') || window.location.href);
  };
  setTabId(tabId);

  // If a browser duplicates a tab, the copied URL can share its tab key. Let
  // the older tab keep it and give the duplicate a fresh key.
  if ('BroadcastChannel' in window) {
    const channel = new BroadcastChannel('ischool-tab-context');
    const instanceId = makeTabId();
    const startedAt = Date.now();
    const peers = new Map();
    window.addEventListener('pagehide', () => channel.close(), { once: true });
    channel.onmessage = (event) => {
      const message = event.data;
      if (!message || message.tabId !== tabId || message.instanceId === instanceId) return;
      peers.set(message.instanceId, message.startedAt);
      if (message.type === 'hello') {
        channel.postMessage({ type: 'claim', tabId, instanceId, startedAt });
      }
    };
    const announce = () => channel.postMessage({ type: 'hello', tabId, instanceId, startedAt });
    announce();
    setTimeout(announce, 80);
    setTimeout(() => {
      const duplicateIsOlder = [...peers.entries()].some(([id, time]) => time < startedAt || (time === startedAt && id < instanceId));
      if (duplicateIsOlder) {
        const url = new URL(window.location.href);
        url.searchParams.set('tab', makeTabId());
        window.location.replace(url);
        return;
      }
      channel.close();
    }, 180);
  }

  document.querySelectorAll('a[href]').forEach((link) => updateLink(link));
  document.querySelectorAll('form').forEach((form) => updateForm(form));
  const handleNewTab = (event) => {
    const link = event.target.closest?.('a[href]');
    if (!link) return;
    const opensAnotherTab = link.target === '_blank' || event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1;
    if (!opensAnotherTab) return;
    if (link.hasAttribute('data-preserve-tab-context')) return;
    const originalHref = link.href;
    link.href = withTab(link.dataset.tabHref || originalHref, makeTabId());
    setTimeout(() => { link.href = originalHref; }, 0);
  };
  document.addEventListener('click', handleNewTab, true);
  document.addEventListener('auxclick', handleNewTab, true);

  document.querySelectorAll('[data-attendance-dialog]').forEach((dialog) => {
    const dialogName = dialog.dataset.attendanceDialog;
    const opener = document.querySelector(`[data-open-attendance-dialog="${dialogName}"]`);
    if (!opener) return;
    const closeDialog = () => {
      if (typeof dialog.close === 'function') dialog.close();
      else dialog.removeAttribute('open');
      opener.focus();
    };
    opener.addEventListener('click', () => {
      if (typeof dialog.showModal === 'function') dialog.showModal();
      else dialog.setAttribute('open', '');
    });
    dialog.querySelectorAll('[data-close-attendance-dialog]').forEach((button) => button.addEventListener('click', closeDialog));
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) closeDialog();
    });
    dialog.addEventListener('close', () => opener.focus());
  });

  const toggle = document.querySelector('.nav-toggle');
  const nav = document.querySelector('.main-nav');
  if (toggle && nav) {
    toggle.addEventListener('click', () => {
      const opened = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', String(opened));
      toggle.setAttribute('aria-label', opened ? 'Close navigation' : 'Open navigation');
    });
    nav.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => {
      nav.classList.remove('open');
      toggle.setAttribute('aria-expanded', 'false');
    }));
  }

  const eyeIcon = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
  const eyeOffIcon = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-6 10-6c2.1 0 3.9.7 5.4 1.6M22 12s-1.3 2.2-3.8 4M2 12s1.3-2.2 3.8-4M3 3l18 18"></path><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path></svg>';
  document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    if (!input) return;
    button.addEventListener('click', () => {
      const showPassword = input.type === 'password';
      input.type = showPassword ? 'text' : 'password';
      button.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
      button.setAttribute('aria-pressed', String(showPassword));
      button.innerHTML = showPassword ? eyeOffIcon : eyeIcon;
    });
  });

  document.querySelectorAll('[data-profile-photo-dialog]').forEach((dialog) => {
    const form = dialog.closest('.profile-photo-form');
    const input = form?.querySelector('[data-profile-photo-input]');
    const stage = dialog.querySelector('[data-profile-photo-crop-stage]');
    const preview = dialog.querySelector('[data-profile-photo-crop-image]');
    const placeholder = dialog.querySelector('[data-profile-photo-crop-placeholder]');
    const zoom = dialog.querySelector('[data-profile-photo-zoom]');
    const error = dialog.querySelector('[data-profile-photo-error]');
    const saveButton = dialog.querySelector('[data-save-cropped-photo]');
    const chooseButton = dialog.querySelector('.profile-photo-file-button');
    if (!form || !input || !stage || !preview || !zoom || !saveButton) return;

    let sourceUrl = '';
    let photoWidth = 0;
    let photoHeight = 0;
    let offsetX = 0;
    let offsetY = 0;
    let drag = null;
    let cropSaveAttempt = 0;
    let imageLoadAttempt = 0;

    const showError = (message) => {
      if (!error) return;
      error.textContent = message;
      error.hidden = !message;
    };
    const cropSize = () => stage.getBoundingClientRect().width;
    const imageSize = () => {
      const size = cropSize();
      const scale = Math.max(size / photoWidth, size / photoHeight) * Number(zoom.value || 1);
      return { size, width: photoWidth * scale, height: photoHeight * scale };
    };
    const updateCrop = () => {
      if (!photoWidth || !photoHeight) return;
      const crop = imageSize();
      offsetX = Math.max((crop.size - crop.width) / 2, Math.min((crop.width - crop.size) / 2, offsetX));
      offsetY = Math.max((crop.size - crop.height) / 2, Math.min((crop.height - crop.size) / 2, offsetY));
      preview.style.width = `${crop.width}px`;
      preview.style.height = `${crop.height}px`;
      preview.style.left = `calc(50% + ${offsetX}px)`;
      preview.style.top = `calc(50% + ${offsetY}px)`;
    };
    const clearPhoto = () => {
      imageLoadAttempt += 1;
      if (sourceUrl) URL.revokeObjectURL(sourceUrl);
      sourceUrl = '';
      photoWidth = 0;
      photoHeight = 0;
      offsetX = 0;
      offsetY = 0;
      preview.removeAttribute('src');
      preview.onload = null;
      preview.onerror = null;
      preview.hidden = true;
      if (placeholder) placeholder.hidden = false;
      zoom.value = '1';
      zoom.disabled = true;
      saveButton.disabled = true;
      saveButton.textContent = 'Save photo';
      input.value = '';
    };
    const openDialog = () => {
      showError('');
      if (typeof dialog.showModal === 'function') dialog.showModal();
      else dialog.setAttribute('open', '');
      window.requestAnimationFrame(() => chooseButton?.focus());
    };

    form.querySelectorAll('[data-open-profile-photo-modal]').forEach((button) => {
      button.addEventListener('click', openDialog);
    });
    const closeDialog = () => {
      cropSaveAttempt += 1;
      if (typeof dialog.close === 'function') dialog.close();
      else {
        dialog.removeAttribute('open');
        clearPhoto();
        showError('');
      }
    };
    dialog.querySelectorAll('[data-close-profile-photo-modal]').forEach((button) => button.addEventListener('click', closeDialog));
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) closeDialog();
    });
    dialog.addEventListener('close', () => {
      cropSaveAttempt += 1;
      clearPhoto();
      showError('');
    });
    chooseButton?.addEventListener('click', () => input.click());

    input.addEventListener('change', () => {
      const file = input.files?.[0];
      clearPhoto();
      showError('');
      if (!file) return;
      if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        showError('Choose a JPG, PNG, or WebP image.');
        input.value = '';
        return;
      }
      if (file.size > 5 * 1024 * 1024) {
        showError('Choose an image smaller than 5 MB.');
        input.value = '';
        return;
      }
      sourceUrl = URL.createObjectURL(file);
      const imageUrl = sourceUrl;
      const loadAttempt = imageLoadAttempt;
      preview.onload = () => {
        if (loadAttempt !== imageLoadAttempt) return;
        photoWidth = preview.naturalWidth;
        photoHeight = preview.naturalHeight;
        if (!photoWidth || !photoHeight || photoWidth > 6000 || photoHeight > 6000) {
          clearPhoto();
          showError('Choose an image no larger than 6000 by 6000 pixels.');
          return;
        }
        preview.hidden = false;
        if (placeholder) placeholder.hidden = true;
        zoom.disabled = false;
        saveButton.disabled = false;
        updateCrop();
      };
      preview.onerror = () => {
        if (loadAttempt !== imageLoadAttempt) return;
        clearPhoto();
        showError('This image could not be opened. Choose a JPG, PNG, or WebP photo.');
      };
      preview.src = imageUrl;
    });

    zoom.addEventListener('input', updateCrop);
    stage.addEventListener('pointerdown', (event) => {
      if (!photoWidth) return;
      drag = { x: event.clientX, y: event.clientY, offsetX, offsetY };
      stage.setPointerCapture(event.pointerId);
      stage.classList.add('is-dragging');
      event.preventDefault();
    });
    stage.addEventListener('pointermove', (event) => {
      if (!drag) return;
      offsetX = drag.offsetX + event.clientX - drag.x;
      offsetY = drag.offsetY + event.clientY - drag.y;
      updateCrop();
    });
    const stopDragging = () => {
      drag = null;
      stage.classList.remove('is-dragging');
    };
    stage.addEventListener('pointerup', stopDragging);
    stage.addEventListener('pointercancel', stopDragging);
    stage.addEventListener('lostpointercapture', stopDragging);

    saveButton.addEventListener('click', () => {
      if (!photoWidth || !photoHeight) return;
      const crop = imageSize();
      const outputSize = 512;
      const ratio = outputSize / crop.size;
      const canvas = document.createElement('canvas');
      canvas.width = outputSize;
      canvas.height = outputSize;
      const context = canvas.getContext('2d');
      if (!context) {
        showError('Your browser could not prepare this photo. Please try another browser.');
        return;
      }
      context.fillStyle = '#fff';
      context.fillRect(0, 0, outputSize, outputSize);
      const left = (crop.size / 2 + offsetX - crop.width / 2) * ratio;
      const top = (crop.size / 2 + offsetY - crop.height / 2) * ratio;
      context.drawImage(preview, left, top, crop.width * ratio, crop.height * ratio);
      saveButton.disabled = true;
      saveButton.textContent = 'Saving...';
      const saveAttempt = ++cropSaveAttempt;
      canvas.toBlob((blob) => {
        if (saveAttempt !== cropSaveAttempt) return;
        saveButton.textContent = 'Save photo';
        if (!blob) {
          saveButton.disabled = false;
          showError('The cropped photo could not be prepared. Please try again.');
          return;
        }
        try {
          const croppedFile = new File([blob], 'profile-photo.jpg', { type: 'image/jpeg' });
          const transfer = new DataTransfer();
          transfer.items.add(croppedFile);
          input.files = transfer.files;
          form.requestSubmit();
        } catch {
          saveButton.disabled = false;
          showError('This browser could not prepare the cropped photo. Please update your browser and try again.');
        }
      }, 'image/jpeg', 0.9);
    });
  });

  const roleSelect = document.querySelector('#role-select');
  const learnerFields = document.querySelector('.learner-fields');
  const gradeInput = learnerFields?.querySelector('[name="grade_level"]');
  const identifierLabel = document.querySelector('#login-identifier-label');
  const identifierInput = document.querySelector('#login-identifier');
  const roleHint = document.querySelector('#role-hint');
  const hints = {
    learner: 'Learners sign in with their LRN and the password provided by a teacher after an SF1 import. Parents use the learner account.',
    teacher: 'Use your email address to sign in after a school head approves your account.',
    subject_coordinator: 'Use your email address to sign in after a school head approves your account and assigns your subject area.',
    school_head: 'Use your email address to sign in. School-head accounts are ready after signup.'
  };
  const updateRole = () => {
    if (!roleSelect) return;
    const learner = roleSelect.value === 'learner';
    if (learnerFields) learnerFields.hidden = !learner;
    if (gradeInput) gradeInput.required = learner;
    if (identifierLabel) identifierLabel.textContent = learner ? 'Learner Reference Number (LRN)' : 'Email address';
    if (identifierInput) {
      identifierInput.type = learner ? 'text' : 'email';
      identifierInput.maxLength = learner ? 40 : 190;
      identifierInput.autocomplete = learner ? 'username' : 'email';
      identifierInput.placeholder = learner ? 'Enter your LRN' : 'you@school.edu.ph';
    }
    if (roleHint) roleHint.textContent = hints[roleSelect.value] || hints.learner;
  };
  roleSelect?.addEventListener('change', () => {
    if (identifierInput) identifierInput.value = '';
    updateRole();
  });
  updateRole();

  document.querySelectorAll('[data-score-subject]').forEach((subjectSelect) => {
    const typeSelect = document.getElementById(subjectSelect.dataset.scoreSubject);
    if (!typeSelect) return;
    const updateScoreTypes = () => {
      let available = false;
      Array.from(typeSelect.options).slice(1).forEach((option) => {
        const matchesSubject = option.dataset.subjectId === subjectSelect.value;
        option.hidden = !matchesSubject;
        available ||= matchesSubject;
        if (!matchesSubject && option.selected) typeSelect.value = '';
      });
      typeSelect.disabled = !subjectSelect.value || !available;
      if (!available && subjectSelect.value) typeSelect.options[0].textContent = 'Add a score type for this subject first';
      else typeSelect.options[0].textContent = 'Choose a subject first';
    };
    subjectSelect.addEventListener('change', updateScoreTypes);
    updateScoreTypes();
  });

  const scoreItemSelect = document.querySelector('[data-score-item]');
  const scoreValueInput = document.querySelector('[data-score-value]');
  const updateScoreLimit = () => {
    if (!scoreItemSelect || !scoreValueInput) return;
    const total = scoreItemSelect.selectedOptions[0]?.dataset.totalPoints;
    scoreValueInput.max = total || '10000';
  };
  scoreItemSelect?.addEventListener('change', updateScoreLimit);
  updateScoreLimit();

  const kinderCurriculumTemplate = document.querySelector('#kinder-curriculum-fields-template');
  if (kinderCurriculumTemplate) {
    document.querySelectorAll('form').forEach((form) => {
      const action = form.querySelector('input[name="action"]')?.value;
      if (action !== 'add_lesson' && action !== 'update_lesson') return;
      const gradeInput = form.querySelector('input[name="grade_level"]');
      const objectivesInput = form.querySelector('textarea[name="objectives"]');
      if (!gradeInput || form.querySelector('[data-kinder-curriculum-fields]')) return;

      const fragment = kinderCurriculumTemplate.content.cloneNode(true);
      const fields = fragment.querySelector('[data-kinder-curriculum-fields]');
      const topicLabel = form.querySelector('input[name="topic"]')?.closest('label');
      const objectivesLabel = objectivesInput?.closest('label');
      if (objectivesLabel) objectivesLabel.before(fragment);
      else if (topicLabel) topicLabel.after(fragment);
      else form.append(fragment);

      const curriculumFields = form.querySelector('[data-kinder-curriculum-fields]');
      const themeSelect = curriculumFields?.querySelector('[data-kinder-theme-select]');
      const controls = curriculumFields?.querySelectorAll('input, select, button') ?? [];
      const isKindergarten = () => /^(k|kinder|kindergarten)$/i.test(gradeInput.value.trim());

      const updateThemePanels = () => {
        const selectedTheme = themeSelect?.value ?? '';
        curriculumFields?.querySelectorAll('[data-kinder-theme-panel]').forEach((panel) => {
          const active = panel.dataset.kinderThemePanel === selectedTheme;
          panel.hidden = !active;
          panel.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => {
            checkbox.disabled = !isKindergarten() || fields.dataset.catalogReady !== '1' || !active;
            if (!active) checkbox.required = false;
          });
        });
      };

      const updateCurriculumFields = () => {
        const active = isKindergarten();
        const ready = fields.dataset.catalogReady === '1';
        curriculumFields.hidden = !active;
        controls.forEach((control) => {
          control.disabled = !active || !ready;
          if (control.matches('[data-kinder-required]')) control.required = active && ready;
        });
        updateThemePanels();
      };

      gradeInput.addEventListener('input', updateCurriculumFields);
      gradeInput.addEventListener('change', updateCurriculumFields);
      themeSelect?.addEventListener('change', updateThemePanels);
      curriculumFields?.querySelectorAll('[data-kinder-target-text]').forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
          const firstVisibleTarget = curriculumFields.querySelector('[data-kinder-theme-panel]:not([hidden]) [data-kinder-target-text]');
          firstVisibleTarget?.setCustomValidity('');
        });
      });
      curriculumFields?.querySelector('[data-copy-kinder-objectives]')?.addEventListener('click', () => {
        if (!objectivesInput) return;
        const selected = Array.from(curriculumFields.querySelectorAll('[data-kinder-theme-panel]:not([hidden]) [data-kinder-target-text]:checked'));
        objectivesInput.value = selected.map((checkbox) => checkbox.dataset.kinderTargetText).join('\n');
        objectivesInput.focus();
      });
      form.addEventListener('submit', (event) => {
        if (!isKindergarten() || fields.dataset.catalogReady !== '1') return;
        const firstVisibleTarget = curriculumFields.querySelector('[data-kinder-theme-panel]:not([hidden]) [data-kinder-target-text]');
        const hasSelection = curriculumFields.querySelector('[data-kinder-theme-panel]:not([hidden]) [data-kinder-target-text]:checked');
        if (!hasSelection && firstVisibleTarget) {
          firstVisibleTarget.setCustomValidity('Select at least one competency for this Kindergarten lesson.');
          firstVisibleTarget.reportValidity();
          event.preventDefault();
        }
      });
      updateCurriculumFields();
    });
  }

  const revealItems = document.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.body.classList.add('motion-enabled');
    const observer = new IntersectionObserver((entries) => entries.forEach((entry) => {
      if (entry.isIntersecting) {
        entry.target.classList.add('visible');
        observer.unobserve(entry.target);
      }
    }), { threshold: 0.12 });
    revealItems.forEach((item) => observer.observe(item));
  } else revealItems.forEach((item) => item.classList.add('visible'));
})();
