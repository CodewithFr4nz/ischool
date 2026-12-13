(() => {
  const endpoint = document.querySelector('meta[name="ischool-learner-activity-endpoint"]')?.content;
  const token = document.querySelector('meta[name="ischool-csrf-token"]')?.content;
  const tab = document.querySelector('meta[name="ischool-tab-id"]')?.content;
  const resources = [...document.querySelectorAll('[data-learner-resource-open]')];
  if (!endpoint || !token || !tab || !resources.length) return;

  let sent = false;
  const recordResourceOpen = () => {
    if (sent) return;
    sent = true;
    const payload = new URLSearchParams({ _csrf: token, _tab: tab, activity: 'resource_open' });
    fetch(endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      keepalive: true,
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
      body: payload,
    }).catch(() => {});
  };

  document.addEventListener('click', (event) => {
    if (event.target instanceof Element && event.target.closest('a[data-learner-resource-open]')) recordResourceOpen();
  }, true);

  resources.forEach((resource) => {
    if (resource instanceof HTMLVideoElement) {
      resource.addEventListener('play', recordResourceOpen, { once: true });
      return;
    }
    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver((entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          observer.disconnect();
          recordResourceOpen();
        }
      }, { threshold: 0.2 });
      observer.observe(resource);
    } else {
      resource.addEventListener('load', recordResourceOpen, { once: true });
    }
  });
})();
