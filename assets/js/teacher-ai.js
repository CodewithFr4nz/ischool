(() => {
  const apiRoot = document.querySelector('[data-ai-settings], [data-ai-context]');
  const fallbackRoot = document.querySelector('[data-ai-endpoint]');
  const endpointFor = (element) => {
    const host = element?.closest('[data-ai-endpoint]') || apiRoot || fallbackRoot;
    return host ? { endpoint: host.dataset.aiEndpoint, csrf: host.dataset.aiCsrf || '', tab: host.dataset.aiCsrfTab || '' } : null;
  };
  const request = async (host, payload = null, signal = null) => {
    const details = endpointFor(host);
    if (!details?.endpoint) throw new Error('AI Connections are not configured on this page.');
    const options = { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } };
    if (signal) options.signal = signal;
    let url = details.endpoint;
    if (payload) {
      options.method = 'POST';
      options.headers = { ...options.headers, 'Content-Type': 'application/json', 'X-CSRF-Token': details.csrf, 'X-CSRF-Tab': details.tab };
      options.body = JSON.stringify(payload);
    }
    const response = await fetch(url, options);
    const result = await response.json().catch(() => ({}));
    if (!response.ok || !result.ok) throw new Error(result.error || 'The AI connection request could not be completed.');
    return result;
  };
  let catalogPromise = null;
  let catalog = null;
  let cancellationAvailable = false;
  const loadCatalog = async (host, refresh = false) => {
    if (refresh || !catalogPromise) {
      catalogPromise = request(host).then((value) => { catalog = value; cancellationAvailable = Boolean(value.cancellationAvailable); return value; }).catch((error) => { catalogPromise = null; throw error; });
    }
    return catalogPromise;
  };
  const connectedProviders = () => (catalog?.providers || []).filter((provider) => provider.connected && provider.models?.length);
  const selected = (picker) => ({
    provider: picker?.querySelector('[data-ai-picker-provider]')?.value || catalog?.default?.provider || '',
    model: picker?.querySelector('[data-ai-picker-model]')?.value || catalog?.default?.model || '',
  });

  const fillModelSelect = (providerSelect, modelSelect, preferredProvider = '', preferredModel = '') => {
    const available = connectedProviders();
    providerSelect.replaceChildren();
    if (!available.length) {
      providerSelect.add(new Option('No connected models', ''));
      providerSelect.disabled = true;
      modelSelect.replaceChildren(new Option('Connect a provider first', ''));
      modelSelect.disabled = true;
      return;
    }
    available.forEach((provider) => providerSelect.add(new Option(provider.label, provider.id)));
    const providerId = available.some((provider) => provider.id === preferredProvider) ? preferredProvider : (catalog?.default?.provider && available.some((provider) => provider.id === catalog.default.provider) ? catalog.default.provider : available[0].id);
    providerSelect.value = providerId;
    providerSelect.disabled = false;
    const provider = available.find((item) => item.id === providerId);
    modelSelect.replaceChildren(...provider.models.map((model) => new Option(model.name === model.id ? model.id : `${model.name} · ${model.id}`, model.id)));
    const modelId = provider.models.some((model) => model.id === preferredModel) ? preferredModel : (provider.id === catalog?.default?.provider && provider.models.some((model) => model.id === catalog?.default?.model) ? catalog.default.model : provider.models[0].id);
    modelSelect.value = modelId;
    modelSelect.disabled = false;
  };

  const initializeSettings = async (root) => {
    const providerSelect = root.querySelector('[data-ai-default-provider]');
    const modelSelect = root.querySelector('[data-ai-default-model]');
    const status = root.querySelector('[data-ai-default-status]');
    const refreshSettings = async () => {
      catalog = await loadCatalog(root, true);
      fillModelSelect(providerSelect, modelSelect, catalog.default?.provider || '', catalog.default?.model || '');
      root.querySelectorAll('[data-ai-provider]').forEach((card) => {
        const provider = catalog.providers.find((item) => item.id === card.dataset.aiProvider);
        const state = card.querySelector('[data-ai-provider-state]');
        const keyInput = card.querySelector('[data-ai-key]');
        const refreshButton = card.querySelector('[data-ai-refresh-models]');
        const removeButton = card.querySelector('[data-ai-remove-key]');
        const modelSummary = card.querySelector('[data-ai-model-summary]');
        if (!provider) return;
        state.textContent = provider.connected ? 'Connected' : 'Not connected';
        state.dataset.connected = provider.connected ? 'true' : 'false';
        if (keyInput) keyInput.placeholder = provider.connected ? `${provider.maskedKey} · leave blank to keep current key` : 'Paste your API key';
        if (refreshButton) refreshButton.disabled = !provider.connected;
        if (removeButton) removeButton.hidden = !provider.connected;
        if (modelSummary) {
          modelSummary.hidden = !provider.connected;
          card.querySelector('[data-ai-model-count]').textContent = provider.models.length ? `${provider.models.length} models` : 'No model list yet';
          card.querySelector('[data-ai-model-checked]').textContent = provider.modelsCheckedAt ? `Last checked ${new Date(provider.modelsCheckedAt.replace(' ', 'T')).toLocaleString()}` : 'Test the connection to check available models.';
        }
        const providerStatus = card.querySelector('[data-ai-provider-status]');
        if (providerStatus && !providerStatus.dataset.touched) providerStatus.textContent = provider.connected ? `${provider.maskedKey} is saved. Test the connection to load the available models.` : 'Your key is encrypted on the server and is never shown again after saving.';
      });
      status.textContent = connectedProviders().length ? 'Choose the default. The selection is saved to your teacher account.' : 'Connect a provider and test it to load models.';
    };

    try { await refreshSettings(); }
    catch (error) { status.textContent = error.message; status.dataset.state = 'error'; return; }

    providerSelect.addEventListener('change', () => fillModelSelect(providerSelect, modelSelect, providerSelect.value, ''));
    const saveDefault = async () => {
      if (!providerSelect.value || !modelSelect.value) return;
      status.textContent = 'Saving your default model…';
      status.dataset.state = '';
      try {
        await request(root, { action: 'set_default', provider: providerSelect.value, model: modelSelect.value });
        catalog.default = { provider: providerSelect.value, model: modelSelect.value };
        document.querySelectorAll('[data-ai-model-picker]').forEach((picker) => fillModelSelect(picker.querySelector('[data-ai-picker-provider]'), picker.querySelector('[data-ai-picker-model]'), catalog.default.provider, catalog.default.model));
        status.textContent = 'Default provider and model saved.';
        status.dataset.state = 'ready';
      } catch (error) { status.textContent = error.message; status.dataset.state = 'error'; }
    };
    providerSelect.addEventListener('change', saveDefault);
    modelSelect.addEventListener('change', saveDefault);

    root.querySelectorAll('[data-ai-provider]').forEach((card) => {
      const provider = card.dataset.aiProvider;
      const keyInput = card.querySelector('[data-ai-key]');
      const providerStatus = card.querySelector('[data-ai-provider-status]');
      const saveButton = card.querySelector('[data-ai-save-key]');
      const testButton = card.querySelector('[data-ai-refresh-models]');
      const removeButton = card.querySelector('[data-ai-remove-key]');
      const setMessage = (message, state = '') => { providerStatus.textContent = message; providerStatus.dataset.state = state; providerStatus.dataset.touched = 'true'; };
      saveButton?.addEventListener('click', async () => {
        const apiKey = keyInput.value.trim();
        if (!apiKey) { setMessage('Paste the provider API key first.', 'error'); keyInput.focus(); return; }
        saveButton.disabled = true; setMessage('Encrypting and saving the API key…');
        try {
          const result = await request(root, { action: 'save_key', provider, apiKey });
          keyInput.value = '';
          setMessage(result.message, 'ready');
          catalogPromise = null;
          await refreshSettings();
          setMessage(result.message, 'ready');
        } catch (error) { setMessage(error.message, 'error'); }
        finally { saveButton.disabled = false; }
      });
      testButton?.addEventListener('click', async () => {
        testButton.disabled = true; setMessage('Checking the key and loading available models…');
        try {
          const result = await request(root, { action: 'refresh_models', provider });
          catalogPromise = null;
          await refreshSettings();
          fillModelSelect(providerSelect, modelSelect, catalog.default?.provider || provider, catalog.default?.model || result.models?.[0]?.id || '');
          setMessage(result.message, 'ready');
        } catch (error) { setMessage(error.message, 'error'); }
        finally { testButton.disabled = false; }
      });
      removeButton?.addEventListener('click', async () => {
        if (!window.confirm('Disconnect this provider? Its saved API key and cached model list will be removed.')) return;
        removeButton.disabled = true; setMessage('Disconnecting provider…');
        try {
          const result = await request(root, { action: 'remove_key', provider });
          catalogPromise = null;
          await refreshSettings();
          setMessage(result.message, 'ready');
        } catch (error) { setMessage(error.message, 'error'); }
        finally { removeButton.disabled = false; }
      });
    });
  };

  const initializePicker = async (picker) => {
    const providerSelect = picker.querySelector('[data-ai-picker-provider]');
    const modelSelect = picker.querySelector('[data-ai-picker-model]');
    const status = picker.querySelector('[data-ai-picker-status]');
    if (!providerSelect || !modelSelect) return;
    try {
      catalog = catalog || await loadCatalog(picker);
      fillModelSelect(providerSelect, modelSelect, catalog.default?.provider || '', catalog.default?.model || '');
      status.textContent = connectedProviders().length ? 'Your account default is preselected. You can change the provider or model for this task.' : 'Connect and test a provider in AI Connections to load models.';
      status.dataset.state = connectedProviders().length ? 'ready' : 'error';
    } catch (error) {
      providerSelect.replaceChildren(new Option('AI connections unavailable', ''));
      modelSelect.replaceChildren(new Option('Check AI Connections settings', ''));
      providerSelect.disabled = true; modelSelect.disabled = true;
      status.textContent = error.message; status.dataset.state = 'error';
    }
    const showTaskChoice = () => {
      const choice = selected(picker);
      const provider = catalog?.providers?.find((item) => item.id === choice.provider);
      if (!provider || !choice.model) return;
      status.textContent = `This task will use ${provider.label} · ${choice.model}. Change the account default in AI Connections.`;
      status.dataset.state = 'ready';
    };
    providerSelect.addEventListener('change', () => { fillModelSelect(providerSelect, modelSelect, providerSelect.value, ''); showTaskChoice(); });
    modelSelect.addEventListener('change', showTaskChoice);
  };

  const generateJson = async (host, prompt, schema, options = {}) => {
    const picker = host.matches?.('[data-ai-model-picker]') ? host : host.querySelector?.('[data-ai-model-picker]') || document.querySelector('[data-ai-model-picker]');
    if (!picker) throw new Error('Choose a provider and model before generating.');
    const choice = selected(picker);
    if (!choice.provider || !choice.model) throw new Error('Connect and test an AI provider in AI Connections, then choose an available model.');
    const result = await request(host, { action: 'generate', provider: choice.provider, model: choice.model, prompt, schema, documents: options.documents || [], useUrlContext: Boolean(options.useUrlContext), requestId: cancellationAvailable ? (options.requestId || '') : '' }, options.signal || null);
    try { return JSON.parse(result.text); }
    catch { throw new Error(`${choice.provider === 'claude' ? 'Claude' : choice.provider === 'openai' ? 'OpenAI' : 'Gemini'} returned a response that could not be read as structured JSON. Try again or choose another model.`); }
  };

  window.iSchoolAI = { generateJson, cancelGeneration: (host, requestId) => request(host, { action: 'cancel_generate', requestId }), supportsCancellation: () => cancellationAvailable, getChoice: (host) => selected(host?.querySelector?.('[data-ai-model-picker]') || document.querySelector('[data-ai-model-picker]')), reload: async (host) => { catalogPromise = null; catalog = null; cancellationAvailable = false; return loadCatalog(host, true); } };

  if (apiRoot?.matches('[data-ai-settings]')) initializeSettings(apiRoot);
  document.querySelectorAll('[data-ai-model-picker]').forEach(picker => {
    const options = picker.closest('[data-optional-ai]');
    if (!options || options.open) { initializePicker(picker); return; }
    function onToggle() {
      if (!options.open) return;
      options.removeEventListener('toggle', onToggle);
      initializePicker(picker);
    }
    options.addEventListener('toggle', onToggle);
  });
})();
