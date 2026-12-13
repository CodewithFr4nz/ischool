(() => {
    const body = document.body;
    if (!body?.hasAttribute('data-staff-live-updates')) return;

    const announcementInbox = document.querySelector('[data-staff-announcement-inbox]');
    const teacherAnnouncementInbox = document.querySelector('[data-learner-announcement-inbox]');
    const messagesPage = document.querySelector('[data-staff-messages-page]');
    const currentUserId = Number(messagesPage?.dataset.currentUserId || 0);
    const tabId = document.querySelector('meta[name="ischool-tab-id"]')?.content || '';
    const csrfToken = document.querySelector('meta[name="ischool-csrf-token"]')?.content || '';
    let requestInProgress = false;
    let syncQueued = false;
    let eventSource = null;
    let fallbackTimer = null;

    const updateBadge = (selector, count, linkSelector, noun, badgeAttribute = '') => {
        const links = document.querySelectorAll(linkSelector);
        if (!links.length) return;
        const safeCount = Math.max(0, Number(count) || 0);
        for (const link of links) {
            let badge = link.querySelector(selector);
            if (safeCount === 0) {
                badge?.remove();
                link.setAttribute('aria-label', noun);
                continue;
            }
            if (!badge) {
                badge = document.createElement('span');
                badge.className = link.classList.contains('tool-nav-item') ? 'staff-sidebar-unread-count' : 'staff-announcement-unread-count';
                badge.setAttribute('aria-hidden', 'true');
                const attribute = badgeAttribute || (selector.includes('message') ? 'data-staff-message-unread-count' : 'data-staff-announcement-unread-count');
                badge.setAttribute(attribute, '');
                link.append(badge);
            }
            badge.textContent = safeCount > 99 ? '99+' : String(safeCount);
            link.setAttribute('aria-label', `${safeCount} unread ${noun.toLowerCase()}`);
        }
    };

    const makeAnnouncementItem = (announcement) => {
        const link = document.createElement('a');
        const isUnread = !announcement.readAt;
        link.className = `staff-announcement-list-item${isUnread ? ' is-unread' : ''}`;
        link.dataset.announcementId = String(announcement.id);
        link.href = `staff_announcements.php?announcement_id=${encodeURIComponent(announcement.id)}&tab=${encodeURIComponent(tabId)}#announcement-detail`;

        const icon = document.createElement('span');
        icon.className = 'staff-announcement-list-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>';
        const copy = document.createElement('span');
        copy.className = 'staff-announcement-list-copy';
        const title = document.createElement('b');
        title.textContent = announcement.title;
        const date = document.createElement('small');
        date.textContent = announcement.publishedAtLabel;
        const preview = document.createElement('span');
        preview.textContent = announcement.bodyPreview;
        copy.append(title, date, preview);
        link.append(icon, copy);
        if (isUnread) {
            const unread = document.createElement('i');
            unread.className = 'staff-announcement-unread-dot';
            unread.setAttribute('aria-label', 'Unread');
            link.append(unread);
        }
        return link;
    };

    const addAnnouncements = (items) => {
        if (!announcementInbox || !items?.length) return;
        const panel = announcementInbox.querySelector('.staff-announcement-inbox');
        if (!panel) return;
        panel.querySelector('.staff-announcement-empty')?.remove();
        let list = panel.querySelector('.staff-announcement-list');
        if (!list) {
            list = document.createElement('div');
            list.className = 'staff-announcement-list';
            panel.append(list);
        }
        const knownIds = new Set(Array.from(list.querySelectorAll('[data-announcement-id]'), (item) => item.dataset.announcementId));
        for (const item of items) {
            if (knownIds.has(String(item.id))) continue;
            list.prepend(makeAnnouncementItem(item));
            knownIds.add(String(item.id));
        }
        const count = panel.querySelector('.staff-announcement-count');
        const countValue = panel.querySelectorAll('[data-announcement-id]').length;
        if (count) count.textContent = String(countValue);
    };

    const makeTeacherAnnouncementItem = (announcement) => {
        const link = document.createElement('a');
        const isUnread = !announcement.readAt;
        link.dataset.teacherAnnouncementId = String(announcement.id);
        link.className = `learner-announcement-list-item${isUnread ? ' is-unread' : ''}`;
        link.href = `learner_announcements.php?announcement_id=${encodeURIComponent(announcement.id)}&tab=${encodeURIComponent(tabId)}#announcement-detail`;
        const icon = document.createElement('span');
        icon.className = 'learner-announcement-icon';
        icon.setAttribute('aria-hidden', 'true');
        icon.innerHTML = '<svg viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>';
        const copy = document.createElement('span');
        copy.className = 'learner-announcement-copy';
        const title = document.createElement('b');
        title.textContent = announcement.title;
        const meta = document.createElement('small');
        meta.textContent = `${announcement.teacherName} · ${announcement.publishedAtLabel}`;
        const preview = document.createElement('span');
        preview.textContent = announcement.bodyPreview;
        copy.append(title, meta, preview);
        link.append(icon, copy);
        if (isUnread) {
            const unread = document.createElement('i');
            unread.className = 'learner-announcement-unread-dot';
            unread.setAttribute('aria-label', 'Unread');
            link.append(unread);
        }
        return link;
    };

    const addTeacherAnnouncements = (items) => {
        if (!teacherAnnouncementInbox || !items?.length) return;
        const panel = teacherAnnouncementInbox.querySelector('.learner-announcement-inbox');
        if (!panel) return;
        panel.querySelector('.learner-announcement-empty')?.remove();
        let list = panel.querySelector('.learner-announcement-list');
        if (!list) {
            list = document.createElement('div');
            list.className = 'learner-announcement-list';
            panel.append(list);
        }
        const knownIds = new Set(Array.from(list.querySelectorAll('[data-teacher-announcement-id]'), (item) => item.dataset.teacherAnnouncementId));
        for (const item of items) {
            if (knownIds.has(String(item.id))) continue;
            list.prepend(makeTeacherAnnouncementItem(item));
            knownIds.add(String(item.id));
        }
        const count = panel.querySelector('.panel-count');
        if (count) count.textContent = String(list.querySelectorAll('[data-teacher-announcement-id]').length);
    };

    const initials = (value) => String(value || '').trim().split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]).join('').toUpperCase() || '•';
    const makeThreadLink = (thread, selectedId) => {
        const link = document.createElement('a');
        link.dataset.staffThreadId = String(thread.id);
        link.className = `staff-thread-link${Number(thread.id) === selectedId ? ' is-selected' : ''}`;
        link.href = `staff_messages.php?thread_id=${encodeURIComponent(thread.id)}&tab=${encodeURIComponent(tabId)}#conversation`;
        const avatar = document.createElement('span');
        avatar.className = 'staff-thread-avatar';
        avatar.setAttribute('aria-hidden', 'true');
        avatar.textContent = thread.contactInitials || initials(thread.contactName);
        const copy = document.createElement('span');
        copy.className = 'staff-thread-copy';
        const name = document.createElement('b');
        name.textContent = thread.contactName;
        const role = document.createElement('small');
        role.textContent = thread.contactRoleLabel;
        const latest = document.createElement('span');
        latest.textContent = thread.latestMessage || '';
        copy.append(name, role, latest);
        link.append(avatar, copy);
        if (Number(thread.unreadCount) > 0) {
            const unread = document.createElement('span');
            unread.className = 'staff-thread-unread';
            unread.textContent = String(thread.unreadCount);
            unread.setAttribute('aria-label', `${thread.unreadCount} unread messages`);
            link.append(unread);
        }
        return link;
    };

    const updateThreads = (threads) => {
        if (!messagesPage || !threads) return;
        const panel = messagesPage.querySelector('.staff-message-directory');
        if (!panel) return;
        const existingList = panel.querySelector('[data-staff-thread-list]');
        if (!threads.length && !existingList) return;
        panel.querySelector('[data-staff-thread-empty]')?.remove();
        let list = existingList;
        if (!list) {
            list = document.createElement('div');
            list.className = 'staff-thread-list';
            list.dataset.staffThreadList = '';
            panel.append(list);
        }
        const selectedId = Number(messagesPage.dataset.currentThreadId || 0);
        list.replaceChildren(...threads.map((thread) => makeThreadLink(thread, selectedId)));
        const count = panel.querySelector('.staff-message-count');
        if (count) count.textContent = String(threads.length);
    };

    const addMessages = (items) => {
        if (!messagesPage || !items?.length) return;
        const stream = messagesPage.querySelector('[data-staff-message-stream]');
        if (!stream) return;
        const wasNearBottom = stream.scrollHeight - stream.scrollTop - stream.clientHeight < 80;
        const knownIds = new Set(Array.from(stream.querySelectorAll('[data-message-id]'), (item) => item.dataset.messageId));
        for (const message of items) {
            if (knownIds.has(String(message.id))) continue;
            const article = document.createElement('article');
            article.dataset.messageId = String(message.id);
            const own = Number(message.senderUserId) === currentUserId;
            article.className = `staff-message-bubble${own ? ' is-own' : ''}`;
            const meta = document.createElement('div');
            const sender = document.createElement('b');
            sender.textContent = own ? 'You' : message.senderName;
            const time = document.createElement('small');
            time.textContent = message.createdAtLabel;
            meta.append(sender, time);
            const text = document.createElement('p');
            text.textContent = message.body;
            article.append(meta, text);
            stream.append(article);
            knownIds.add(String(message.id));
            messagesPage.dataset.afterMessageId = String(message.id);
        }
        if (wasNearBottom) stream.scrollTop = stream.scrollHeight;
    };

    const syncNow = async () => {
        if (document.hidden) return;
        if (requestInProgress) {
            syncQueued = true;
            return;
        }
        requestInProgress = true;
        try {
            const params = new URLSearchParams();
            if (tabId) params.set('tab', tabId);
            params.set('_tab', tabId);
            params.set('_csrf', csrfToken);
            if (announcementInbox) {
                params.set('include_announcements', '1');
                const ids = Array.from(announcementInbox.querySelectorAll('[data-announcement-id]'), (item) => Number(item.dataset.announcementId) || 0);
                params.set('after_announcement_id', String(Math.max(0, ...ids)));
            }
            if (teacherAnnouncementInbox) {
                params.set('include_teacher_announcements', '1');
                const ids = Array.from(teacherAnnouncementInbox.querySelectorAll('[data-teacher-announcement-id]'), (item) => Number(item.dataset.teacherAnnouncementId) || 0);
                params.set('after_teacher_announcement_id', String(Math.max(0, ...ids)));
            }
            if (messagesPage) {
                params.set('include_threads', '1');
                params.set('thread_id', messagesPage.dataset.currentThreadId || '0');
                params.set('after_message_id', messagesPage.dataset.afterMessageId || '0');
            }
            const response = await fetch('staff_live_updates.php', { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json', 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' }, body: params.toString() });
            if (!response.ok) throw new Error('Update request failed');
            const data = await response.json();
            if (!data?.ok) throw new Error('Update response was unavailable');
            updateBadge('[data-staff-announcement-unread-count]', data.announcementUnreadCount, '[data-staff-announcement-link]', 'School announcements');
            updateBadge('[data-teacher-announcement-unread-count]', data.teacherAnnouncementUnreadCount, '[data-teacher-announcement-link]', 'Teacher announcements', 'data-teacher-announcement-unread-count');
            updateBadge('[data-staff-message-unread-count]', data.messageUnreadCount, '[data-staff-message-link]', 'Messages');
            addAnnouncements(data.announcements);
            addTeacherAnnouncements(data.teacherAnnouncements);
            updateThreads(data.threads);
            addMessages(data.messages);
        } catch (error) {
            // The next server event or browser reconnect retries transient errors.
        } finally {
            requestInProgress = false;
            if (syncQueued && !document.hidden) {
                syncQueued = false;
                syncNow();
            }
        }
    };

    const readServerCounts = (event) => {
        try {
            const data = JSON.parse(event.data);
            updateBadge('[data-staff-announcement-unread-count]', data.announcementUnreadCount, '[data-staff-announcement-link]', 'School announcements');
            updateBadge('[data-teacher-announcement-unread-count]', data.teacherAnnouncementUnreadCount, '[data-teacher-announcement-link]', 'Teacher announcements', 'data-teacher-announcement-unread-count');
            updateBadge('[data-staff-message-unread-count]', data.messageUnreadCount, '[data-staff-message-link]', 'Messages');
        } catch (error) {
            // Ignore malformed events; EventSource will deliver the next snapshot.
        }
    };

    const connectToServer = () => {
        if (document.hidden || eventSource || !('EventSource' in window)) return;
        const params = new URLSearchParams();
        if (tabId) params.set('tab', tabId);
        if (announcementInbox) {
            const ids = Array.from(announcementInbox.querySelectorAll('[data-announcement-id]'), (item) => Number(item.dataset.announcementId) || 0);
            params.set('after_announcement_id', String(Math.max(0, ...ids)));
        }
        if (teacherAnnouncementInbox) {
            const ids = Array.from(teacherAnnouncementInbox.querySelectorAll('[data-teacher-announcement-id]'), (item) => Number(item.dataset.teacherAnnouncementId) || 0);
            params.set('after_teacher_announcement_id', String(Math.max(0, ...ids)));
        }
        if (messagesPage) params.set('after_message_id', messagesPage.dataset.afterMessageId || '0');
        eventSource = new EventSource(`staff_live_events.php?${params.toString()}`, { withCredentials: true });
        const receiveSnapshot = (event) => {
            readServerCounts(event);
            syncNow();
        };
        eventSource.addEventListener('ready', receiveSnapshot);
        eventSource.addEventListener('update', receiveSnapshot);
        eventSource.onerror = () => {
            // EventSource reconnects automatically and sends its last event ID.
        };
    };

    if ('EventSource' in window) {
        connectToServer();
    } else {
        // Compatibility fallback for browsers without Server-Sent Events.
        fallbackTimer = window.setInterval(syncNow, 12000);
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            eventSource?.close();
            eventSource = null;
            if (fallbackTimer) window.clearInterval(fallbackTimer);
            fallbackTimer = null;
            return;
        }
        syncNow();
        if ('EventSource' in window) connectToServer();
        else if (!fallbackTimer) fallbackTimer = window.setInterval(syncNow, 12000);
    });
})();
