(() => {
  const editors = document.querySelectorAll('[data-teacher-work-resource-editor]');
  if (!editors.length) return;

  const formatBytes = (bytes) => {
    if (bytes >= 1073741824) return `${(bytes / 1073741824).toFixed(2)} GB`;
    return `${(bytes / 1048576).toFixed(1)} MB`;
  };

  editors.forEach((editor) => {
    const form = editor.closest('form');
    if (!form) return;

    const apiUrl = editor.dataset.uploadApi;
    const workType = editor.dataset.workType;
    const workId = Number(editor.dataset.workId || 0);
    const maxBytes = Number(editor.dataset.maxBytes || 0);
    const tokenInput = editor.querySelector('[data-video-upload-token]');
    const fileInput = editor.querySelector('[data-video-file]');
    const titleInput = editor.querySelector('[data-video-title]');
    const uploadButton = editor.querySelector('[data-video-upload-button]');
    const progress = editor.querySelector('[data-video-progress]');
    const status = editor.querySelector('[data-video-status]');
    let uploading = false;
    let resubmitAfterUpload = false;

    const csrfHeaders = () => ({
      'X-CSRF-Tab': form.querySelector('[name="_tab"]')?.value || '',
      'X-CSRF-Token': form.querySelector('[name="_csrf"]')?.value || '',
    });

    const api = async (payload) => {
      const response = await fetch(apiUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { ...csrfHeaders(), 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload),
      });
      const result = await response.json().catch(() => ({}));
      if (!response.ok || !result.ok) {
        const error = new Error(result.message || `Upload request failed (${response.status}).`);
        error.status = response.status;
        throw error;
      }
      return result;
    };

    const setStatus = (message, isError = false) => {
      if (!status) return;
      status.textContent = message;
      status.classList.toggle('is-error', isError);
    };

    const setProgress = (done, total) => {
      if (!progress) return;
      progress.hidden = false;
      progress.value = total ? Math.min(100, Math.round((done / total) * 100)) : 0;
    };

    const abortReadyUpload = async () => {
      const oldToken = tokenInput?.value || '';
      if (!oldToken) return;
      tokenInput.value = '';
      try { await api({ action: 'abort', upload_token: oldToken }); } catch (_) { /* Expired sessions are removed by server cleanup. */ }
    };

    const uploadFile = async () => {
      const file = fileInput?.files?.[0];
      if (!file) {
        if (tokenInput?.value) {
          setStatus('Uploaded video is ready to attach. Save the work item to finish.');
          return true;
        }
        setStatus('Choose an MP4 or WebM file first.', true);
        return false;
      }
      if (!/\.(mp4|webm)$/i.test(file.name)) throw new Error('Choose an MP4 or WebM video file.');
      if (file.size > maxBytes) throw new Error(`This file is larger than the ${formatBytes(maxBytes)} upload limit.`);
      if (file.size < 1024) throw new Error('Choose a video file larger than 1 KB.');
      const title = titleInput?.value.trim() || file.name.replace(/\.(mp4|webm)$/i, '');
      if (!title || title.length > 160) throw new Error('Enter a video title of 160 characters or fewer.');

      const started = await api({ action: 'start', work_type: workType, work_id: workId, filename: file.name, file_size: file.size, title });
      const uploadToken = started.upload_token;
      const chunkSize = Number(started.chunk_size);
      const partCount = Math.ceil(file.size / chunkSize);
      const parts = [];
      let uploaded = 0;
      setProgress(0, file.size);
      setStatus(`Uploading ${file.name} · 0%`);

      try {
        for (let partNumber = 1; partNumber <= partCount; partNumber += 1) {
          const start = (partNumber - 1) * chunkSize;
          const end = Math.min(file.size, start + chunkSize);
          const chunk = file.slice(start, end);
          let uploadedPart = null;
          for (let attempt = 0; attempt < 3; attempt += 1) {
            try {
              if (started.storage_driver === 's3') {
                const signed = await api({ action: 'part', upload_token: uploadToken, part_number: partNumber });
                const response = await fetch(signed.url, { method: 'PUT', headers: { 'Content-Type': file.type || 'application/octet-stream' }, body: chunk });
                if (!response.ok) {
                  const error = new Error(`Video part ${partNumber} failed (${response.status}).`);
                  error.status = response.status;
                  throw error;
                }
                const etag = response.headers.get('ETag');
                if (!etag) throw new Error('Object storage did not return the uploaded part tag. Check bucket CORS exposes the ETag header.');
                uploadedPart = { part_number: partNumber, etag };
              } else {
                const response = await fetch(apiUrl, {
                  method: 'PUT',
                  credentials: 'same-origin',
                  headers: { ...csrfHeaders(), 'X-Upload-Token': uploadToken, 'X-Upload-Part': String(partNumber), 'Content-Type': 'application/octet-stream' },
                  body: chunk,
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !result.ok) {
                  const error = new Error(result.message || `Video part ${partNumber} failed (${response.status}).`);
                  error.status = response.status;
                  throw error;
                }
              }
              break;
            } catch (error) {
              const retryable = !error.status || error.status === 408 || error.status === 429 || error.status >= 500;
              if (!retryable || attempt === 2) throw error;
              setStatus(`Connection interrupted on part ${partNumber}; retrying (${attempt + 1}/2)…`);
              await new Promise((resolve) => window.setTimeout(resolve, 500 * (2 ** attempt)));
            }
          }
          if (uploadedPart) parts.push(uploadedPart);
          uploaded = end;
          setProgress(uploaded, file.size);
          setStatus(`Uploading ${file.name} · ${Math.round((uploaded / file.size) * 100)}%`);
        }

        await api({ action: 'complete', upload_token: uploadToken, parts });
        tokenInput.value = uploadToken;
        fileInput.value = '';
        setProgress(file.size, file.size);
        setStatus(`${file.name} uploaded (${formatBytes(file.size)}). Save the work item to attach it.`);
        return true;
      } catch (error) {
        try { await api({ action: 'abort', upload_token: uploadToken }); } catch (_) { /* The expiry cleanup will remove interrupted data. */ }
        throw error;
      }
    };

    uploadButton?.addEventListener('click', async () => {
      if (uploading) return;
      uploading = true;
      uploadButton.disabled = true;
      try { await uploadFile(); }
      catch (error) { setStatus(error.message || 'The video upload failed. Try again.', true); }
      finally { uploading = false; uploadButton.disabled = false; }
    });

    fileInput?.addEventListener('change', () => {
      if (!fileInput.files?.length || !tokenInput?.value) return;
      abortReadyUpload();
      if (progress) progress.hidden = true;
      setStatus('A new video is selected. Upload it before saving to replace the current video.');
    });

    form.addEventListener('submit', async (event) => {
      if (resubmitAfterUpload) {
        resubmitAfterUpload = false;
        return;
      }
      if (!fileInput?.files?.length) return;
      event.preventDefault();
      if (uploading) return;
      uploading = true;
      const submitter = event.submitter;
      if (submitter) submitter.disabled = true;
      if (uploadButton) uploadButton.disabled = true;
      try {
        const ready = await uploadFile();
        if (ready) {
          resubmitAfterUpload = true;
          if (typeof form.requestSubmit === 'function') form.requestSubmit(submitter || undefined);
          else form.submit();
        }
      } catch (error) {
        setStatus(error.message || 'The video upload failed. Try again.', true);
      } finally {
        uploading = false;
        if (submitter) submitter.disabled = false;
        if (uploadButton) uploadButton.disabled = false;
      }
    });

    const rows = editor.querySelector('[data-resource-links]');
    const template = editor.querySelector('[data-resource-link-template]');
    const addButton = editor.querySelector('[data-resource-add-link]');
    const renumberRows = () => {
      const linkRows = [...(rows?.querySelectorAll('[data-resource-link-row]') || [])];
      linkRows.forEach((row, index) => {
        const inputs = row.querySelectorAll('input');
        if (inputs[0]) inputs[0].name = `resources[${index}][title]`;
        if (inputs[1]) inputs[1].name = `resources[${index}][url]`;
      });
      if (addButton) addButton.disabled = linkRows.length >= 5;
    };
    addButton?.addEventListener('click', () => {
      if (!template?.content || !rows || rows.querySelectorAll('[data-resource-link-row]').length >= 5) return;
      rows.append(template.content.cloneNode(true));
      renumberRows();
    });
    rows?.addEventListener('click', (event) => {
      const remove = event.target.closest('[data-resource-remove-link]');
      if (!remove) return;
      const linkRows = [...rows.querySelectorAll('[data-resource-link-row]')];
      const row = remove.closest('[data-resource-link-row]');
      if (linkRows.length === 1) row.querySelectorAll('input').forEach((input) => { input.value = ''; });
      else row.remove();
      renumberRows();
    });
    renumberRows();
  });
})();
