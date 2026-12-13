document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-ilaw-word-draft-download]');
  if (!button) return;
  if (!window.ilawWordDocument?.downloadWordDocument) {
    window.alert('The Word download tool did not load. Refresh this page and try again.');
    return;
  }
  try {
    const binary = atob(button.dataset.plan || '');
    const bytes = Uint8Array.from(binary, (character) => character.charCodeAt(0));
    const plan = JSON.parse(new TextDecoder('utf-8').decode(bytes));
    if (plan.meta?.isBlankTemplate || !Array.isArray(plan.sessions) || !plan.sessions.length) {
      throw new Error('Word draft download is available for generated lesson plans.');
    }
    window.ilawWordDocument.downloadWordDocument(plan, true);
  } catch (error) {
    window.alert(error?.message || 'The Word draft could not be downloaded. Refresh this page and try again.');
  }
});
