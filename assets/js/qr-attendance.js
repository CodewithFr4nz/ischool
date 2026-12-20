(() => {
  const tokenPattern = /^[A-Za-z0-9_-]{40,48}$/;
  const setResult = (root, title, copy, state = 'ready') => {
    const box = root.querySelector('[data-qr-result]');
    if (!box) return;
    const resultDialog = root.querySelector('[data-qr-checkin-dialog]');
    // Gate confirmations use the dialog; keep inline feedback for errors and class scans.
    box.hidden = typeof resultDialog?.showModal === 'function' && state !== 'error';
    box.classList.remove('is-duplicate', 'is-error');
    if (state === 'duplicate') box.classList.add('is-duplicate');
    if (state === 'error') box.classList.add('is-error');
    const titleNode = box.querySelector('[data-qr-result-title]');
    const copyNode = box.querySelector('[data-qr-result-copy]');
    if (titleNode) titleNode.textContent = title;
    if (copyNode) copyNode.textContent = copy;
  };

  const submitRequest = async (root, form, overrides = {}) => {
    const data = new URLSearchParams(new FormData(form));
    Object.entries(overrides).forEach(([key, value]) => data.set(key, value));
    const response = await fetch(root.dataset.qrEndpoint || 'qr_attendance_scan.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'Accept': 'application/json' },
      body: data.toString()
    });
    const result = await response.json().catch(() => null);
    if (!response.ok || !result || !result.ok) throw new Error(result?.message || 'The scan could not be saved. Check the connection and try again.');
    return result;
  };

  const showScan = (root, result) => {
    const learner = result.learner || {};
    const movement = result.movement || 'check_in';
    const actionLabel = movement === 'check_out' ? 'Check-out' : 'Check-in';
    const title = result.duplicate ? (movement === 'check_out' ? 'Already checked out' : 'Already checked in') : (result.status || `${actionLabel} recorded`);
    const details = [learner.name, learner.gender ? `Gender: ${learner.gender}` : '', [learner.grade, learner.section ? `Section: ${learner.section}` : ''].filter(Boolean).join(' · '), result.subject, result.session, result.status, result.scanned_at].filter(Boolean).join(' · ');
    setResult(root, title, details || result.message, result.duplicate ? 'duplicate' : 'ready');
    if (root.dataset.qrMode === 'gate' && !result.duplicate) {
      let list = document.querySelector('[data-qr-arrival-list]');
      if (!list) {
        const empty = document.querySelector('.qr-arrival-card .qr-empty-state');
        if (empty) {
          list = document.createElement('div');
          list.className = 'qr-arrival-list';
          list.dataset.qrArrivalList = '';
          empty.replaceWith(list);
        }
      }
      if (list) {
        const row = document.createElement('article');
        row.className = 'qr-arrival-row';
        const isOut = movement === 'check_out';
        const check = document.createElement('span'); check.className = `qr-arrival-check${isOut ? ' is-checkout' : ''}`; check.textContent = isOut ? '↗' : '✓'; check.setAttribute('aria-hidden', 'true');
        const person = document.createElement('div'); person.className = 'qr-arrival-person';
        if (learner.photo_url) {
          const photo = document.createElement('img'); photo.className = 'qr-arrival-photo'; photo.src = learner.photo_url; photo.alt = ''; photo.loading = 'lazy';
          photo.addEventListener('error', () => { const fallback = document.createElement('span'); fallback.className = 'qr-arrival-photo qr-arrival-photo-fallback'; fallback.setAttribute('aria-hidden', 'true'); fallback.textContent = (learner.name || 'Learner').split(/[\s,]+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase(); photo.replaceWith(fallback); }, { once: true });
          person.append(photo);
        } else {
          const fallback = document.createElement('span'); fallback.className = 'qr-arrival-photo qr-arrival-photo-fallback'; fallback.setAttribute('aria-hidden', 'true'); fallback.textContent = (learner.name || 'Learner').split(/[\s,]+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
          person.append(fallback);
        }
        const copy = document.createElement('span'); copy.className = 'qr-arrival-copy';
        const name = document.createElement('b'); name.textContent = learner.name || 'Learner';
        const meta = document.createElement('small'); meta.textContent = [learner.grade, learner.section ? `Section: ${learner.section}` : ''].filter(Boolean).join(' · ');
        copy.append(name, meta);
        person.append(copy);
        const time = document.createElement('span'); time.className = 'qr-arrival-time'; time.textContent = result.scanned_at || '';
        const source = document.createElement('small'); source.textContent = `${isOut ? 'Check-out' : 'Check-in'} · ${result.source === 'manual' ? 'Manual' : 'QR'}`; time.append(source);
        row.append(check, person, time); list.prepend(row);
        const empty = document.querySelector('.qr-empty-state'); if (empty) empty.remove();
        while (list.children.length > 40) list.lastElementChild?.remove();
        const arrivalCount = document.querySelector('[data-qr-arrival-count]');
        if (arrivalCount) arrivalCount.textContent = String(list.children.length);
      }
    }
    if (root.dataset.qrMode === 'class' && result.learner?.id) {
      const row = document.querySelector(`[data-attendance-learner-id="${CSS.escape(String(result.learner.id))}"]`);
      if (row && result.status) {
        const oldStatus = row.dataset.studentStatus || 'not_recorded';
        const newStatus = result.status.toLowerCase();
        if (!result.duplicate && oldStatus !== newStatus) {
          const countKey = (status) => status === 'not_recorded' ? 'unrecorded' : status;
          const oldCount = document.querySelector(`.count-${countKey(oldStatus)} b`);
          const newCount = document.querySelector(`.count-${countKey(newStatus)} b`);
          if (oldCount) oldCount.textContent = String(Math.max(0, Number(oldCount.textContent) - 1));
          if (newCount) newCount.textContent = String(Number(newCount.textContent) + 1);
        }
        row.dataset.studentStatus = newStatus;
        const pill = row.querySelector('.attendance-status-pill');
        if (pill) { pill.className = `attendance-status-pill status-${newStatus}`; pill.textContent = result.status; }
      }
    }
  };

  document.querySelectorAll('[data-qr-scanner]').forEach((root) => {
    const video = root.querySelector('[data-qr-video]');
    const canvas = root.querySelector('[data-qr-canvas]');
    const context = canvas?.getContext('2d', { willReadFrequently: true });
    const form = root.querySelector('[data-qr-scan-form]');
    const start = root.querySelector('[data-qr-start]');
    const stop = root.querySelector('[data-qr-stop]');
    const placeholder = root.querySelector('[data-qr-camera-placeholder]');
    const cameraNote = root.querySelector('[data-qr-camera-note]');
    const scanHud = root.querySelector('[data-qr-scan-hud]');
    const processing = root.querySelector('[data-qr-processing]');
    const resultDialog = root.querySelector('[data-qr-checkin-dialog]');
    const resultScope = root.dataset.qrResultScope || '';
    const resultStorageKey = resultDialog && resultScope ? `ischool:guard-open-checkin:${location.pathname}` : '';
    const movementInputs = [...root.querySelectorAll('[data-qr-movement]')];
    const movementChoices = [...root.querySelectorAll('[data-qr-movement-choice]')];
    const setMovement = (movement) => {
      movementInputs.forEach((input) => { input.value = movement; });
      movementChoices.forEach((button) => {
        const active = button.dataset.qrMovementChoice === movement;
        button.setAttribute('aria-pressed', String(active));
      });
      const manualSubmit = root.querySelector('[data-qr-manual-submit]');
      if (manualSubmit) manualSubmit.textContent = movement === 'check_out' ? 'Record check-out' : 'Record check-in';
    };
    movementChoices.forEach((button) => button.addEventListener('click', () => setMovement(button.dataset.qrMovementChoice)));
    let stream = null;
    let frame = 0;
    let cameraSession = 0;
    let nativeDetector = null;
    let busy = false;
    let resumeAt = 0;
    let lastDecoded = '';
    let lastDecodedAt = 0;
    let lastFrameAt = 0;
    let lastCodeAt = 0;
    let frameErrors = 0;
    let pendingGateVerification = null;
    const confirmIdentityButton = root.querySelector('[data-qr-confirm-identity]');
    const identityInstruction = root.querySelector('[data-qr-identity-instruction]');
    const identityLoading = root.querySelector('[data-qr-identity-loading]');
    const identityWarning = root.querySelector('[data-qr-identity-warning]');
    const aimingNote = 'Hold the whole QR code inside the frame, including its white border. Keep the phone steady and avoid screen glare.';

    const clearSavedResult = () => {
      if (!resultStorageKey) return;
      try { sessionStorage.removeItem(resultStorageKey); } catch { /* Storage may be disabled. */ }
    };

    const setProcessing = (active) => {
      root.classList.toggle('is-qr-processing', active);
      if (processing) processing.hidden = !active;
    };

    const stopCamera = () => {
      cameraSession += 1;
      cancelAnimationFrame(frame);
      if (stream) stream.getTracks().forEach((track) => track.stop());
      stream = null;
      nativeDetector = null;
      if (video) { video.pause(); video.srcObject = null; }
      if (placeholder) placeholder.hidden = false;
      if (start) start.disabled = false;
      if (stop) stop.disabled = true;
      root.classList.remove('is-camera-on');
      if (scanHud) scanHud.hidden = true;
      setProcessing(false);
    };

    const setDialogLearner = (learner, identityReview = false) => {
      const name = learner.name || 'Learner';
      const initialsValue = name.split(/[\s,]+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
      const nameNode = resultDialog?.querySelector('[data-qr-checkin-name]');
      const initialsNode = resultDialog?.querySelector('[data-qr-checkin-initials]');
      const photoNode = resultDialog?.querySelector('[data-qr-checkin-photo]');
      const canConfirmIdentity = () => identityReview && resultDialog?.dataset.state === 'identity' && Boolean(pendingGateVerification);
      if (nameNode) nameNode.textContent = name;
      if (initialsNode) initialsNode.textContent = initialsValue || 'L';
      const useFallback = () => {
        if (photoNode) photoNode.hidden = true;
        if (initialsNode) initialsNode.hidden = false;
        if (canConfirmIdentity()) {
          if (identityInstruction) identityInstruction.hidden = true;
          if (identityLoading) identityLoading.hidden = true;
          if (identityWarning) identityWarning.hidden = false;
          if (confirmIdentityButton) confirmIdentityButton.disabled = true;
        }
      };
      if (!photoNode || !learner.photo_url) {
        useFallback();
        return false;
      }
      photoNode.onload = () => {
        photoNode.hidden = false;
        if (initialsNode) initialsNode.hidden = true;
        if (canConfirmIdentity()) {
          if (identityInstruction) identityInstruction.hidden = false;
          if (identityLoading) identityLoading.hidden = true;
          if (identityWarning) identityWarning.hidden = true;
          if (confirmIdentityButton) confirmIdentityButton.disabled = false;
        }
      };
      photoNode.onerror = useFallback;
      photoNode.alt = identityReview ? `Learner account photo for ${name}` : `Learner photo: ${name}`;
      photoNode.hidden = true;
      if (initialsNode) initialsNode.hidden = identityReview;
      photoNode.removeAttribute('src');
      photoNode.src = learner.photo_url;
      if (identityReview && confirmIdentityButton) confirmIdentityButton.disabled = true;
      return true;
    };

    const showCheckinDialog = (result) => {
      if (typeof resultDialog?.showModal !== 'function') return;
      const learner = result.learner || {};
      const name = learner.name || 'Learner';
      const duplicate = Boolean(result.duplicate);
      const movement = result.movement || (root.dataset.qrMode === 'class' ? 'class' : (form?.querySelector('[name="movement"]')?.value || 'check_in'));
      const isCheckout = movement === 'check_out';
      const isClass = movement === 'class';
      const title = isClass
        ? (duplicate ? 'Already recorded' : `${result.status || 'Attendance'} recorded`)
        : (duplicate ? (isCheckout ? 'Already checked out' : 'Already checked in') : (isCheckout ? 'Check-out successful' : 'Check-in successful'));
      const checkInPanel = resultDialog.querySelector('[data-qr-checkin-panel]');
      const checkOutPanel = resultDialog.querySelector('[data-qr-checkout-panel]');
      const identityIcon = resultDialog.querySelector('[data-qr-identity-icon]');
      const identityError = resultDialog.querySelector('[data-qr-identity-error]');
      const scanNextButton = resultDialog.querySelector('[data-qr-scan-next]');
      const closeButton = resultDialog.querySelector('[data-qr-checkin-close]');
      if (checkInPanel) checkInPanel.hidden = isCheckout && !result.check_in_at;
      if (checkOutPanel) checkOutPanel.hidden = !result.check_out_at;
      if (identityInstruction) identityInstruction.hidden = true;
      if (identityLoading) identityLoading.hidden = true;
      if (identityWarning) identityWarning.hidden = true;
      if (identityError) { identityError.hidden = true; identityError.textContent = ''; }
      if (confirmIdentityButton) { confirmIdentityButton.hidden = true; confirmIdentityButton.disabled = true; }
      if (scanNextButton) scanNextButton.hidden = false;
      if (closeButton) closeButton.textContent = 'Done';
      const checkoutNode = resultDialog.querySelector('[data-qr-checkout-time]');
      if (checkoutNode) checkoutNode.textContent = result.check_out_at || '';
      const checkoutNote = resultDialog.querySelector('[data-qr-checkout-note]');
      if (checkoutNote) checkoutNote.textContent = result.duplicate ? 'The original departure time is unchanged.' : 'Departure recorded for this visit.';
      const values = {
        eyebrow: isClass ? 'CLASS ATTENDANCE' : 'SCHOOL GATE',
        title,
        description: isClass
          ? (duplicate ? 'This learner already has attendance recorded for this session.' : `Attendance was recorded for ${result.subject || 'this class session'}.`)
          : (duplicate ? (isCheckout ? 'This learner already has a recorded departure.' : 'This learner is still checked in. Record a check-out before another arrival.') : (isCheckout ? 'The learner’s departure has been recorded.' : 'The learner’s school arrival has been recorded.')),
        name,
        initials: name.split(/[\s,]+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase(),
        gender: learner.gender || 'Not set',
        grade: learner.grade || 'Not set',
        section: learner.section || 'Not set',
        time: result.check_in_at || result.scanned_at || 'Not available',
        subject: result.subject || '',
        'time-label': isClass ? 'Attendance time' : (isCheckout ? 'Check-out time' : 'Check-in time'),
        'time-note': duplicate ? 'The original attendance time is unchanged.' : 'Recorded in the school’s local time.',
        status: result.status || '',
        session: result.session || ''
      };
      Object.entries(values).forEach(([key, value]) => {
        const node = resultDialog.querySelector(`[data-qr-checkin-${key}]`);
        if (node) node.textContent = value;
      });
      setDialogLearner(learner);
      resultDialog.dataset.state = duplicate ? 'duplicate' : (isCheckout ? 'checkout' : 'success');
      resultDialog.querySelector('[data-qr-success-icon]').toggleAttribute('hidden', duplicate);
      resultDialog.querySelector('[data-qr-duplicate-icon]').toggleAttribute('hidden', !duplicate);
      if (identityIcon) identityIcon.hidden = true;
      // Release the camera and prevent another scan while the guard reviews this learner.
      stopCamera();
      if (!resultDialog.open) resultDialog.showModal();
      document.body.classList.add('is-qr-result-open');
      resultDialog.querySelector('[data-qr-checkin-title]')?.focus();
      if (resultStorageKey) {
        try {
          // Save only the visible confirmation, never the QR credential or an attendance request.
          sessionStorage.setItem(resultStorageKey, JSON.stringify({
            scope: resultScope,
            result: {
              duplicate,
              movement,
              scanned_at: result.scanned_at || values.time,
              check_in_at: result.check_in_at || (movement === 'check_in' ? values.time : ''),
              check_out_at: result.check_out_at || '',
              status: result.status || '',
              subject: result.subject || '',
              session: result.session || '',
              learner: { name: values.name, gender: values.gender, grade: values.grade, section: values.section, photo_url: learner.photo_url || '' }
            }
          }));
        } catch { /* The current dialog still works when storage is unavailable. */ }
      }
    };

    const showIdentityReview = (result, credential) => {
      if (typeof resultDialog?.showModal !== 'function') return;
      const learner = result.learner || {};
      const movement = result.movement || 'check_in';
      const isCheckout = movement === 'check_out';
      pendingGateVerification = {
        credential,
        verificationToken: result.verification_token || '',
        movement,
        photoUrl: learner.photo_url || ''
      };
      resultDialog.dataset.state = 'identity';
      resultDialog.querySelector('[data-qr-checkin-eyebrow]').textContent = 'IDENTITY CHECK · QR SCAN';
      resultDialog.querySelector('[data-qr-checkin-title]').textContent = 'Confirm this learner';
      resultDialog.querySelector('[data-qr-checkin-description]').textContent = 'Compare the learner at the gate with this account photo. Attendance is not saved until you confirm.';
      resultDialog.querySelector('[data-qr-checkin-gender]').textContent = learner.gender || 'Not set';
      resultDialog.querySelector('[data-qr-checkin-grade]').textContent = learner.grade || 'Grade not set';
      resultDialog.querySelector('[data-qr-checkin-section]').textContent = learner.section || 'Section not set';
      resultDialog.querySelector('[data-qr-checkin-panel]').hidden = true;
      resultDialog.querySelector('[data-qr-checkout-panel]').hidden = true;
      if (identityInstruction) identityInstruction.hidden = true;
      if (identityLoading) identityLoading.hidden = false;
      if (identityWarning) identityWarning.hidden = true;
      const identityError = resultDialog.querySelector('[data-qr-identity-error]');
      if (identityError) { identityError.hidden = true; identityError.textContent = ''; }
      if (confirmIdentityButton) {
        confirmIdentityButton.hidden = false;
        confirmIdentityButton.disabled = true;
        confirmIdentityButton.textContent = `Confirm identity & record ${isCheckout ? 'check-out' : 'check-in'}`;
      }
      const scanNextButton = resultDialog.querySelector('[data-qr-scan-next]');
      const closeButton = resultDialog.querySelector('[data-qr-checkin-close]');
      if (scanNextButton) scanNextButton.hidden = true;
      if (closeButton) closeButton.textContent = 'Cancel scan';
      resultDialog.querySelector('[data-qr-success-icon]').hidden = true;
      resultDialog.querySelector('[data-qr-duplicate-icon]').hidden = true;
      const identityIcon = resultDialog.querySelector('[data-qr-identity-icon]');
      if (identityIcon) identityIcon.hidden = false;
      setDialogLearner(learner, true);
      stopCamera();
      if (!resultDialog.open) resultDialog.showModal();
      document.body.classList.add('is-qr-result-open');
      resultDialog.querySelector('[data-qr-checkin-title]')?.focus();
    };

    const dismissCheckinDialog = () => {
      pendingGateVerification = null;
      lastDecoded = '';
      clearSavedResult();
      resultDialog?.close();
    };
    resultDialog?.querySelectorAll('[data-qr-checkin-close]').forEach((button) => button.addEventListener('click', dismissCheckinDialog));
    resultDialog?.querySelector('[data-qr-scan-next]')?.addEventListener('click', () => {
      dismissCheckinDialog();
      lastDecoded = '';
      resumeAt = 0;
      start?.click();
    });
    resultDialog?.addEventListener('cancel', () => { pendingGateVerification = null; clearSavedResult(); });
    resultDialog?.addEventListener('close', () => {
      if (resultDialog.open) return;
      pendingGateVerification = null;
      clearSavedResult();
      document.body.classList.remove('is-qr-result-open');
      start?.focus();
    });
    resultDialog?.addEventListener('click', (event) => {
      if (event.target !== resultDialog) return;
      const bounds = resultDialog.getBoundingClientRect();
      if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dismissCheckinDialog();
    });

    confirmIdentityButton?.addEventListener('click', async () => {
      if (busy || !pendingGateVerification || !pendingGateVerification.photoUrl || !pendingGateVerification.verificationToken) return;
      busy = true;
      confirmIdentityButton.disabled = true;
      confirmIdentityButton.textContent = 'Recording attendance…';
      try {
        const result = await submitRequest(root, form, {
          mode: 'gate_confirm',
          credential: pendingGateVerification.credential,
          movement: pendingGateVerification.movement,
          verification_token: pendingGateVerification.verificationToken
        });
        pendingGateVerification = null;
        showScan(root, result);
        showCheckinDialog(result);
      } catch (error) {
        pendingGateVerification = null;
        const identityError = resultDialog.querySelector('[data-qr-identity-error]');
        if (identityError) { identityError.textContent = error.message; identityError.hidden = false; }
      } finally {
        busy = false;
        if (confirmIdentityButton && !confirmIdentityButton.hidden) {
          confirmIdentityButton.disabled = !pendingGateVerification || !pendingGateVerification.photoUrl;
          confirmIdentityButton.textContent = `Confirm identity & record ${pendingGateVerification?.movement === 'check_out' ? 'check-out' : 'check-in'}`;
        }
      }
    });

    const createNativeDetector = async () => {
      try {
        if (typeof window.BarcodeDetector !== 'function') return null;
        const formats = await window.BarcodeDetector.getSupportedFormats();
        return formats.includes('qr_code') ? new window.BarcodeDetector({ formats: ['qr_code'] }) : null;
      } catch {
        return null;
      }
    };

    const decodeRegion = (x, y, width, height) => {
      const scale = Math.min(1, 960 / Math.max(width, height));
      const frameWidth = Math.max(1, Math.round(width * scale));
      const frameHeight = Math.max(1, Math.round(height * scale));
      if (canvas.width !== frameWidth) canvas.width = frameWidth;
      if (canvas.height !== frameHeight) canvas.height = frameHeight;
      context.drawImage(video, x, y, width, height, 0, 0, frameWidth, frameHeight);
      const image = context.getImageData(0, 0, frameWidth, frameHeight);
      return window.jsQR(image.data, frameWidth, frameHeight, { inversionAttempts: 'attemptBoth' })?.data?.trim() || '';
    };

    const decodeFrame = async (session) => {
      let nativeToken = '';
      if (nativeDetector) {
        try {
          const codes = await nativeDetector.detect(video);
          if (session !== cameraSession) return '';
          const values = codes.map((code) => (code.rawValue || '').trim()).filter(Boolean);
          nativeToken = values.find((value) => tokenPattern.test(value)) || values[0] || '';
          if (tokenPattern.test(nativeToken)) return nativeToken;
        } catch {
          if (session !== cameraSession) return '';
          // Some phones expose the API but cannot run the native detector.
          nativeDetector = null;
        }
      }
      if (typeof window.jsQR !== 'function') {
        if (!nativeDetector) throw new Error('QR decoder unavailable');
        return nativeToken;
      }
      const width = video.videoWidth;
      const height = video.videoHeight;
      // Read the center at a larger scale before reducing the whole camera image.
      // This retains detail in small QR codes displayed on another screen.
      const side = Math.floor(Math.min(width, height) * 0.8);
      const centerToken = decodeRegion(Math.floor((width - side) / 2), Math.floor((height - side) / 2), side, side);
      if (tokenPattern.test(centerToken)) return centerToken;
      const fullToken = decodeRegion(0, 0, width, height);
      return tokenPattern.test(fullToken) ? fullToken : (centerToken || nativeToken || fullToken);
    };

    const scanFrame = async (session) => {
      if (session !== cameraSession || !stream) return;
      try {
        const frameTime = performance.now();
        if (busy || frameTime < resumeAt || frameTime - lastFrameAt < 220 || video.readyState < HTMLMediaElement.HAVE_CURRENT_DATA || !video.videoWidth || !video.videoHeight) return;
        lastFrameAt = frameTime;
        const token = await decodeFrame(session);
        if (session !== cameraSession || !stream) return;
        frameErrors = 0;
        const now = Date.now();
        if (!token) {
          if (cameraNote && now - lastCodeAt > 8000) {
            cameraNote.textContent = 'No QR read yet. Enlarge the code on the other screen, reduce glare, and move the phone slowly until the squares look sharp.';
          }
          return;
        }
        lastCodeAt = now;
        if (cameraNote) cameraNote.textContent = aimingNote;
        if (token === lastDecoded && now - lastDecodedAt < 4500) return;
        lastDecoded = token;
        lastDecodedAt = now;
        if (!tokenPattern.test(token)) {
          setResult(root, 'QR code detected', 'This is not a learner attendance QR. Open the learner card generated by this school system.', 'error');
          return;
        }
        busy = true;
        setProcessing(true);
        const isGateScan = root.dataset.qrMode === 'gate';
        setResult(root, isGateScan ? 'QR detected — checking learner photo' : 'QR detected — saving attendance', isGateScan ? 'Loading the learner’s account photo for identity verification.' : 'Keep this page open while the attendance is recorded.');
        submitRequest(root, form, isGateScan ? { mode: 'gate_preview', credential: token } : { credential: token })
          .then((result) => {
            if (isGateScan && result.preview) showIdentityReview(result, token);
            else { showScan(root, result); showCheckinDialog(result); }
          })
          .catch((error) => setResult(root, 'Scan not recorded', error.message, 'error'))
          .finally(() => { busy = false; resumeAt = performance.now() + 1000; setProcessing(false); });
      } catch {
        frameErrors += 1;
        if (frameErrors === 3) {
          setResult(root, 'Camera frames could not be read', 'Stop and restart the camera. If this continues, reload the page or use manual check-in.', 'error');
        }
      } finally {
        // A bad frame must not silently end scanning. Old sessions cannot restart it.
        if (session === cameraSession && stream) frame = requestAnimationFrame(() => scanFrame(session));
      }
    };

    start?.addEventListener('click', async () => {
      if (start.disabled || busy) return;
      if (!navigator.mediaDevices?.getUserMedia) {
        setResult(root, 'Camera not available', 'Use a modern browser on HTTPS or localhost, or use manual check-in.', 'error');
        return;
      }
      const session = ++cameraSession;
      start.disabled = true;
      if (stop) stop.disabled = false;
      try {
        if (!video || !context || !form) throw new Error('The scanner could not load. Reload this page and try again.');
        const openedStream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } } });
        if (session !== cameraSession) {
          openedStream.getTracks().forEach((track) => track.stop());
          return;
        }
        stream = openedStream;
        video.srcObject = stream;
        video.muted = true;
        await video.play();
        if (session !== cameraSession) return;
        const track = stream.getVideoTracks()[0];
        try {
          if (track?.getCapabilities?.().focusMode?.includes('continuous')) {
            await track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] });
          }
        } catch {
          // Autofocus is optional; retain the camera's defaults if unsupported.
        }
        if (session !== cameraSession) return;
        const detector = await createNativeDetector();
        if (session !== cameraSession) return;
        nativeDetector = detector;
        if (!nativeDetector && typeof window.jsQR !== 'function') throw new Error('The local QR scanner could not be loaded. Reload this page and try again.');
        if (placeholder) placeholder.hidden = true;
        if (scanHud) scanHud.hidden = false;
        root.classList.add('is-camera-on');
        if (cameraNote) cameraNote.textContent = aimingNote;
        lastCodeAt = Date.now();
        lastFrameAt = 0;
        frameErrors = 0;
        setResult(root, 'Camera ready — looking for a QR', 'Show one learner attendance card at a time.');
        scanFrame(session);
      } catch (error) {
        if (session !== cameraSession) return;
        stopCamera();
        setResult(root, 'Camera could not start', error.message || 'Allow camera access in your browser settings and try again.', 'error');
      }
    });
    stop?.addEventListener('click', stopCamera);
    document.addEventListener('visibilitychange', () => { if (document.hidden) stopCamera(); });
    window.addEventListener('pagehide', stopCamera, { once: true });

    const manualForm = root.querySelector('[data-qr-manual-form]');
    manualForm?.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (busy) return;
      busy = true;
      stopCamera();
      if (start) start.disabled = true;
      const button = manualForm.querySelector('button[type="submit"]');
      if (button) button.disabled = true;
      try {
        const result = await submitRequest(root, manualForm);
        showScan(root, result);
        showCheckinDialog(result);
        manualForm.reset();
      } catch (error) {
        setResult(root, 'Arrival not recorded', error.message, 'error');
      } finally {
        busy = false;
        if (button) button.disabled = false;
        if (start) start.disabled = false;
      }
    });

    if (resultStorageKey) {
      try {
        const saved = JSON.parse(sessionStorage.getItem(resultStorageKey) || 'null');
        const result = saved?.result;
        const valid = saved?.scope === resultScope && typeof result?.duplicate === 'boolean'
          && typeof result.scanned_at === 'string'
          && ['name', 'gender', 'grade', 'section'].every((key) => typeof result.learner?.[key] === 'string');
        if (valid) showCheckinDialog(result);
        else clearSavedResult();
      } catch {
        clearSavedResult();
      }
    }
  });

  document.querySelectorAll('[data-qr-card-token]').forEach((card) => {
    const token = card.dataset.qrCardToken || '';
    const canvas = card.querySelector('canvas');
    if (!canvas || !tokenPattern.test(token)) return;
    if (window.QRCode?.toCanvas) {
      window.QRCode.toCanvas(canvas, token, { scale: 8, margin: 4, errorCorrectionLevel: 'M', color: { dark: '#000000', light: '#ffffff' } }, (error) => {
        if (error) { card.dataset.qrError = '1'; return; }
        // Keep a sharp backing image while the existing card CSS controls its size.
        canvas.style.removeProperty('width');
        canvas.style.removeProperty('height');
        canvas.style.imageRendering = 'pixelated';
      });
    } else {
      card.dataset.qrError = '1';
    }
  });
  const qrCardsDialog = document.querySelector('[data-qr-cards-dialog]');
  if (qrCardsDialog) {
    qrCardsDialog.querySelector('[data-qr-cards-close]')?.addEventListener('click', () => qrCardsDialog.close('close'));
    qrCardsDialog.addEventListener('click', (event) => {
      if (event.target === qrCardsDialog) qrCardsDialog.close('backdrop');
    });
    if (typeof qrCardsDialog.showModal === 'function') qrCardsDialog.showModal();
  }
  document.querySelectorAll('[data-qr-print]').forEach((button) => button.addEventListener('click', () => window.print()));
  const reissueDialog = document.querySelector('[data-qr-reissue-dialog]');
  const reissueCancel = reissueDialog?.querySelector('[data-qr-reissue-cancel]');
  const reissueConfirm = reissueDialog?.querySelector('[data-qr-reissue-confirm]');
  let pendingReissueForm = null;
  let pendingReissueSubmitter = null;

  const clearPendingReissue = () => {
    pendingReissueForm = null;
    pendingReissueSubmitter = null;
  };

  document.querySelectorAll('[data-qr-reissue-form]').forEach((form) => form.addEventListener('submit', (event) => {
    if (form.dataset.qrReissueConfirmed === 'true') {
      delete form.dataset.qrReissueConfirmed;
      return;
    }

    event.preventDefault();
    if (!reissueDialog || typeof reissueDialog.showModal !== 'function') {
      if (!window.confirm('Reissuing this learner card revokes the current QR immediately. Continue?')) return;
      form.dataset.qrReissueConfirmed = 'true';
      if (typeof form.requestSubmit === 'function') {
        if (event.submitter) form.requestSubmit(event.submitter);
        else form.requestSubmit();
      } else {
        form.submit();
      }
      return;
    }

    pendingReissueForm = form;
    pendingReissueSubmitter = event.submitter || null;
    reissueDialog.showModal();
    reissueCancel?.focus();
  }));

  reissueCancel?.addEventListener('click', () => {
    clearPendingReissue();
    reissueDialog.close('cancel');
  });

  reissueConfirm?.addEventListener('click', () => {
    if (!pendingReissueForm) return;
    const form = pendingReissueForm;
    const submitter = pendingReissueSubmitter;
    clearPendingReissue();
    reissueDialog.close('confirm');
    form.dataset.qrReissueConfirmed = 'true';
    if (typeof form.requestSubmit === 'function') {
      if (submitter) form.requestSubmit(submitter);
      else form.requestSubmit();
    } else {
      form.submit();
    }
  });

  reissueDialog?.addEventListener('cancel', clearPendingReissue);
  reissueDialog?.addEventListener('click', (event) => {
    if (event.target === reissueDialog) {
      clearPendingReissue();
      reissueDialog.close('cancel');
    }
  });
})();
